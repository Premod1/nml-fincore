# NML FinCore — Agent Rules & Engineering Standards

These rules are always active for every task in the `nml/fincore` repository. Read and follow them before implementing any issue, feature, or bug fix.

## 1. Repository Overview & Architecture

- **Package**: `nml/fincore` — Decoupled double-entry accounting engine for Laravel (`^10.0|^11.0`, PHP `^8.1`).
- **Root Namespace**: `Nml\FinCore\` mapped to `src/`.
- **Public Entry Point**: `Nml\FinCore\Facades\FinCore` (bound to `Nml\FinCore\Services\LedgerEngine` in `FinCoreServiceProvider`).
- **Directory Structure**:
  - `src/Config/accounting.php` — Package configuration (`table_prefix`, `currency`, `rounding_tolerance`, feature flags).
  - `src/Console/Commands/` — Artisan commands (register new commands in `FinCoreServiceProvider::boot()`).
  - `src/Database/Migrations/` — Timestamped migrations using `config('accounting.table_prefix', 'fincore_')`.
  - `src/Database/Seeders/` — Default Chart of Accounts and seeders.
  - `src/Enums/` — PHP 8.1 backed enums (`AccountType`, `JvType`, `JvStatus`, etc.).
  - `src/Exceptions/` — Domain exceptions (`AccountingException`).
  - `src/Facades/FinCore.php` — Keep `@method` PHPDoc annotations in sync with `LedgerEngine`.
  - `src/Models/` — Eloquent models respecting `config('accounting.table_prefix')` in `getTable()`.
  - `src/Services/` — Dedicated domain engines (e.g., `LedgerEngine`, `ApprovalWorkflowEngine`, `ForexRevaluationEngine`, `RecurringJournalEngine`) exposed cleanly through `LedgerEngine` / `FinCore` facade.
  - `tests/Unit/` — PHPUnit 11.5 test suites extending `Nml\FinCore\Tests\TestCase` (Orchestra Testbench + SQLite `:memory:`).

## 2. Accounting & Engineering Invariants (Mandatory)

1. **Double-Entry Integrity**: Every posted journal entry MUST balance (`sum(debits) == sum(credits)` within `config('accounting.rounding_tolerance', 0.005)`). Never bypass `LedgerEngine` posting validations.
2. **Fiscal Period Locks**: Respect closed `FiscalPeriod` and `FiscalYear` locks on all automated and manual postings.
3. **Database Transactions**: Wrap multi-step ledger writes, reversals, and status transitions in `DB::transaction(...)`.
4. **Configurable Table Prefix**: All migrations and models MUST use `config('accounting.table_prefix', 'fincore_')` — never hardcode table names.
5. **Backward Compatibility**: New workflows or strict controls (e.g., approval workflows, automated schedulers) must not break existing callers; provide sensible defaults in `src/Config/accounting.php`.
6. **Auditability & Idempotency**: Automated engines (depreciation, forex revaluation, recurring entries, revenue recognition/amortization) MUST prevent duplicate postings for the same period/run and record full audit trails.

## 3. Mandatory Definition of Done for Every Feature / Issue

No feature or GitHub issue is considered complete until **all 3** of the following are delivered:

### A. Clean Implementation
- Domain service/engine in `src/Services/`, models in `src/Models/`, migrations in `src/Database/Migrations/`, enums in `src/Enums/`, and Artisan commands (if scheduled/batch) in `src/Console/Commands/`.
- Public API methods delegated through `LedgerEngine` and documented with `@method` tags on `Nml\FinCore\Facades\FinCore`.

### B. Comprehensive PHPUnit Test Suite (Mandatory)
- Every new feature MUST have a dedicated PHPUnit test file in `tests/Unit/<FeatureName>Test.php` extending `Nml\FinCore\Tests\TestCase`.
- Tests MUST cover:
  - Core happy-path accounting flows and exact debit/credit amounts.
  - Edge cases (rounding remainders, leap years/pro-rata days, zero/negative values, boundary dates).
  - Idempotency / duplicate-run prevention.
  - Failure & exception cases (`AccountingException` on closed periods, invalid states, unbalanced entries).
  - Integration with core reports (General Ledger / Trial Balance / P&L / Balance Sheet) where applicable.
- Run `./vendor/bin/phpunit` and ensure **100% of existing and new tests pass** before finishing.

### C. ERP Usage Documentation in `README.md` (Mandatory)
- Every new feature MUST be documented in `README.md`:
  1. Add a concise bullet under **Core Feature List**.
  2. Add a numbered section under **Usage Scenarios** explaining **how a developer uses this feature inside a real Laravel ERP**:
     - Configuration / setup (if any `.env` or `config/accounting.php` options exist).
     - Complete, copy-pasteable PHP code examples using `FinCore::...` facade.
     - Practical ERP integration pattern (e.g., ERP Controller / Service hook, Artisan CLI & Laravel `Schedule::command(...)` setup, or Blade/API snippet showing real-world usage).
     - Return array / payload structure comments so developers know exactly what data they get back.
