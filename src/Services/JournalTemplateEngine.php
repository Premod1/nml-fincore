<?php

namespace Nml\FinCore\Services;

use Nml\FinCore\Enums\JvType;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Models\JournalEntry;
use Nml\FinCore\Models\JournalEntryTemplate;

class JournalTemplateEngine
{
    public function createTemplate(array $data): JournalEntryTemplate
    {
        if (empty($data['code']) || empty($data['name']) || empty($data['lines_schema'])) {
            throw new AccountingException('Template code, name, and lines_schema are required.');
        }

        return JournalEntryTemplate::updateOrCreate(
            ['code' => $data['code']],
            [
                'name'         => $data['name'],
                'description'  => $data['description'] ?? null,
                'type'         => $data['type'] ?? JvType::GENERAL->value,
                'sbu_code'     => $data['sbu_code'] ?? null,
                'parameters'   => $data['parameters'] ?? [],
                'lines_schema' => $data['lines_schema'],
                'is_active'    => $data['is_active'] ?? true,
            ]
        );
    }

    /**
     * Instantiate a memorized journal template into a draft (or auto-posted) JournalEntry
     * by evaluating parameter-driven formulas safely (no eval).
     *
     * @param  array<string, float|int|string> $params
     */
    public function instantiate(
        JournalEntryTemplate|string|int $template,
        array $params = [],
        ?string $date = null,
        ?string $reference = null,
        bool $autoPost = false,
        ?int $userId = null
    ): JournalEntry {
        $tpl = $this->resolveTemplate($template);
        if (!$tpl->is_active) {
            throw new AccountingException("Journal template '{$tpl->code}' is inactive.");
        }

        $mergedParams = array_merge($tpl->parameters ?? [], $params);
        $lines = [];

        foreach ($tpl->lines_schema as $lineDef) {
            if (isset($lineDef['formula'])) {
                $amount = round($this->evaluateFormula((string) $lineDef['formula'], $mergedParams), 2);
            } else {
                $amount = round((float) ($lineDef['amount'] ?? 0), 2);
            }

            if ($amount <= 0) {
                continue;
            }

            $desc = (string) ($lineDef['description'] ?? $tpl->name);
            foreach ($mergedParams as $k => $v) {
                $desc = str_replace('{' . $k . '}', (string) $v, $desc);
            }

            $lines[] = [
                'account_id'  => (int) $lineDef['account_id'],
                'type'        => $lineDef['type'],
                'amount'      => $amount,
                'description' => $desc,
            ];
        }

        if (empty($lines)) {
            throw new AccountingException("Instantiating template '{$tpl->code}' produced zero valid journal lines.");
        }

        $entry = app(LedgerEngine::class)->createJournalEntry([
            'date'        => $date ?: now()->toDateString(),
            'reference'   => $reference ?: ($tpl->code . '-' . now()->format('Ymd')),
            'type'        => $tpl->type,
            'description' => $tpl->description ?: $tpl->name,
            'sbu_code'    => $tpl->sbu_code,
            'created_by'  => $userId,
            'lines'       => $lines,
        ]);

        if ($autoPost) {
            $entry->post(userId: $userId);
        }

        return $entry->fresh(['lines']);
    }

    /**
     * Safe arithmetic expression evaluator supporting +, -, *, /, parentheses, and named variables.
     */
    public function evaluateFormula(string $formula, array $variables): float
    {
        $expr = $formula;
        // Sort variable names by length descending to prevent partial-name replacement collisions
        $keys = array_keys($variables);
        usort($keys, static fn (string $a, string $b) => strlen($b) <=> strlen($a));

        foreach ($keys as $key) {
            if (is_numeric($variables[$key])) {
                $expr = preg_replace('/\b' . preg_quote($key, '/') . '\b/', (string) ((float) $variables[$key]), $expr);
            }
        }

        // Convert percentage literals like 8% -> (8/100)
        $expr = preg_replace('/(\d+(?:\.\d+)?)%/', '($1/100)', $expr);
        $expr = preg_replace('/\s+/', '', $expr);

        if (!preg_match('/^[0-9+\-*\/().]+$/', $expr)) {
            throw new AccountingException("Invalid or unresolved formula expression: '{$formula}' -> '{$expr}'.");
        }

        $pos = 0;
        $result = $this->parseAddSub($expr, $pos);
        if ($pos !== strlen($expr)) {
            throw new AccountingException("Unexpected token in formula '{$formula}' at position {$pos}.");
        }

        return $result;
    }

    protected function parseAddSub(string $expr, int &$pos): float
    {
        $left = $this->parseMulDiv($expr, $pos);
        while ($pos < strlen($expr) && ($expr[$pos] === '+' || $expr[$pos] === '-')) {
            $op = $expr[$pos++];
            $right = $this->parseMulDiv($expr, $pos);
            $left = $op === '+' ? ($left + $right) : ($left - $right);
        }

        return $left;
    }

    protected function parseMulDiv(string $expr, int &$pos): float
    {
        $left = $this->parsePrimary($expr, $pos);
        while ($pos < strlen($expr) && ($expr[$pos] === '*' || $expr[$pos] === '/')) {
            $op = $expr[$pos++];
            $right = $this->parsePrimary($expr, $pos);
            if ($op === '/' && abs($right) < 1e-9) {
                throw new AccountingException('Division by zero in template formula.');
            }
            $left = $op === '*' ? ($left * $right) : ($left / $right);
        }

        return $left;
    }

    protected function parsePrimary(string $expr, int &$pos): float
    {
        if ($pos < strlen($expr) && $expr[$pos] === '(') {
            $pos++;
            $val = $this->parseAddSub($expr, $pos);
            if ($pos >= strlen($expr) || $expr[$pos] !== ')') {
                throw new AccountingException('Mismatched parentheses in template formula.');
            }
            $pos++;
            return $val;
        }

        $start = $pos;
        if ($pos < strlen($expr) && ($expr[$pos] === '-' || $expr[$pos] === '+')) {
            $pos++;
        }
        while ($pos < strlen($expr) && (ctype_digit($expr[$pos]) || $expr[$pos] === '.')) {
            $pos++;
        }

        $numStr = substr($expr, $start, $pos - $start);
        if (!is_numeric($numStr)) {
            throw new AccountingException("Expected numeric literal in formula at position {$start}.");
        }

        return (float) $numStr;
    }

    protected function resolveTemplate(JournalEntryTemplate|string|int $template): JournalEntryTemplate
    {
        if ($template instanceof JournalEntryTemplate) {
            return $template;
        }
        if (is_int($template) || ctype_digit((string) $template)) {
            return JournalEntryTemplate::findOrFail((int) $template);
        }

        return JournalEntryTemplate::where('code', $template)->firstOrFail();
    }
}
