<?php

namespace Nml\FinCore\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Enums\JvStatus;
use Nml\FinCore\Models\JournalEntryLine;
use Nml\FinCore\Models\JournalEntryLineTag;

class LedgerTaggingEngine
{
    /**
     * Attach or update key-value tags on a JournalEntryLine.
     *
     * @param  array<string, string|int|float> $tags
     */
    public function tagLine(int $lineId, array $tags): array
    {
        JournalEntryLine::findOrFail($lineId);
        $saved = [];

        foreach ($tags as $key => $value) {
            $k = trim((string) $key);
            $v = trim((string) $value);
            if ($k === '' || $v === '') {
                continue;
            }
            $saved[] = JournalEntryLineTag::updateOrCreate(
                ['journal_entry_line_id' => $lineId, 'tag_key' => $k],
                ['tag_value' => $v]
            );
        }

        return $saved;
    }

    /**
     * Generate a Trial Balance / Account Summary filtered by one or more key-value tags.
     *
     * @param  array<string, string> $tags
     */
    public function getTagTrialBalance(
        array $tags,
        ?string $startDate = null,
        ?string $endDate = null,
        ?string $sbuCode = null
    ): array {
        $prefix = config('accounting.table_prefix', 'fincore_');

        $query = DB::table($prefix . 'journal_entry_lines as lines')
            ->join($prefix . 'journal_entries as entries', 'lines.journal_entry_id', '=', 'entries.id')
            ->join($prefix . 'accounts as accounts', 'lines.account_id', '=', 'accounts.id')
            ->where('entries.status', JvStatus::POSTED->value);

        $i = 0;
        foreach ($tags as $k => $v) {
            $alias = 't' . $i++;
            $query->join($prefix . "journal_entry_line_tags as {$alias}", function ($join) use ($alias, $k, $v) {
                $join->on('lines.id', '=', "{$alias}.journal_entry_line_id")
                    ->where("{$alias}.tag_key", '=', $k)
                    ->where("{$alias}.tag_value", '=', (string) $v);
            });
        }

        if ($sbuCode) {
            $query->where('entries.sbu_code', $sbuCode);
        }
        if ($startDate) {
            $query->where('entries.date', '>=', Carbon::parse($startDate)->startOfDay()->format('Y-m-d H:i:s'));
        }
        if ($endDate) {
            $query->where('entries.date', '<=', Carbon::parse($endDate)->endOfDay()->format('Y-m-d H:i:s'));
        }

        $rows = $query->select('accounts.id', 'accounts.code', 'accounts.name', 'accounts.type')
            ->selectRaw("SUM(CASE WHEN lines.type = 'debit' THEN lines.amount ELSE 0 END) as debit")
            ->selectRaw("SUM(CASE WHEN lines.type = 'credit' THEN lines.amount ELSE 0 END) as credit")
            ->groupBy('accounts.id', 'accounts.code', 'accounts.name', 'accounts.type')
            ->orderBy('accounts.code')
            ->get();

        $accounts = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($rows as $row) {
            $d = round((float) $row->debit, 2);
            $c = round((float) $row->credit, 2);
            $accounts[] = [
                'account_id' => $row->id,
                'code'       => $row->code,
                'name'       => $row->name,
                'type'       => $row->type,
                'debit'      => $d,
                'credit'     => $c,
                'net'        => round($d - $c, 2),
            ];
            $totalDebit = round($totalDebit + $d, 2);
            $totalCredit = round($totalCredit + $c, 2);
        }

        return [
            'tags'          => $tags,
            'accounts'      => $accounts,
            'total_debits'  => $totalDebit,
            'total_credits' => $totalCredit,
        ];
    }

    /**
     * Aggregate financial activity grouped by every value of a given tag_key (e.g. 'campaign' or 'vehicle_id').
     */
    public function getTagSummaryReport(
        string $tagKey,
        ?string $startDate = null,
        ?string $endDate = null,
        ?string $sbuCode = null
    ): array {
        $prefix = config('accounting.table_prefix', 'fincore_');

        $query = DB::table($prefix . 'journal_entry_line_tags as tags')
            ->join($prefix . 'journal_entry_lines as lines', 'tags.journal_entry_line_id', '=', 'lines.id')
            ->join($prefix . 'journal_entries as entries', 'lines.journal_entry_id', '=', 'entries.id')
            ->join($prefix . 'accounts as accounts', 'lines.account_id', '=', 'accounts.id')
            ->where('entries.status', JvStatus::POSTED->value)
            ->where('tags.tag_key', $tagKey);

        if ($sbuCode) {
            $query->where('entries.sbu_code', $sbuCode);
        }
        if ($startDate) {
            $query->where('entries.date', '>=', Carbon::parse($startDate)->startOfDay()->format('Y-m-d H:i:s'));
        }
        if ($endDate) {
            $query->where('entries.date', '<=', Carbon::parse($endDate)->endOfDay()->format('Y-m-d H:i:s'));
        }

        $rows = $query->select('tags.tag_value', 'accounts.type')
            ->selectRaw("SUM(CASE WHEN lines.type = 'debit' THEN lines.amount ELSE 0 END) as debit")
            ->selectRaw("SUM(CASE WHEN lines.type = 'credit' THEN lines.amount ELSE 0 END) as credit")
            ->groupBy('tags.tag_value', 'accounts.type')
            ->get();

        $groups = [];
        foreach ($rows as $row) {
            $val = $row->tag_value;
            if (!isset($groups[$val])) {
                $groups[$val] = ['tag_value' => $val, 'revenue' => 0.0, 'expenses' => 0.0, 'net_income' => 0.0, 'total_debits' => 0.0, 'total_credits' => 0.0];
            }
            $d = round((float) $row->debit, 2);
            $c = round((float) $row->credit, 2);
            $groups[$val]['total_debits'] = round($groups[$val]['total_debits'] + $d, 2);
            $groups[$val]['total_credits'] = round($groups[$val]['total_credits'] + $c, 2);

            if ($row->type === AccountType::REVENUE->value) {
                $groups[$val]['revenue'] = round($groups[$val]['revenue'] + ($c - $d), 2);
            } elseif ($row->type === AccountType::EXPENSE->value) {
                $groups[$val]['expenses'] = round($groups[$val]['expenses'] + ($d - $c), 2);
            }
            $groups[$val]['net_income'] = round($groups[$val]['revenue'] - $groups[$val]['expenses'], 2);
        }

        ksort($groups);

        return [
            'tag_key' => $tagKey,
            'groups'  => $groups,
        ];
    }
}
