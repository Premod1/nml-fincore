<?php

namespace Nml\FinCore\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Nml\FinCore\Models\BankMatchingRule;
use Nml\FinCore\Models\BankReconciliation;
use Nml\FinCore\Models\BankStatementLine;

class BankMatchingRuleEngine
{
    public function createRule(array $data): BankMatchingRule
    {
        return BankMatchingRule::create([
            'name'                    => $data['name'],
            'priority'                => $data['priority'] ?? 10,
            'match_reference'         => $data['match_reference'] ?? true,
            'amount_tolerance'        => (float) ($data['amount_tolerance'] ?? 0.0),
            'date_window_days'        => (int) ($data['date_window_days'] ?? 3),
            'narration_regex'         => $data['narration_regex'] ?? null,
            'target_partnerable_type' => $data['target_partnerable_type'] ?? null,
            'target_partnerable_id'   => $data['target_partnerable_id'] ?? null,
            'min_confidence'          => (int) ($data['min_confidence'] ?? 70),
            'is_active'               => $data['is_active'] ?? true,
        ]);
    }

    /**
     * Run rule-based matching with confidence scoring against staged BankStatementLines
     * and unreconciled posted ledger lines.
     */
    public function matchReconciliationByRules(
        int $reconciliationId,
        bool $autoClear = true,
        int $defaultMinConfidence = 70
    ): array {
        $reconciliation = BankReconciliation::findOrFail($reconciliationId);
        $rules = BankMatchingRule::where('is_active', true)->orderBy('priority')->get();

        $statementLines = BankStatementLine::where('account_id', $reconciliation->account_id)
            ->where('status', 'unmatched')
            ->orderBy('transaction_date')
            ->get();

        $reconEngine = new BankReconciliationEngine();
        $unreconciledLedgerLines = $reconEngine->getUnreconciledLines(
            $reconciliation->account_id,
            $reconciliation->statement_date->toDateString()
        );

        $usedLedgerLineIds = [];
        $matches = [];
        $unmatched = [];

        foreach ($statementLines as $stmtLine) {
            $bestCandidate = null;
            $bestScore = 0;
            $bestRuleName = 'Default Exact Match';

            foreach ($unreconciledLedgerLines as $ledgerLine) {
                if (in_array($ledgerLine->id, $usedLedgerLineIds, true)) {
                    continue;
                }
                if ($ledgerLine->type !== $stmtLine->type) {
                    continue;
                }

                $entry = $ledgerLine->journalEntry;
                $daysDiff = abs($stmtLine->transaction_date->diffInDays(Carbon::parse($entry->date)));
                $amtDiff = abs((float) $stmtLine->amount - (float) $ledgerLine->amount);

                $evaluatedRules = $rules->isNotEmpty()
                    ? $rules
                    : collect([new BankMatchingRule([
                        'name'             => 'Default Exact Match',
                        'match_reference'  => true,
                        'amount_tolerance' => 0.01,
                        'date_window_days' => 5,
                        'min_confidence'   => $defaultMinConfidence,
                    ])]);

                foreach ($evaluatedRules as $rule) {
                    if ($amtDiff > (float) $rule->amount_tolerance + 0.005) {
                        continue;
                    }
                    if ($daysDiff > (int) $rule->date_window_days) {
                        continue;
                    }

                    $score = 0;
                    // Amount score
                    $score += ($amtDiff <= 0.005) ? 45 : 30;

                    // Date proximity score
                    $score += ($daysDiff === 0) ? 20 : max(5, 18 - ($daysDiff * 3));

                    // Reference / check number match
                    if ($rule->match_reference && $stmtLine->reference && $entry->reference) {
                        if (strcasecmp(trim($stmtLine->reference), trim($entry->reference)) === 0
                            || str_contains(strtolower((string) $stmtLine->description), strtolower(trim($entry->reference)))) {
                            $score += 35;
                        }
                    }

                    // Regex narration match
                    if ($rule->narration_regex && $stmtLine->description) {
                        if (@preg_match($rule->narration_regex, $stmtLine->description) === 1) {
                            $score += 20;
                        }
                    }

                    $score = min(100, $score);
                    $threshold = max($defaultMinConfidence, (int) ($rule->min_confidence ?? $defaultMinConfidence));

                    if ($score >= $threshold && $score > $bestScore) {
                        $bestScore = $score;
                        $bestCandidate = $ledgerLine;
                        $bestRuleName = $rule->name;
                    }
                }
            }

            if ($bestCandidate !== null) {
                $usedLedgerLineIds[] = $bestCandidate->id;

                if ($autoClear) {
                    DB::transaction(function () use ($reconEngine, $reconciliation, $bestCandidate, $stmtLine) {
                        $reconEngine->manuallyClearLine(
                            $reconciliation->id,
                            $bestCandidate->id,
                            $stmtLine->transaction_date->toDateString()
                        );
                        $stmtLine->update([
                            'bank_reconciliation_id'        => $reconciliation->id,
                            'status'                        => 'matched',
                            'matched_journal_entry_line_id' => $bestCandidate->id,
                        ]);
                    });
                }

                $matches[] = [
                    'statement_line_id'     => $stmtLine->id,
                    'journal_entry_line_id' => $bestCandidate->id,
                    'confidence'            => $bestScore,
                    'rule_name'             => $bestRuleName,
                    'cleared'               => $autoClear,
                ];
            } else {
                $unmatched[] = $stmtLine->id;
            }
        }

        return [
            'matched_count'   => count($matches),
            'unmatched_count' => count($unmatched),
            'matches'         => $matches,
            'unmatched'       => $unmatched,
        ];
    }
}
