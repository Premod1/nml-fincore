<?php

namespace Nml\FinCore\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Enums\JvStatus;
use Nml\FinCore\Enums\JvType;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Models\IntercompanyTransaction;
use Nml\FinCore\Models\LegalEntity;

class IntercompanyEngine
{
    /**
     * Register a legal entity mapped to an SBU code and functional currency.
     *
     * @throws AccountingException
     */
    public function createEntity(array $data): LegalEntity
    {
        $code = trim((string) ($data['code'] ?? ''));
        $name = trim((string) ($data['name'] ?? ''));
        if ($code === '' || $name === '') {
            throw new AccountingException('Legal entity code and name are required.');
        }

        $sbuCode = trim((string) ($data['sbu_code'] ?? $code));

        return LegalEntity::updateOrCreate(
            ['code' => $code],
            [
                'name'                => $name,
                'functional_currency' => $data['functional_currency'] ?? config('accounting.currency', 'LKR'),
                'sbu_code'            => $sbuCode,
                'is_active'           => $data['is_active'] ?? true,
                'metadata'            => $data['metadata'] ?? null,
            ]
        );
    }

    /**
     * Record a reciprocal intercompany transaction between two related legal entities.
     *
     * Posts two balanced journal entries atomically:
     * - Source Entity: Debit Due From (Asset), Credit Source Counter Account (e.g., Intercompany Revenue / Cash)
     * - Target Entity: Debit Target Counter Account (e.g., Intercompany Expense / Asset), Credit Due To (Liability)
     *
     * @throws AccountingException
     */
    public function recordTransaction(array $data): IntercompanyTransaction
    {
        $sourceEntity = $this->resolveEntity($data['source_entity'] ?? $data['source_entity_id'] ?? null);
        $targetEntity = $this->resolveEntity($data['target_entity'] ?? $data['target_entity_id'] ?? null);

        if ($sourceEntity->id === $targetEntity->id) {
            throw new AccountingException('Source and target legal entities must be distinct for intercompany transactions.');
        }

        $amount = round((float) ($data['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw new AccountingException('Intercompany transaction amount must be greater than zero.');
        }

        $dueFromId = (int) ($data['due_from_account_id'] ?? 0);
        $dueToId = (int) ($data['due_to_account_id'] ?? 0);
        $sourceCounterId = (int) ($data['source_counter_account_id'] ?? 0);
        $targetCounterId = (int) ($data['target_counter_account_id'] ?? 0);

        foreach (['due_from_account_id' => $dueFromId, 'due_to_account_id' => $dueToId, 'source_counter_account_id' => $sourceCounterId, 'target_counter_account_id' => $targetCounterId] as $label => $accId) {
            if (!$accId || !Account::find($accId)) {
                throw new AccountingException("A valid {$label} is required for intercompany transactions.");
            }
        }

        $date = Carbon::parse($data['date'] ?? now())->toDateString();
        $currency = $data['currency'] ?? $sourceEntity->functional_currency;
        $exchangeRate = (float) ($data['exchange_rate'] ?? 1.0);
        $type = $data['transaction_type'] ?? 'revenue_expense';
        $reference = $data['reference'] ?? ('IC-' . date('Ymd') . '-' . str_pad((string) (IntercompanyTransaction::count() + 1), 4, '0', STR_PAD_LEFT));
        $description = $data['description'] ?? "Intercompany {$type} ({$sourceEntity->code} -> {$targetEntity->code})";

        return DB::transaction(function () use (
            $sourceEntity,
            $targetEntity,
            $amount,
            $dueFromId,
            $dueToId,
            $sourceCounterId,
            $targetCounterId,
            $date,
            $currency,
            $exchangeRate,
            $type,
            $reference,
            $description,
            $data
        ) {
            $ledgerEngine = app(LedgerEngine::class);
            $baseCurrency = config('accounting.currency', 'LKR');
            $isForeign = $currency !== $baseCurrency;

            $lineKey = $isForeign ? 'fc_amount' : 'amount';

            // 1. Source entity entry: Dr Due From, Cr Source Counter (Revenue/Cash)
            $sourceEntry = $ledgerEngine->createJournalEntry([
                'date'          => $date,
                'reference'     => $reference . '-SRC',
                'type'          => JvType::GENERAL->value,
                'description'   => "[IC Source: {$sourceEntity->code}] {$description}",
                'sbu_code'      => $sourceEntity->sbu_code,
                'currency'      => $currency,
                'exchange_rate' => $exchangeRate,
                'created_by'    => $data['created_by'] ?? null,
                'lines'         => [
                    ['account_id' => $dueFromId, 'type' => 'debit', $lineKey => $amount, 'description' => "Due from {$targetEntity->code}"],
                    ['account_id' => $sourceCounterId, 'type' => 'credit', $lineKey => $amount, 'description' => $description],
                ],
            ]);
            $sourceEntry->post();

            // 2. Target entity entry: Dr Target Counter (Expense/Asset), Cr Due To
            $targetEntry = $ledgerEngine->createJournalEntry([
                'date'          => $date,
                'reference'     => $reference . '-TGT',
                'type'          => JvType::GENERAL->value,
                'description'   => "[IC Target: {$targetEntity->code}] {$description}",
                'sbu_code'      => $targetEntity->sbu_code,
                'currency'      => $currency,
                'exchange_rate' => $exchangeRate,
                'created_by'    => $data['created_by'] ?? null,
                'lines'         => [
                    ['account_id' => $targetCounterId, 'type' => 'debit', $lineKey => $amount, 'description' => $description],
                    ['account_id' => $dueToId, 'type' => 'credit', $lineKey => $amount, 'description' => "Due to {$sourceEntity->code}"],
                ],
            ]);
            $targetEntry->post();

            $ic = IntercompanyTransaction::create([
                'reference'                 => $reference,
                'date'                      => $date,
                'source_entity_id'          => $sourceEntity->id,
                'target_entity_id'          => $targetEntity->id,
                'transaction_type'          => $type,
                'amount'                    => $amount,
                'currency'                  => $currency,
                'exchange_rate'             => $exchangeRate,
                'source_journal_entry_id'   => $sourceEntry->id,
                'target_journal_entry_id'   => $targetEntry->id,
                'due_from_account_id'       => $dueFromId,
                'due_to_account_id'         => $dueToId,
                'source_counter_account_id' => $sourceCounterId,
                'target_counter_account_id' => $targetCounterId,
                'is_eliminated'             => false,
                'status'                    => 'posted',
                'description'               => $description,
                'metadata'                  => $data['metadata'] ?? null,
            ]);

            return $ic->load(['sourceEntity', 'targetEntity', 'sourceJournalEntry', 'targetJournalEntry']);
        });
    }

    /**
     * Generate a Consolidated Income Statement (P&L) across multiple legal entities
     * with currency harmonization and automatic intercompany revenue/expense elimination.
     */
    public function getConsolidatedIncomeStatement(
        array $entityCodes,
        string $startDate,
        string $endDate,
        string $reportingCurrency = 'LKR',
        array $exchangeRates = [],
        bool $eliminateIntercompany = true
    ): array {
        $entities = $this->resolveEntities($entityCodes);
        $entityIds = $entities->pluck('id')->all();
        $ledgerEngine = app(LedgerEngine::class);

        $perEntity = [];
        $grossRevenue = 0.0;
        $grossExpenses = 0.0;

        foreach ($entities as $entity) {
            $rate = $this->getTranslationRate($entity->functional_currency, $reportingCurrency, $exchangeRates);
            $pnl = $ledgerEngine->getIncomeStatement($startDate, $endDate, $entity->sbu_code);

            $revTranslated = round($pnl['revenue']['total'] * $rate, 2);
            $expTranslated = round($pnl['expenses']['total'] * $rate, 2);

            $perEntity[$entity->code] = [
                'entity_name'         => $entity->name,
                'functional_currency' => $entity->functional_currency,
                'translation_rate'    => $rate,
                'revenue'             => $revTranslated,
                'expenses'            => $expTranslated,
                'net_income'          => round($revTranslated - $expTranslated, 2),
            ];

            $grossRevenue = round($grossRevenue + $revTranslated, 2);
            $grossExpenses = round($grossExpenses + $expTranslated, 2);
        }

        $eliminatedRevenue = 0.0;
        $eliminatedExpenses = 0.0;
        $eliminatedTransactions = [];

        if ($eliminateIntercompany) {
            $icTxns = IntercompanyTransaction::with(['sourceEntity', 'targetEntity'])
                ->whereIn('source_entity_id', $entityIds)
                ->whereIn('target_entity_id', $entityIds)
                ->where('status', '!=', 'void')
                ->whereDate('date', '>=', Carbon::parse($startDate)->toDateString())
                ->whereDate('date', '<=', Carbon::parse($endDate)->toDateString())
                ->get();

            $sourceAccs = Account::whereIn('id', $icTxns->pluck('source_counter_account_id'))->get()->keyBy('id');
            $targetAccs = Account::whereIn('id', $icTxns->pluck('target_counter_account_id'))->get()->keyBy('id');

            foreach ($icTxns as $txn) {
                $srcRate = $this->getTranslationRate($txn->sourceEntity->functional_currency, $reportingCurrency, $exchangeRates);
                $tgtRate = $this->getTranslationRate($txn->targetEntity->functional_currency, $reportingCurrency, $exchangeRates);
                $funcAmount = round($txn->amount * $txn->exchange_rate, 2);

                $srcAcc = $sourceAccs->get($txn->source_counter_account_id);
                $tgtAcc = $targetAccs->get($txn->target_counter_account_id);

                $revElim = ($srcAcc && $srcAcc->type === AccountType::REVENUE) ? round($funcAmount * $srcRate, 2) : 0.0;
                $expElim = ($tgtAcc && $tgtAcc->type === AccountType::EXPENSE) ? round($funcAmount * $tgtRate, 2) : 0.0;

                $eliminatedRevenue = round($eliminatedRevenue + $revElim, 2);
                $eliminatedExpenses = round($eliminatedExpenses + $expElim, 2);

                if ($revElim > 0 || $expElim > 0) {
                    $eliminatedTransactions[] = [
                        'reference'           => $txn->reference,
                        'source_entity'       => $txn->sourceEntity->code,
                        'target_entity'       => $txn->targetEntity->code,
                        'eliminated_revenue'  => $revElim,
                        'eliminated_expenses' => $expElim,
                    ];
                }
            }
        }

        $consolidatedRevenue = round($grossRevenue - $eliminatedRevenue, 2);
        $consolidatedExpenses = round($grossExpenses - $eliminatedExpenses, 2);

        return [
            'reporting_currency' => $reportingCurrency,
            'period'             => [
                'start_date' => Carbon::parse($startDate)->toDateString(),
                'end_date'   => Carbon::parse($endDate)->toDateString(),
            ],
            'entities'           => $perEntity,
            'gross_totals'       => [
                'revenue'    => $grossRevenue,
                'expenses'   => $grossExpenses,
                'net_income' => round($grossRevenue - $grossExpenses, 2),
            ],
            'eliminations'       => [
                'revenue'      => $eliminatedRevenue,
                'expenses'     => $eliminatedExpenses,
                'transactions' => $eliminatedTransactions,
            ],
            'consolidated'       => [
                'revenue'    => $consolidatedRevenue,
                'expenses'   => $consolidatedExpenses,
                'net_income' => round($consolidatedRevenue - $consolidatedExpenses, 2),
            ],
        ];
    }

    /**
     * Generate a Consolidated Balance Sheet across multiple legal entities
     * with currency harmonization and automatic Due To / Due From intercompany elimination.
     */
    public function getConsolidatedBalanceSheet(
        array $entityCodes,
        string $asOfDate,
        string $reportingCurrency = 'LKR',
        array $exchangeRates = [],
        bool $eliminateIntercompany = true
    ): array {
        $entities = $this->resolveEntities($entityCodes);
        $entityIds = $entities->pluck('id')->all();
        $ledgerEngine = app(LedgerEngine::class);

        $perEntity = [];
        $grossAssets = 0.0;
        $grossLiabilities = 0.0;
        $grossEquity = 0.0;

        foreach ($entities as $entity) {
            $rate = $this->getTranslationRate($entity->functional_currency, $reportingCurrency, $exchangeRates);
            $bs = $ledgerEngine->getBalanceSheet($asOfDate, $entity->sbu_code);

            $assets = round($bs['assets']['total'] * $rate, 2);
            $liabilities = round($bs['liabilities']['total'] * $rate, 2);
            $equity = round($bs['equity']['total'] * $rate, 2);

            $perEntity[$entity->code] = [
                'entity_name'         => $entity->name,
                'functional_currency' => $entity->functional_currency,
                'translation_rate'    => $rate,
                'assets'              => $assets,
                'liabilities'         => $liabilities,
                'equity'              => $equity,
            ];

            $grossAssets = round($grossAssets + $assets, 2);
            $grossLiabilities = round($grossLiabilities + $liabilities, 2);
            $grossEquity = round($grossEquity + $equity, 2);
        }

        $eliminatedReceivables = 0.0;
        $eliminatedPayables = 0.0;

        if ($eliminateIntercompany) {
            $icTxns = IntercompanyTransaction::with(['sourceEntity', 'targetEntity'])
                ->whereIn('source_entity_id', $entityIds)
                ->whereIn('target_entity_id', $entityIds)
                ->where('status', '!=', 'void')
                ->whereDate('date', '<=', Carbon::parse($asOfDate)->toDateString())
                ->get();

            foreach ($icTxns as $txn) {
                $srcRate = $this->getTranslationRate($txn->sourceEntity->functional_currency, $reportingCurrency, $exchangeRates);
                $tgtRate = $this->getTranslationRate($txn->targetEntity->functional_currency, $reportingCurrency, $exchangeRates);
                $funcAmount = round($txn->amount * $txn->exchange_rate, 2);

                $eliminatedReceivables = round($eliminatedReceivables + ($funcAmount * $srcRate), 2);
                $eliminatedPayables = round($eliminatedPayables + ($funcAmount * $tgtRate), 2);
            }
        }

        $consolidatedAssets = round($grossAssets - $eliminatedReceivables, 2);
        $consolidatedLiabilities = round($grossLiabilities - $eliminatedPayables, 2);
        $tolerance = (float) config('accounting.rounding_tolerance', 0.005);

        return [
            'reporting_currency' => $reportingCurrency,
            'as_of_date'         => Carbon::parse($asOfDate)->toDateString(),
            'entities'           => $perEntity,
            'gross_totals'       => [
                'assets'      => $grossAssets,
                'liabilities' => $grossLiabilities,
                'equity'      => $grossEquity,
            ],
            'eliminations'       => [
                'due_from_assets'    => $eliminatedReceivables,
                'due_to_liabilities' => $eliminatedPayables,
            ],
            'consolidated'       => [
                'assets'      => $consolidatedAssets,
                'liabilities' => $consolidatedLiabilities,
                'equity'      => $grossEquity,
                'is_balanced' => abs($consolidatedAssets - ($consolidatedLiabilities + $grossEquity)) <= $tolerance,
            ],
        ];
    }

    protected function resolveEntity(LegalEntity|int|string|null $entity): LegalEntity
    {
        if ($entity instanceof LegalEntity) {
            return $entity;
        }
        if (is_int($entity) || (is_string($entity) && ctype_digit($entity))) {
            $found = LegalEntity::find((int) $entity);
            if ($found) {
                return $found;
            }
        }
        if (is_string($entity)) {
            $found = LegalEntity::where('code', $entity)->first();
            if ($found) {
                return $found;
            }
        }

        throw new AccountingException("Legal entity '{$entity}' not found.");
    }

    protected function resolveEntities(array $entityCodes)
    {
        $entities = empty($entityCodes)
            ? LegalEntity::where('is_active', true)->get()
            : LegalEntity::whereIn('code', $entityCodes)->get();

        if ($entities->isEmpty()) {
            throw new AccountingException('No matching legal entities found for consolidation.');
        }

        return $entities;
    }

    protected function getTranslationRate(string $fromCurrency, string $toCurrency, array $exchangeRates): float
    {
        if (strtoupper($fromCurrency) === strtoupper($toCurrency)) {
            return 1.0;
        }

        if (isset($exchangeRates[$fromCurrency])) {
            return (float) $exchangeRates[$fromCurrency];
        }

        $pairKey = strtoupper($fromCurrency) . '_' . strtoupper($toCurrency);
        if (isset($exchangeRates[$pairKey])) {
            return (float) $exchangeRates[$pairKey];
        }

        throw new AccountingException("Missing currency translation rate from '{$fromCurrency}' to '{$toCurrency}'.");
    }
}
