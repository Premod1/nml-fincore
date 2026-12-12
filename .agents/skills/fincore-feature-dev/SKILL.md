---
name: fincore-feature-dev
description: >-
  Step-by-step workflow for designing, implementing, testing, and documenting new
  accounting features or GitHub issues in the nml/fincore Laravel package. Use this
  skill whenever implementing a GitHub issue, adding a new accounting engine/module,
  or extending NML FinCore functionality.
---

# NML FinCore Feature Development Runbook

Follow this exact sequence whenever implementing a new feature or GitHub issue in `nml/fincore`.

## Step 1: Understand the Feature & Existing Patterns

1. Read the GitHub issue / requirements and identify the accounting standard (e.g., IFRS 15 / ASC 606, IAS 21, double-entry rules).
2. Inspect existing sibling engines in `src/Services/` and `tests/Unit/` (for example, `ApprovalWorkflowEngine.php`, `ForexRevaluationTest.php`, `RecurringJournalEntryTest.php`) to match naming, coding style, exception handling, and table prefix patterns.
3. Check `src/Config/accounting.php` and `src/Database/Migrations/` to determine the next migration sequence number (`2026_06_18_0000XX_...`).

## Step 2: Design & Implement the Feature

1. **Migration(s)**: Create table(s) in `src/Database/Migrations/` using `config('accounting.table_prefix', 'fincore_')`. Ensure SQLite compatibility (used by Orchestra Testbench in tests) as well as MySQL/PostgreSQL compatibility.
2. **Enums & Models**:
   - Add PHP 8.1 backed enums in `src/Enums/` for statuses, methods, or types.
   - Add Eloquent models in `src/Models/` with dynamic `getTable()` using `config('accounting.table_prefix', 'fincore_')`, proper `$casts`, and relationships.
3. **Service Engine**:
   - Build a cohesive engine class in `src/Services/` (e.g., `RevenueRecognitionEngine.php`).
   - Wrap posting operations in `DB::transaction(...)`.
   - Route all General Ledger postings through `LedgerEngine::createJournalEntry(...)` + `$entry->post()` so balance checks, period locks, and audit trails are automatically enforced.
   - Handle rounding remainders on the final period/line so total recognized/amortized amount equals the exact contract/principal amount.
4. **Facade & Provider Wiring**:
   - Expose clean entry methods on `src/Services/LedgerEngine.php`.
   - Add matching `@method` PHPDoc entries on `src/Facades/FinCore.php`.
   - If the feature supports scheduled/batch execution, add an Artisan command in `src/Console/Commands/` and register it in `src/Providers/FinCoreServiceProvider.php`.

## Step 3: Write Thorough PHPUnit Test Cases

Create `tests/Unit/<FeatureName>Test.php` extending `Nml\FinCore\Tests\TestCase`:

- Test all supported calculation modes/schedules (e.g., straight-line, daily pro-rata, milestone).
- Test exact debit/credit journal lines and resulting P&L / Balance Sheet impact.
- Test idempotency (running the processor twice for the same date must not duplicate entries).
- Test edge cases (rounding remainders, mid-period modifications, early termination/reversals, closed fiscal periods throwing `AccountingException`).
- Test Artisan CLI command execution if a command was added.

Run the full suite:
```bash
./vendor/bin/phpunit
```
Confirm **0 failures, 0 errors** across all unit test files.

## Step 4: Document ERP Usage in `README.md`

Update `README.md` with clear, real-world Laravel ERP usage documentation:

1. Add the feature to the **Core Feature List** near the top of `README.md`.
2. Add the next numbered section under **Usage Scenarios** following this structure:
   - **Overview**: 1–2 sentences explaining what business/accounting problem it solves in an ERP.
   - **Configuration** (if applicable): `.env` / `config/accounting.php` keys.
   - **Basic Usage**: Copy-pasteable `FinCore::...` code showing setup + execution + return values.
   - **ERP Integration Example**: Show how an ERP Controller, Service, or Laravel Scheduler (`routes/console.php` / `php artisan ...`) triggers this feature in production.
   - **Edge Cases / Modifications** (if applicable): e.g., how to modify, reverse, or cancel via `FinCore::...`.

## Step 5: Final Verification Checklist

Before reporting completion to the user, verify:
- [ ] All migrations & models respect `config('accounting.table_prefix', 'fincore_')`.
- [ ] `FinCore` facade `@method` docblocks match `LedgerEngine`.
- [ ] `./vendor/bin/phpunit` passes 100% (new + existing tests).
- [ ] `README.md` includes Core Feature List bullet + full ERP usage examples.
