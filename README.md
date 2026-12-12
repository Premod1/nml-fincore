# NML FinCore

[![Tests](https://github.com/Premod1/nml-fincore/actions/workflows/tests.yml/badge.svg)](https://github.com/Premod1/nml-fincore/actions/workflows/tests.yml)
[![Latest Version on Packagist](https://img.shields.io/packagist/v/nml/fincore.svg?style=flat-square)](https://packagist.org/packages/nml/fincore)
[![Total Downloads](https://img.shields.io/packagist/dt/nml/fincore.svg?style=flat-square)](https://packagist.org/packages/nml/fincore)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg?style=flat-square)](https://opensource.org/licenses/MIT)
[![PHP Version](https://img.shields.io/badge/PHP-%5E8.1-777BB4.svg?style=flat-square)](https://www.php.net/)

NML FinCore is a robust, decoupled double-entry accounting engine designed for Laravel applications. It enables real-time ledger generation, polymorphic linking to transactional models, multi-SBU reporting, and strict period locks.

---

## 💼 Done-For-You ERP Integration & Accounting Consulting

Building a Laravel **ERP, POS, Inventory, or Billing system** and want a rock-solid accounting module integrated without spending weeks on accounting logic?

**Hire me for Done-For-You integration & consulting:**
* Full `nml-fincore` & `nml-fincore-pro` integration into your existing Laravel codebase
* Custom Chart of Accounts design & multi-branch (SBU) setup
* Automated ERP-to-Ledger posting hooks (Sales, Purchases, Payments, Inventory/COGS, Payroll)
* VAT / Tax rules, Multi-Currency & IAS 21 Forex Revaluation setup
* Custom financial statements, approval workflows, and team walkthrough

👉 **WhatsApp:** [+94 76 468 6371 (Chat on WhatsApp)](https://wa.me/94764686371?text=Hi%20Pramod%2C%20I%27m%20interested%20in%20NML%20FinCore%20ERP%20integration%20and%20consulting.)  
📧 **Email:** [premodsuraweera1@gmail.com](mailto:premodsuraweera1@gmail.com?subject=NML%20FinCore%20ERP%20Integration%20Inquiry)  
🌐 **Website:** [premod.me](https://premod.me/)

---

## 🚀 NML FinCore PRO (UI Kit & ERP Auto-Posting Engine)

Looking for a **Ready-Made QuickBooks-style Accounting Dashboard, Live Drill-Down Reports, and Zero-Accounting-Knowledge ERP Event Bridge**?

Check out **[NML FinCore PRO](https://github.com/Premod1/nml-fincore-pro)**!

<p align="center">
  <img src="docs/assets/fincore-pro-demo.gif" alt="NML FinCore PRO Demo" width="100%">
</p>

### 🌟 What's in FinCore PRO?
* **Full QuickBooks Online (QBO) UI Suite**: Chart of Accounts, Journal Voucher Manager, Trial Balance, Profit & Loss, Balance Sheet, and General Ledger.
* **Zero-Accounting-Knowledge Event Bridge (`FinCorePro::recordErpEvent`)**: Record Sales, Payments, Bills, and Expenses directly from ERP controllers without calculating Debits, Credits, VAT, or COGS!
* **Dynamic ERP Posting Rules UI (`/accounting/settings`)**: Accountants can dynamically re-map accounts from the browser without code changes.
* **Dual-Mode Integration**: Embeds seamlessly into your existing Bootstrap 4/5 or Blade ERP layout via Scoped CSS (`.fincore-scope`).

### 📦 Install FinCore PRO (Public Repository)
**[NML FinCore PRO](https://github.com/Premod1/nml-fincore-pro)** is publicly available on GitHub. Install directly via Composer:
```json
"repositories": [
    {
        "type": "vcs",
        "url": "https://github.com/Premod1/nml-fincore-pro.git"
    }
],
"require": {
    "nml/fincore-pro": "^1.0"
}
```

---

## Installation

Install the package via Composer:

```bash
composer require nml/fincore
```

### Migration Setup

The package migrations will be loaded automatically. Run the database migrations to create the necessary tables:

```bash
php artisan migrate
```

### Configuration (Optional)

Publish the configuration file to customize the table prefix, rounding tolerance, currency, and period locks:

```bash
php artisan vendor:publish --tag=fincore-config
```

---

## Core Feature List

* **Double-entry accounting engine**: Enforces exact balance matching for debit and credit lines within a configurable rounding tolerance.
* **Dynamic chart of accounts**: Classifies and rolls up accounts hierarchically under Assets, Liabilities, Equity, Revenue, and Expenses with parent-child relationship support.
* **Real-time general ledger generation**: Generates real-time ledger entries and balances.
* **Trial Balance reporting**: Dynamic Trial Balance generation based on date range and SBU codes.
* **Balance Sheet reporting**: Dynamic Balance Sheet generation showing Assets, Liabilities, and Equity.
* **Income Statement (P&L)**: Dynamic Profit & Loss reporting based on Revenue and Expense accounts.
* **Cash Flow statements (Indirect & Direct Method)**: Generates both Indirect Method and Direct Method Cash Flow statements with line-level `cash_flow_tag` categorization and Net Income reconciliation matrices.
* **Multi-SBU / branch reporting**: Tracks entries using Strategic Business Unit (SBU) codes for departmental or branch-level accounting.
* **Fiscal period locking & granular sub-ledger close controls**: Prevents retrospective postings to closed fiscal periods/years and supports independent soft-close, hard-close, override auditing, and re-opening for `ar`, `ap`, `inventory`, and `gl` sub-ledgers.
* **Polymorphic transaction linking**: Links journal entries directly to external source models (Invoices, Sales, Purchases, Payments).
* **Multi-currency support**: Supports transactions in foreign currencies with exchange rates, IAS 21 period-end unrealized forex revaluation, and realized forex gain/loss calculation on payment settlement.
* **Tax/VAT handling**: Enforces tax rules, inclusive/exclusive calculations, and automated tax line generation.
* **Fixed asset management**: Fixed asset register with purchase cost, accumulated depreciation, disposal gain/loss, partial/full scrap write-off, and IAS 16 revaluation surplus tracking.
* **Automated depreciation posting**: Automatically calculates and posts monthly depreciation across Straight-Line, Reducing Balance, Double Declining Balance (DDB), Sum-of-the-Years'-Digits (SYD), and Units of Production methods with Half-Year and Mid-Month conventions.
* **Budgeting, commitment control & variance reporting**: Sets monthly budget targets, enforces `WARN` / `ALLOW_WITH_JUSTIFICATION` / `HARD_BLOCK` policies, tracks Purchase Commitments/Encumbrances, supports budget transfers & roll-forwards, and generates variance reports.
* **Bank reconciliation matching**: Automatically matches bank statement transactions with ledger lines and supports manual clearing.
* **AR/AP ageing reports**: Tracks partner receivables and payables with FIFO payment allocation and ageing buckets.
* **Fiscal year closing engine**: Automatically zero-out temporary Revenue/Expense accounts and transfers Net Profit/Loss to Retained Earnings.
* **Automated revenue recognition & expense amortization (ASC 606 / IFRS 15)**: Supports straight-line, daily pro-rata, and milestone schedules with watermark tracking, prospective contract modifications, early termination settlements, and monthly waterfall forecasts.
* **Multi-dimensional cost center & profit center accounting**: Supports Cost Centers, Profit Centers, Departments, and Projects on journal lines with mandatory segment validation rules, segment-level P&L, and Cost Center budget variance reporting.
* **Intercompany transactions & group consolidation**: Automates reciprocal Due To / Due From entries across legal entities and generates consolidated Balance Sheets & Income Statements with currency harmonization and intercompany eliminations.
* **Comprehensive tax engine (WHT, compound & reverse charge)**: Supports multi-tier compound taxes (tax-on-tax), Input/Output VAT, reverse charge postings, Withholding Tax (WHT) certificates, partner tax exemptions, and tax audit summaries.
* **Automated bank statement import & parser**: Ingests OFX, QIF, SWIFT MT940, and ISO 20022 CAMT.053 bank statements with SHA-256 duplicate detection and automatic staging for reconciliation.
* **Customer & vendor credit/debit notes**: Issues Credit Memos (sales returns) and Vendor Debit Memos (purchase returns) with line-level invoice allocation and over-allocation protection.
* **Batch payment runs & disbursement files**: Generates SEPA ISO 20022 (`pain.001.001.03`), NACHA ACH, and CSV vendor disbursement files with one-click bulk AP settlement posting.
* **Early payment cash discounts & late interest**: Automates `2/10 Net 30` cash discount calculations (allowed/received) and overdue customer late payment interest accruals.
* **Flexible key-value transaction tagging**: Attach arbitrary custom analytical tags (e.g., `campaign`, `vehicle_id`) to journal lines and run tag-filtered Trial Balances & summary reports without modifying your Chart of Accounts.
* **Built-in financial ratios & KPI analytics**: Automatically computes Liquidity (Current/Quick/Cash), Solvency (Debt-to-Equity, Interest Coverage), Profitability (Gross/Net Margin, ROA, ROE), and Efficiency (Asset Turnover, DSO, DPO) ratios with historical trend comparisons.
* **Comparative financial statements (YoY / QoQ)**: Generates multi-period comparative Balance Sheets and Income Statements with absolute and percentage trend variance columns.
* **Parameterized journal entry templates**: Reusable memorized templates with safe formula-driven line calculations (e.g., `base_salary * 8%`) and one-click API or Artisan instantiation.
* **OECD SAF-T, XBRL & Excel compliance exports**: Exports standardized OECD SAF-T XML audit files, IFRS XBRL financial statements, and multi-tab Excel workbooks with live formulas.
* **Sub-ledger to GL reconciliation audit engine**: Automatically cross-verifies AR, AP, and Fixed Asset sub-ledgers against GL control accounts and flags untagged outlier transactions.
* **Vendor 1099 & tax form reporting**: Tracks vendor tax classifications (`1099-NEC`, `1099-MISC`, W-9 status), aggregates annual payments above statutory thresholds, and exports 1099 electronic filing schedules.
* **Cryptographic SHA-256 hash chaining**: Seals every posted journal entry onto an immutable cryptographic hash chain to detect silent database row tampering or deletions via `php artisan fincore:verify-ledger-integrity`.
* **Petty cash imprest fund management**: Manages custodian floats, disbursement vouchers with receipt references, and automated bank replenishment when balances dip below threshold.
* **Real-time accounting webhooks & domain events**: Dispatches native Laravel domain events (`JournalEntryPosted`, `FiscalPeriodClosed`, `BankReconciled`, `BudgetExceeded`, `ForexRevalued`) and HMAC-SHA256 signed HTTP webhooks with retry queues and delivery monitoring.
* **Full audit trail & activity logging**: Automatically logs all creations, updates, status transitions, and deletions, capturing user ID, IP address, user agent, and JSON diffs.

---

## Initialization

Seed the standard Chart of Accounts using the provided seeder or calling the initializer class directly:

### Option A: Using Laravel Database Seeder
Add the package seeder class to your main `database/seeders/DatabaseSeeder.php` file:

```php
public function run(): void
{
    $this->call(\Nml\FinCore\Database\Seeders\FinCoreSeeder::class);
}
```

Or run it directly from the terminal:

```bash
php artisan db:seed --class="Nml\FinCore\Database\Seeders\FinCoreSeeder"
```

### Option B: Programmatic Initialization
You can seed the standard Chart of Accounts programmatically (e.g., in a tenant setup flow or custom script):

```php
use Nml\FinCore\Services\ChartOfAccountsInitializer;

// Seeds the default chart of accounts (idempotent, safe to rerun)
ChartOfAccountsInitializer::initialize('LKR');
```

### Chart of Accounts Management

To create and manage custom accounts (including parent-child hierarchies), use the `Account` model:

#### Creating a Root Account
```php
use Nml\FinCore\Models\Account;
use Nml\FinCore\Enums\AccountType;

$assetsParent = Account::create([
    'code' => '1000',
    'name' => 'Assets',
    'type' => AccountType::ASSET->value,
    'subtype' => 'asset',
    'parent_id' => null, // Root account
]);
```

#### Creating a Sub-Account (Child Account)
Link it to its parent by passing the parent's `id`:
```php
$bankAccount = Account::create([
    'code' => '1100',
    'name' => 'Seylan Bank A/C',
    'type' => AccountType::ASSET->value,
    'subtype' => 'current_asset',
    'parent_id' => $assetsParent->id, // Linked to the parent account
]);

// Fetch full nested COA tree with rollup balances & depth, or safely re-parent accounts:
$coaTree = FinCore::getAccountTree(asOfDate: '2026-06-30', type: 'asset');
FinCore::reparentAccount($bankAccount->id, $newParentAssetId); // Blocks circular refs & cross-type moves
```

---

## Usage Scenarios

### 1. Creating and Posting a Journal Entry

Create a journal entry as a draft, validate it, and post it to the General Ledger.

```php
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Enums\JvType;

// Create the journal entry draft
$entry = FinCore::createJournalEntry([
    'date' => '2026-06-18',
    'reference' => 'INV-2026-0001',
    'type' => JvType::GENERAL->value,
    'description' => 'Credit sale invoice registration',
    'sbu_code' => 'COLOMBO_SBU',
    'journalable_type' => 'App\Models\Invoice', // Optional polymorphic model link
    'journalable_id' => 45,
    'lines' => [
        [
            'account_id' => 3, // Accounts Receivable (Asset)
            'type' => 'debit',
            'amount' => 50000.00,
            'description' => 'Debit A/R for customer invoice'
        ],
        [
            'account_id' => 20, // Sales Revenue (Revenue)
            'type' => 'credit',
            'amount' => 50000.00,
            'description' => 'Credit Sales Revenue'
        ]
    ]
]);

// Post to General Ledger (Performs balance matching & period lock checks)
try {
    $entry->post();
} catch (\Nml\FinCore\Exceptions\AccountingException $e) {
    // Handle validation errors (e.g., Unbalanced Debits/Credits or Closed Period)
    Log::error($e->getMessage());
}
```

#### 1.1. Creating a Manual Journal Voucher (JV)
For manual journal adjustments entered by accountants via a voucher UI, collect the form inputs (rows with Account, Type, Debit/Credit, and optional Notes) and post them directly:

```php
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Enums\JvType;

// Map the dynamic rows of a manual JV interface to the lines array:
$entry = FinCore::createJournalEntry([
    'date' => '2026-06-18',
    'reference' => 'JV-2026-0045',
    'type' => JvType::GENERAL->value,
    'description' => 'Manual adjustment for prepaid rent',
    'lines' => [
        [
            'account_id' => 12, // Prepaid Expense Account
            'type' => 'debit',
            'amount' => 15000.00, // Debit amount from Row 1
            'description' => 'Amortization of rent'
        ],
        [
            'account_id' => 25, // Rent Expense Account
            'type' => 'credit',
            'amount' => 15000.00, // Credit amount from Row 2
            'description' => 'Corresponding rent credit'
        ]
    ]
]);

// Post to ledger
$entry->post();
```

#### Parameter Details

* **`type`**: Indicates the category of the journal entry. Developers should use the `Nml\FinCore\Enums\JvType` enum:
  * `JvType::GENERAL->value` (`'general'`): Normal business transactions (e.g., sales invoices, supplier purchases, payments).
  * `JvType::ADJUSTMENT->value` (`'adjustment'`): End-of-period adjustments (e.g., depreciation, accruals, prepayments).
  * `JvType::CLOSING->value` (`'closing'`): Year-end closing entries to reset revenue/expense balances to the retained earnings account.
* **`sbu_code`**: Strategic Business Unit (Branch, Department, or Division) code. Tagging entries with this code enables department-wise or branch-wise filtering on all financial statements.
* **`journalable_type` & `journalable_id`**: Polymorphic relationship columns that map this journal entry to the source document in the ERP (e.g., `App\Models\Invoice` or `App\Models\Payment`). This provides an audit trail back to the originating business transaction.

### 2. Generating a Trial Balance

Generate a Trial Balance report within a specific date range or filter by SBU.

```php
use Nml\FinCore\Facades\FinCore;

$trialBalance = FinCore::getTrialBalance(
    startDate: '2026-01-01',
    endDate: '2026-06-30',
    sbuCode: 'COLOMBO_SBU' // Optional SBU filter
);

// Format of the returned array:
// [
//     'accounts' => [
//          ['account' => AccountModel, 'debit' => 50000.00, 'credit' => 0.00, 'balance' => 50000.00],
//          ...
//      ],
//     'total_debits' => 50000.00,
//     'total_credits' => 50000.00,
//     'is_balanced' => true
// ]
```

### 3. Generating an Income Statement (Profit & Loss)

Get the revenue, expense, and net income metrics for a specified period.

```php
use Nml\FinCore\Facades\FinCore;

$incomeStatement = FinCore::getIncomeStatement(
    startDate: '2026-04-01',
    endDate: '2026-06-30'
);

$netIncome = $incomeStatement['net_income'];
$totalRevenue = $incomeStatement['revenue']['total'];
$totalExpenses = $incomeStatement['expenses']['total'];
```

### 4. Generating a Balance Sheet

Generate the statement of financial position as of a specific date.

```php
use Nml\FinCore\Facades\FinCore;

$balanceSheet = FinCore::getBalanceSheet(
    date: '2026-06-18'
);

$assets = $balanceSheet['assets']['total'];
$liabilities = $balanceSheet['liabilities']['total'];
$equity = $balanceSheet['equity']['total'];
$currentYearEarnings = $balanceSheet['current_year_earnings']; // Net profit/loss dynamically rolled into equity if fiscal year is unclosed
$isBalanced = $balanceSheet['is_balanced']; // Assets = Liabilities + Equity
```

### 5. Generating a General Ledger (Account Ledger)

Generate a detailed General Ledger report for a specific account, supporting memory-efficient pagination for large datasets:

```php
use Nml\FinCore\Facades\FinCore;

$ledger = FinCore::getGeneralLedger(
    accountId: 3, // Accounts Receivable
    startDate: '2026-01-01',
    endDate: '2026-06-30',
    sbuCode: 'COLOMBO_SBU',
    perPage: 50,  // Optional pagination limit
    page: 1       // Optional page number
);

foreach ($ledger['accounts'] as $accountReport) {
    $account = $accountReport['account']; // Account model instance
    $openingBalance = $accountReport['opening_balance'];
    $closingBalance = $accountReport['closing_balance'];
    
    // Pagination metadata (only returned if perPage is specified)
    $pagination = $accountReport['pagination'] ?? null;
    
    foreach ($accountReport['entries'] as $entry) {
        $entryNumber = $entry['entry_number'];
        $date = $entry['date'];
        $type = $entry['type']; // 'debit' or 'credit'
        $amount = $entry['amount'];
        $runningBalance = $entry['running_balance'];
    }
}
```

### 6. Generating a Cash Flow Statement

Generate a Cash Flow statement (indirect method) for a date range:

```php
use Nml\FinCore\Facades\FinCore;

$cashFlow = FinCore::getCashFlowStatement(
    startDate: '2026-01-01',
    endDate: '2026-06-30'
);

$operatingTotal = $cashFlow['operating_activities']['total'];
$investingTotal = $cashFlow['investing_activities']['total'];
$financingTotal = $cashFlow['financing_activities']['total'];
$netIncreaseDecrease = $cashFlow['net_increase_decrease'];
$beginningCash = $cashFlow['beginning_cash'];
$endingCash = $cashFlow['ending_cash'];
$isReconciled = $cashFlow['is_reconciled']; // true if beginningCash + netIncreaseDecrease matches endingCash

// Direct Method Cash Flow Statement (tag cash lines with 'customer_receipts', 'supplier_payments', 'employee_wages', 'taxes_paid', 'investing_outflow', 'financing_inflow', etc.)
$directCf = FinCore::getDirectCashFlowStatement(
    startDate: '2026-01-01',
    endDate: '2026-06-30',
    sbuCode: 'COLOMBO_SBU' // Optional
);
// Returns: operating_activities, investing_activities, financing_activities, is_reconciled, reconciliation_matrix
```

### 7. Managing Entry Statuses

Transitions draft entries to submitted, and void or reject them:

```php
// Submit for review
$entry->submit($userId);

// Reject and send back to draft
$entry->returnToDraft('Reason for rejection');

// Void posted journal entry
$entry->void();
```

### 8. Advanced: Tax/VAT & Multi-Currency

#### Registering a Tax Rate
Create a tax rate mapping it to a general ledger account for tax postings:

```php
use Nml\FinCore\Models\Tax;

$vatTax = Tax::create([
    'name' => 'VAT 15%',
    'code' => 'VAT-15',
    'rate' => 15.00,
    'account_id' => 15, // Output VAT Payable account ID
    'is_active' => true
]);
```

#### Creating a Multi-Currency Entry with Automatic Tax Calculation
When creating a foreign currency transaction with tax:
1. Provide the `currency` (e.g. `'USD'`) and `exchange_rate` (e.g. `300.000000`).
2. Provide `fc_amount` (Foreign Currency amount) on lines. The system automatically computes the functional currency `amount = fc_amount * exchange_rate`.
3. Provide `tax_id` and `tax_behavior` (`'inclusive'` or `'exclusive'`). The system calculates the tax and automatically creates the corresponding tax ledger entry.

```php
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Enums\JvType;

$entry = FinCore::createJournalEntry([
    'date' => '2026-06-18',
    'reference' => 'TX-USD-001',
    'type' => JvType::GENERAL->value,
    'description' => 'Foreign sale invoice with tax',
    'currency' => 'USD',
    'exchange_rate' => 300.000000,
    'lines' => [
        [
            'account_id' => 3, // Accounts Receivable (Asset)
            'type' => 'debit',
            'fc_amount' => 115.00, // Total USD including tax
            'description' => 'A/R for foreign sale'
        ],
        [
            'account_id' => 20, // Sales Revenue (Revenue)
            'type' => 'credit',
            'fc_amount' => 115.00,
            'tax_id' => $vatTax->id,
            'tax_behavior' => 'inclusive', // Tax amount (15 USD / 4500 LKR) is extracted and posted to Output VAT
            'description' => 'Sales revenue inclusive of VAT'
        ]
    ]
]);

// Post to ledger. Validates balancing in both USD (115.00) and LKR (34500.00).
$entry->post();
```

#### Period-End Unrealized Forex Revaluation Engine
In multi-currency accounting (IAS 21), foreign-currency denominated monetary balances (Bank accounts, Accounts Receivable, Accounts Payable, short/long-term debt) must be revalued at period-end closing exchange rates. Non-monetary accounts (such as Merchandise Inventory, Fixed Assets, Prepayments, and Equity) are strictly excluded from revaluation.

FinCore provides automated period-end revaluation calculations, automated adjusting journal entry generation (unrealized gain/loss), and automatic reversing entry generation on the first day of the subsequent fiscal period:

```php
use Nml\FinCore\Facades\FinCore;

// 1. Preview / calculate revaluation without writing entries to the database
$preview = FinCore::calculateForexRevaluation(
    asOfDate: '2026-06-30',
    closingRates: [
        'USD' => 320.000000,
        'EUR' => 345.500000,
    ]
);

// Returns itemized details, total_gain, total_loss, and net_gain_loss:
// [
//     'as_of_date'    => '2026-06-30',
//     'total_gain'    => 20000.0,
//     'total_loss'    => 4000.0,
//     'net_gain_loss' => 16000.0,
//     'items'         => [ ... ]
// ]

// 2. Perform automated revaluation and post adjusting journal entries
$result = FinCore::revalueForexBalances(
    asOfDate: '2026-06-30',
    closingRates: [
        'USD' => 320.000000,
        'EUR' => 345.500000,
    ],
    autoReverse: true, // Automatically generates reversing entry on 1st day of next period
    reversalDate: null // Optional: defaults to next fiscal period start date or next day
);

// $result contains:
// - 'journal_entries': array of posted revaluation adjusting entries
// - 'reversal_entries': array of posted reversing entries
// - 'journal_entry': primary revaluation entry
// - 'reversal_entry': primary auto-reversal entry

// 3. Manual reversal of an existing revaluation entry (if autoReverse was false):
$reversal = FinCore::reverseForexRevaluationEntry(
    entry: $result['journal_entry'],
    reversalDate: '2026-07-01'
);

// 4. Realized Forex Gain/Loss on Payment Settlement (AR or AP)
$fxSettlement = FinCore::settleForeignCurrencyPayment([
    'settlement_type'    => 'receivable', // 'receivable' or 'payable'
    'date'               => '2026-07-10',
    'currency'           => 'USD',
    'fc_amount'          => 1000.00,
    'billing_rate'       => 300.00,
    'settlement_rate'    => 315.00,
    'control_account_id' => $arAccountId,
    'bank_account_id'    => $bankAccountId,
    'gain_account_id'    => $realizedFxGainAccountId,
    'loss_account_id'    => $realizedFxLossAccountId,
]);
// Returns: ['journal_entry', 'billed_functional', 'settled_functional', 'realized_gain_loss', 'is_gain']
```

### 9. Fixed Assets & Depreciation

#### Registering a Fixed Asset
Register a fixed asset with purchase costs, depreciation parameters, and its target ledger accounts:

```php
use Nml\FinCore\Models\FixedAsset;

$asset = FixedAsset::create([
    'name' => 'Delivery Van',
    'code' => 'FA-VAN-001',
    'purchase_date' => '2026-01-01',
    'purchase_cost' => 2400000.00,
    'salvage_value' => 400000.00,
    'useful_life_years' => 5,
    'depreciation_method' => 'straight_line', // 'straight_line' or 'reducing_balance'
    'depreciation_rate' => 20.00, // 20% annual rate
    'asset_account_id' => 5, // Motor Vehicles cost account
    'accumulated_depreciation_account_id' => 6, // Accumulated Depreciation account
    'depreciation_expense_account_id' => 25, // Depreciation Expense account
    'status' => 'active'
]);
```

#### Calculating and Posting Depreciation
Calculate monthly depreciation for a specific asset or all active assets, which automatically creates and posts the corresponding double-entry journal:

```php
use Nml\FinCore\Facades\FinCore;

// 1. Calculate the monthly depreciation amount for a specific asset
$amount = FinCore::calculateMonthlyDepreciation($asset, '2026-06-30');

// 2. Post depreciation for a specific asset (Creates Debit Depreciation Expense, Credit Accumulated Depreciation)
$entry = FinCore::postDepreciationForAsset($asset->id, '2026-06-30');

// 3. Post monthly depreciation for all active fixed assets in bulk
$results = FinCore::postDepreciationForAllActiveAssets('2026-06-30');

// 4. Multi-Method & Convention Support (DDB, SYD, Units of Production, Half-Year / Mid-Month)
// Set `depreciation_method` to: 'straight_line', 'reducing_balance', 'double_declining_balance', 'sum_of_years_digits', or 'units_of_production'
// Set `depreciation_convention` to: 'full_month' (default), 'half_year', or 'mid_month'
$uopEntry = FinCore::postDepreciationForAsset($generatorAsset->id, '2026-06-30', unitsProduced: 2500);

// 5. Fixed Asset Lifecycle: Disposal, Write-Off / Impairment, and IAS 16 Revaluation
$disposal = FinCore::disposeFixedAsset($asset->id, '2026-07-15', proceeds: 130000.00, proceedsAccountId: $bankId, gainLossAccountId: $gainLossId);
$impairment = FinCore::writeOffFixedAsset($asset->id, '2026-08-01', lossAccountId: $impairmentLossId, writeOffAmount: 25000.00, reason: 'Partial impairment');
$reval = FinCore::revalueFixedAsset($building->id, '2026-12-31', fairValue: 650000.00, revaluationSurplusAccountId: $surplusEquityId, revaluationLossAccountId: $lossId);
```

---

### 10. Budgeting & Variance Reporting

#### Setting Monthly Budget Targets
Set a target monthly budget amount for a specific account and SBU:

```php
use Nml\FinCore\Facades\FinCore;

$budget = FinCore::setMonthlyBudget(
    accountId: 25, // Depreciation Expense account
    year: 2026,
    month: 6,
    amount: 40000.00,
    sbuCode: 'COLOMBO_SBU' // Optional
);
```

#### Generating a Budget vs. Actual Variance Report
Fetch target budgets, actual ledger movements, and variance details for a specific month:

```php
use Nml\FinCore\Facades\FinCore;

$report = FinCore::getBudgetVarianceReport(
    year: 2026,
    month: 6,
    sbuCode: 'COLOMBO_SBU' // Optional
);

foreach ($report as $row) {
    $accountName = $row['account_name'];
    $budgetAmount = $row['budget_amount'];
    $actualAmount = $row['actual_amount'];
    $variance = $row['variance']; // Positive is Favorable, Negative is Unfavorable
    $variancePercentage = $row['variance_percentage'];
    $status = $row['status']; // 'Favorable' or 'Unfavorable'
}

// Real-Time Budget Enforcement, Encumbrances/Commitments, Transfers & Roll-Forward
$check = FinCore::checkBudgetAvailability($expenseAccountId, 2026, 6, 25000.00, policyOverride: 'HARD_BLOCK');
$poCommitment = FinCore::createBudgetCommitment(['account_id' => $expenseAccountId, 'year' => 2026, 'month' => 6, 'amount' => 50000.00, 'description' => 'PO-101']);
FinCore::releaseBudgetCommitment($poCommitment->id, 'liquidated');
FinCore::transferBudget($fromAccountId, $toAccountId, 2026, 6, 20000.00);
FinCore::rollForwardUnusedBudget($expenseAccountId, 2026, 6, 2026, 7);
```

---

### 11. Bank Reconciliation Matcher

#### Starting a Bank Reconciliation Statement
Create a bank reconciliation session for a specific bank ledger account, date, opening and closing balance:

```php
use Nml\FinCore\Facades\FinCore;

$reconciliation = FinCore::createReconciliation(
    accountId: 1, // Bank Account
    statementDate: '2026-06-30',
    openingBalance: 150000.00,
    closingBalance: 185000.00
);
```

#### Fetching Unreconciled Ledger Lines
Get all posted journal entry lines for this account that remain uncleared:

```php
use Nml\FinCore\Facades\FinCore;

$unreconciled = FinCore::getUnreconciledLines(
    accountId: 1,
    endDate: '2026-06-30'
);
```

#### Running the Auto-Matcher
Match uploaded bank statement transactions against unreconciled ledger entries automatically. The engine matches based on exact amount, type (debit/credit), and transaction date differences:

```php
use Nml\FinCore\Facades\FinCore;

$statementTransactions = [
    ['date' => '2026-06-10', 'amount' => 5000.00, 'type' => 'debit', 'reference' => 'TXN-1'],
    ['date' => '2026-06-15', 'amount' => 30000.00, 'type' => 'credit', 'reference' => 'TXN-2'],
];

$results = FinCore::autoMatchStatementTransactions(
    reconciliationId: $reconciliation->id,
    statementTransactions: $statementTransactions
);

$matched = $results['matched'];     // List of successfully matched items
$unmatched = $results['unmatched']; // List of bank statement items not found in ledger
```

#### Manual Clear and Finalization
Reconcile lines manually or finalize the statement. Finalization requires the cleared balance to match the statement closing balance perfectly:

```php
use Nml\FinCore\Facades\FinCore;

// Manually clear a ledger line
FinCore::manuallyClearLine($reconciliation->id, $lineId = 42, '2026-06-25');

// Rule-Based Auto-Matcher with regex narration & confidence scoring
FinCore::createBankMatchingRule(['name' => 'Vendor Wire Rule', 'amount_tolerance' => 0.05, 'date_window_days' => 3, 'narration_regex' => '/ACME/i', 'min_confidence' => 75]);
$ruleMatches = FinCore::matchBankReconciliationByRules($reconciliation->id, autoClear: true);

// Finalize and close the reconciliation statement
FinCore::finalizeReconciliation($reconciliation->id);
```

---

### 12. Accounts Receivable (AR) & Accounts Payable (AP) Ageing Reports

#### Recording Entries with Partner Metadata
To track receivables and payables per customer or vendor, pass the polymorphic `partnerable` object and optional `due_date` when creating double-entry records:

```php
use Nml\FinCore\Facades\FinCore;

// Create sales invoice entry with partner tracking
$entry = FinCore::createJournalEntry([
    'date' => '2026-06-01',
    'reference' => 'INV-2026-001',
    'lines' => [
        [
            'account_id' => 3, // Accounts Receivable (Receivable type)
            'type' => 'debit',
            'amount' => 120000.00,
            'due_date' => '2026-06-30',
            'partnerable_type' => 'App\Models\Customer',
            'partnerable_id' => 105,
            'description' => 'Sales invoice for Customer #105'
        ],
        [
            'account_id' => 20, // Sales Revenue
            'type' => 'credit',
            'amount' => 120000.00
        ]
    ]
]);
$entry->post();
```

#### Generating Ageing Reports
Fetch the ageing analysis report for all partners. The engine allocates credits against debits using a FIFO (First In, First Out) algorithm and classifies outstanding amounts into age buckets based on the `due_date`:

By default, the engine tracks Accounts Receivable using code `1200` (or accounts with subtype `receivable`) and Accounts Payable using code `2000` (or accounts with subtype `payable`). You can customize these codes in `config/accounting.php` (`ar_account_codes` and `ap_account_codes`) or pass specific account IDs directly.

```php
use Nml\FinCore\Facades\FinCore;

// 1. Get Accounts Receivable Ageing Report (Default configured AR accounts)
$arReport = FinCore::getReceivablesAgeingReport('2026-06-30');

// 2. Get Accounts Payable Ageing Report (Default configured AP accounts)
$apReport = FinCore::getPayablesAgeingReport('2026-06-30');

// 3. (Optional) Filter by specific Account IDs
$customArReport = FinCore::getReceivablesAgeingReport('2026-06-30', [$arAccountId]);
$customApReport = FinCore::getPayablesAgeingReport('2026-06-30', [$apAccountId]);

foreach ($arReport as $row) {
    $partnerName = $row['partner_name'];
    $totalOutstanding = $row['total_outstanding'];
    $current = $row['current'];       // Not due yet
    $bucket1 = $row['1_30'];          // 1 - 30 days overdue
    $bucket2 = $row['31_60'];         // 31 - 60 days overdue
    $bucket3 = $row['61_90'];         // 61 - 90 days overdue
    $bucket4 = $row['91_plus'];       // 91+ days overdue
}
```

---

### 13. Fiscal Year-End Closing Engine

#### Closing a Fiscal Year
At the end of a fiscal year, close the year by calling `closeFiscalYear`. The engine automatically:
1. Calculates the net balance of all Revenue and Expense accounts for that year.
2. Generates and posts a closing journal entry on the last day of the fiscal year, transferring the net profit or loss to the specified Retained Earnings account.
3. Sets the balance of all Revenue and Expense accounts to zero relative to the next period.
4. Marks the `FiscalYear` and all its monthly `FiscalPeriod`s as closed, locking them against future postings or modifications.

```php
use Nml\FinCore\Facades\FinCore;

// Close Fiscal Year ID 1, transferring net profit/loss to Retained Earnings Account ID 8
$closingEntry = FinCore::closeFiscalYear(
    fiscalYearId: 1,
    retainedEarningsAccountId: 8,
    userId: 1 // Optional user ID of the approver
);

// Or generate full Year-End Closing Voucher + Multi-Currency Opening Balance Carry-Forward for Year N+1:
$yearEnd = FinCore::generateYearEndClosingAndOpeningVouchers(
    fiscalYearId: 1,
    retainedEarningsAccountId: 8,
    userId: 1,
    postOpeningVoucher: false // Set true to auto-post opening balance voucher on Year N+1 start date
);
```

---

### 14. Audit Trail / Activity Log

#### Retrieving Audit History
The engine automatically logs all creations, updates, state changes (`submitted`, `posted`, `voided`), and deletions of journal entries. This includes capturing the actor's user ID, IP address, user agent, action type, and a JSON diff of modified attributes (`old_values` vs `new_values`).

Retrieve the history for any journal entry:
```php
use Nml\FinCore\Facades\FinCore;

$logs = FinCore::getAuditHistory($journalEntryId);

foreach ($logs as $log) {
    Log::info("Action: " . $log->action);
    Log::info("Performed by User: " . $log->user_id);
    Log::info("IP: " . $log->ip_address);
    Log::info("User Agent: " . $log->user_agent);
    Log::info("Old State: ", (array) $log->old_values);
    Log::info("New State: ", (array) $log->new_values);
}
```

---

### 15. Recurring & Scheduled Journal Entries Engine

Automate recurring journal vouchers for subscriptions, lease amortizations, rent, prepayment recognition, and interest accruals. Supports fixed amounts, dynamic formulas, configurable frequencies, iteration tracking, expiration dates, and automated Artisan command processing.

#### Creating a Recurring Journal Entry Template

```php
use Nml\FinCore\Facades\FinCore;

// 1. Fixed-amount recurring entry (e.g. Monthly Office Rent)
$recurringRent = FinCore::createRecurringEntry([
    'name'           => 'Monthly Office Rent',
    'code'           => 'REC-RENT',
    'frequency'      => 'monthly',    // 'daily', 'weekly', 'monthly', 'quarterly', 'annually', 'custom'
    'interval'       => 1,            // Every 1 month
    'start_date'     => '2026-01-01',
    'end_date'       => '2026-12-31', // Optional expiration date
    'max_iterations' => 12,           // Optional iteration limit
    'auto_post'      => true,         // Automatically post to GL, or false to create drafts
    'lines_template' => [
        [
            'account_id'  => 18, // Rent Expense
            'type'        => 'debit',
            'amount'      => 75000.00,
            'description' => 'Office Rent for {month_name} {year} ({iteration}/{max_iterations})',
        ],
        [
            'account_id'  => 2,  // Bank Account
            'type'        => 'credit',
            'amount'      => 75000.00,
            'description' => 'Rent Payment - {month_name} {year}',
        ],
    ],
]);

// 2. Dynamic formula-based recurring entry (e.g. Prepaid Insurance Amortization)
$prepaymentAmortization = FinCore::createRecurringEntry([
    'name'           => 'Prepaid Insurance Amortization',
    'code'           => 'AMORT-INS',
    'frequency'      => 'monthly',
    'start_date'     => '2026-01-01',
    'max_iterations' => 12,
    'auto_post'      => true,
    'metadata'       => [
        'total_amount' => 120000.00,
    ],
    'lines_template' => [
        [
            'account_id'     => 19, // Insurance Expense
            'type'           => 'debit',
            'amount_formula' => 'total_amount / max_iterations', // Evaluates to 10,000/month
            'description'    => 'Monthly Insurance Amortization - Month {iteration}/{max_iterations}',
        ],
        [
            'account_id'     => 5,  // Prepaid Expenses
            'type'           => 'credit',
            'amount_formula' => 'total_amount / max_iterations',
            'description'    => 'Amortization offset',
        ],
    ],
]);
```

#### Processing Recurring Entries Programmatically

```php
// Process all recurring entries that are due as of a specific date:
$result = FinCore::processDueRecurringEntries('2026-06-01');

// Process a single specific recurring entry:
$entry = FinCore::processRecurringEntry($recurringRent, runDate: '2026-06-01');
```

#### Processing via Artisan CLI and Task Scheduler

Run the artisan command to process all due recurring entries:

```bash
php artisan fincore:process-recurring
```

Options:
```bash
# Process entries due as of a specific reference date
php artisan fincore:process-recurring --date=2026-06-01

# Process a specific recurring entry by ID
php artisan fincore:process-recurring --id=5 --force
```

In your Laravel application's `routes/console.php` (or `app/Console/Kernel.php`), schedule it to run automatically daily:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('fincore:process-recurring')->dailyAt('00:05');
```

---

### 16. Multi-Level Journal Entry Approval Workflow (Maker-Checker)

Enforce enterprise internal financial controls, maker-checker segregation of duties, and role-based monetary approval thresholds.

#### Enabling / Disabling the Workflow
The approval workflow is completely optional and configurable via your ERP's `.env` file:

```env
# Set to false to allow direct posting from draft without approval (Default for small teams)
ACCOUNTING_APPROVAL_WORKFLOW_ENABLED=false

# Set to true to enforce multi-level maker-checker approval controls
ACCOUNTING_APPROVAL_WORKFLOW_ENABLED=true
```

When disabled (`false`), any draft journal entry can be posted directly via `$entry->post()` without requiring approval or maker-checker validations.

#### Status Lifecycle
```
DRAFT ➔ PENDING_APPROVAL ➔ APPROVED ➔ POSTED
                     └───► REJECTED (with mandatory reason)
```

#### Configuration & Role Resolver (Method 1: Hooking Host ERP System)
Configure approval thresholds in `config/accounting.php`, and hook your host ERP application's User & Role system (such as Spatie Laravel Permission or custom RBAC) via the `role_checker` callback:

```php
// config/accounting.php
'approval_workflow' => [
    'enabled' => env('ACCOUNTING_APPROVAL_WORKFLOW_ENABLED', true),
    'enforce_maker_checker' => env('ACCOUNTING_ENFORCE_MAKER_CHECKER', true),

    // Method 1: Hook ERP's user/role system
    'role_checker' => function ($userId, string $requiredRole): bool {
        $user = \App\Models\User::find($userId);
        return $user ? $user->hasRole($requiredRole) : false;
    },

    // Amount-based approval thresholds
    'thresholds' => [
        [
            'level'      => 1,
            'max_amount' => 50000.00,
            'role'       => 'accountant',
        ],
        [
            'level'      => 2,
            'max_amount' => 500000.00,
            'role'       => 'finance_manager',
        ],
        [
            'level'      => 3,
            'max_amount' => null, // Over 500,000 LKR
            'role'       => 'cfo',
        ],
    ],
],
```

You can also register or override the role checker dynamically in your ERP's `AppServiceProvider.php`:
```php
use Nml\FinCore\Facades\FinCore;

FinCore::setRoleChecker(function ($userId, $requiredRole) {
    return \App\Models\User::find($userId)?->hasRole($requiredRole) ?? false;
});
```

#### Submitting, Approving, and Rejecting Entries

```php
use Nml\FinCore\Facades\FinCore;

// 1. Maker creates a draft journal entry
$entry = FinCore::createJournalEntry([
    'date'        => '2026-06-01',
    'created_by'  => $makerId,
    'description' => 'Supplier payment voucher',
    'lines'       => [ ... ],
]);

// 2. Submit for approval
$entry->submitForApproval(userId: $makerId);
// Status is now 'pending_approval'

// 3. Check if current logged-in user can approve (Maker-Checker check + Threshold check)
if (FinCore::canApproveJournalEntry($entry, userId: $approverId)) {
    // 4. Approve entry
    FinCore::approveJournalEntry(
        entry: $entry,
        approverId: $approverId,
        comment: 'Verified with vendor invoice'
    );
    // Status is now 'approved'

    // 5. Post to General Ledger
    $entry->post();
    // Status is now 'posted'
} else {
    // Or reject with mandatory reason
    FinCore::rejectJournalEntry(
        entry: $entry,
        approverId: $approverId,
        reason: 'Missing tax invoice attachment'
    );
    // Status is now 'rejected'
}

// 6. Maker can revise a rejected entry back to draft:
$entry->returnToDraft('Updated invoice attached');
```

#### ERP Controller & UI Implementation Guide

##### 1. Approval Controller (`app/Http/Controllers/JournalEntryApprovalController.php`)
```php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\JournalEntry;

class JournalEntryApprovalController extends Controller
{
    // List pending approvals for currently authenticated user
    public function index()
    {
        $pendingEntries = FinCore::getPendingApprovals(userId: auth()->id());
        return view('accounting.approvals.index', compact('pendingEntries'));
    }

    // Submit draft entry for approval
    public function submit($id)
    {
        $entry = JournalEntry::findOrFail($id);
        $entry->submitForApproval(userId: auth()->id());
        return back()->with('success', 'Entry submitted for approval.');
    }

    // Approve entry
    public function approve(Request $request, $id)
    {
        $entry = JournalEntry::findOrFail($id);
        FinCore::approveJournalEntry($entry, auth()->id(), $request->input('comment'));
        $entry->post(); // Post directly upon approval
        return back()->with('success', 'Journal entry approved and posted.');
    }

    // Reject entry
    public function reject(Request $request, $id)
    {
        $request->validate(['reason' => 'required|string|min:5']);
        $entry = JournalEntry::findOrFail($id);
        FinCore::rejectJournalEntry($entry, auth()->id(), $request->input('reason'));
        return back()->with('warning', 'Journal entry rejected.');
    }
}
```

##### 2. Blade UI View (`resources/views/accounting/entries/show.blade.php`)
```blade
<div class="card p-4">
    <h4>Journal Entry: {{ $entry->entry_number }}</h4>
    <p>Status: <span class="badge bg-primary">{{ strtoupper($entry->status->value) }}</span></p>
    <p>Total Amount: {{ number_format($entry->getDebitSum(), 2) }} {{ $entry->currency }}</p>

    <div class="actions mt-3">
        {{-- Submit Button for Maker --}}
        @if($entry->status->value === 'draft')
            <form action="{{ route('entries.submit', $entry->id) }}" method="POST">
                @csrf
                <button type="submit" class="btn btn-primary">Submit for Approval</button>
            </form>
        @endif

        {{-- Conditional Approve / Reject Buttons (Maker-Checker & Threshold validated) --}}
        @if(FinCore::canApproveJournalEntry($entry, auth()->id()))
            <form action="{{ route('entries.approve', $entry->id) }}" method="POST" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-success">✓ Approve & Post</button>
            </form>

            <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#rejectModal">
                ✗ Reject
            </button>
        {{-- Maker Warning if Maker Views Own Entry --}}
        @elseif($entry->created_by === auth()->id() && $entry->status->value === 'pending_approval')
            <div class="alert alert-warning py-1 px-2 d-inline-block">
                🔒 Maker-Checker Enforced: You created this entry, so another authorized user must approve it.
            </div>
        @endif
    </div>

    {{-- Approval Audit Trail Timeline --}}
    <h5 class="mt-4">Approval Trail:</h5>
    <ul class="list-group">
        @foreach(FinCore::getApprovalHistory($entry) as $history)
            <li class="list-group-item d-flex justify-content-between">
                <div>
                    <span class="badge {{ $history->action === 'approved' ? 'bg-success' : 'bg-danger' }}">
                        {{ strtoupper($history->action) }}
                    </span>
                    by User #{{ $history->approver_id }} (Role: {{ $history->role }})
                    @if($history->comment)
                        <div class="text-muted small mt-1">Note: "{{ $history->comment }}"</div>
                    @endif
                </div>
                <span class="text-muted small">{{ $history->created_at->format('Y-m-d H:i') }}</span>
            </li>
        @endforeach
    </ul>
</div>
```

---

### 17. Automated Revenue Recognition & Expense Amortization Engine (ASC 606 / IFRS 15)

Automate deferred revenue recognition (e.g., annual SaaS subscriptions, support contracts, project retainers) and prepaid expense amortization (e.g., annual insurance, office leases) across contract periods with strict watermark idempotency, prospective contract modifications, early termination handling, and monthly waterfall forecasts.

#### Supported Recognition Methods
* **`straight_line`**: Equal monthly installments across the contract period (final period absorbs any rounding remainder).
* **`daily_pro_rata`**: Exact calendar-day allocation per month (`amount * days_in_month / total_contract_days`), ideal for mid-month starts and leap years.
* **`milestone`**: Recognizes revenue/expense only when explicit project milestones (percentage or fixed amount) are marked completed.

#### A. Creating a Straight-Line Deferred Revenue Schedule (SaaS / Annual Contract)
When your ERP collects an annual subscription upfront, book the cash to **Deferred Revenue (Liability)** and attach a recognition schedule:

```php
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Enums\RecognitionType;
use Nml\FinCore\Enums\RecognitionMethod;

// 1. Create a 12-month Straight-Line Deferred Revenue schedule (Rs. 10,000/month)
$schedule = FinCore::createRecognitionSchedule([
    'name'                => 'Annual SaaS Plan - Acme Corp',
    'type'                => RecognitionType::DEFERRED_REVENUE->value, // Posts: Dr Deferred Revenue, Cr Revenue
    'method'              => RecognitionMethod::STRAIGHT_LINE->value,
    'deferred_account_id' => 14, // Deferred Subscription Revenue (Liability)
    'pnl_account_id'      => 20, // SaaS Subscription Revenue (Revenue)
    'total_amount'        => 120000.00,
    'start_date'          => '2026-01-01',
    'end_date'            => '2026-12-31',
    'sbu_code'            => 'COLOMBO_SBU',
    'sourceable_type'     => 'App\Models\Subscription', // Optional polymorphic ERP link
    'sourceable_id'       => 108,
    'partnerable_type'    => 'App\Models\Customer',
    'partnerable_id'      => 42,
]);
```

#### B. Creating a Daily Pro-Rata Prepaid Expense Schedule
```php
$insuranceSchedule = FinCore::createRecognitionSchedule([
    'name'                => 'Annual Office Insurance Policy',
    'type'                => RecognitionType::PREPAID_EXPENSE->value, // Posts: Dr Insurance Expense, Cr Prepaid Expense
    'method'              => RecognitionMethod::DAILY_PRO_RATA->value,
    'deferred_account_id' => 12, // Prepaid Insurance (Asset)
    'pnl_account_id'      => 28, // Insurance Expense (Expense)
    'total_amount'        => 59000.00,
    'start_date'          => '2026-01-15',
    'end_date'            => '2026-03-14',
]);
```

#### C. Creating & Completing a Milestone-Based Schedule
```php
$projectSchedule = FinCore::createRecognitionSchedule([
    'name'                => 'ERP Implementation Contract #402',
    'type'                => RecognitionType::DEFERRED_REVENUE->value,
    'method'              => RecognitionMethod::MILESTONE->value,
    'deferred_account_id' => 14,
    'pnl_account_id'      => 20,
    'total_amount'        => 500000.00,
    'start_date'          => '2026-01-01',
    'end_date'            => '2026-06-30',
    'milestones'          => [
        ['name' => 'Discovery & Architecture', 'percentage' => 30, 'scheduled_date' => '2026-02-15'],
        ['name' => 'Core Build & UAT',         'percentage' => 40, 'scheduled_date' => '2026-04-30'],
        ['name' => 'Go-Live Signoff',          'percentage' => 30, 'scheduled_date' => '2026-06-30'],
    ],
]);

// When project manager signs off Milestone 1 in your ERP, recognize it immediately:
$milestoneLine = $projectSchedule->lines()->first();
FinCore::completeRecognitionMilestone(
    line: $milestoneLine,
    completionDate: '2026-02-20',
    autoPost: true,
    userId: auth()->id()
);
```

#### D. Processing Due Recognitions (Programmatic, Artisan CLI & Laravel Scheduler)
```php
// Programmatically post all due lines as of a specific date (idempotent via watermark tracking)
$result = FinCore::processDueRecognitions(asOfDate: '2026-03-31');

// Format of the returned array:
// [
//     'as_of_date'          => '2026-03-31',
//     'processed_count'     => 3,
//     'total_recognized'    => 30000.00,
//     'entries'             => [JournalEntry, ...],
//     'schedules_completed' => [1]
// ]
```

Run via Artisan CLI:
```bash
# Process all due recognition & amortization schedules as of today
php artisan fincore:process-recognition

# Process as of a specific month-end date or for a single schedule ID
php artisan fincore:process-recognition --date=2026-03-31
php artisan fincore:process-recognition --id=5 --date=2026-03-31
```

Schedule automatically in your Laravel ERP's `routes/console.php`:
```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('fincore:process-recognition')->dailyAt('00:10');
```

#### E. Prospective Contract Modification & Early Termination
```php
// 1. Mid-term contract upgrade / extension (preserves already-posted lines & watermark, recalculates future lines)
$updated = FinCore::modifyRecognitionSchedule($schedule, [
    'total_amount' => 180000.00,
    'end_date'     => '2027-03-31',
    'reason'       => 'Mid-term seat upgrade + 3 month extension',
]);

// 2. Early termination with pro-rata refund (cancels pending lines, Dr Deferred Revenue / Cr Bank)
$termination = FinCore::terminateRecognitionSchedule(
    schedule: $schedule,
    terminationDate: '2026-06-01',
    reason: 'Customer cancelled contract with pro-rata refund',
    accelerateRemaining: false,
    refundAccountId: $bankAccountId,
    userId: auth()->id()
);

// 3. Or early termination with accelerated recognition (non-refundable buyout -> posts remaining balance to P&L)
$accelerated = FinCore::terminateRecognitionSchedule(
    schedule: $schedule,
    terminationDate: '2026-06-01',
    reason: 'Non-refundable contract buyout',
    accelerateRemaining: true
);
```

#### F. Generating a Monthly Waterfall Forecast Report (ERP CFO Dashboard)
```php
$waterfall = FinCore::getRecognitionWaterfall(
    startDate: '2026-01-01',
    endDate: '2026-12-31',
    type: RecognitionType::DEFERRED_REVENUE->value, // Optional filter
    sbuCode: 'COLOMBO_SBU'                          // Optional SBU filter
);

// Format of the returned array:
// [
//     'start_date'      => '2026-01-01',
//     'end_date'        => '2026-12-31',
//     'total_posted'    => 30000.00,
//     'total_pending'   => 90000.00,
//     'total_scheduled' => 120000.00,
//     'months'          => [
//         '2026-01' => ['month' => '2026-01', 'posted' => 10000.00, 'pending' => 0.00, 'total' => 10000.00],
//         '2026-04' => ['month' => '2026-04', 'posted' => 0.00, 'pending' => 10000.00, 'total' => 10000.00],
//         ...
//     ]
// ]
```

#### G. Real-World ERP Controller Integration Example
```php
namespace App\Http\Controllers;

use App\Models\Subscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Nml\FinCore\Enums\RecognitionMethod;
use Nml\FinCore\Enums\RecognitionType;
use Nml\FinCore\Facades\FinCore;

class SubscriptionBillingController extends Controller
{
    public function activateAnnualPlan(Request $request, Subscription $subscription)
    {
        return DB::transaction(function () use ($subscription) {
            // 1. Record upfront cash receipt into Deferred Revenue (Liability)
            $receipt = FinCore::createJournalEntry([
                'date'             => $subscription->starts_at->toDateString(),
                'reference'        => "SUB-{$subscription->id}",
                'description'      => "Annual plan payment for {$subscription->customer->name}",
                'sbu_code'         => $subscription->branch_code,
                'journalable_type' => Subscription::class,
                'journalable_id'   => $subscription->id,
                'lines'            => [
                    ['account_id' => config('erp.accounts.bank'), 'type' => 'debit', 'amount' => $subscription->total_amount],
                    ['account_id' => config('erp.accounts.deferred_revenue'), 'type' => 'credit', 'amount' => $subscription->total_amount],
                ],
            ]);
            $receipt->post();

            // 2. Automatically generate the 12-month IFRS 15 recognition schedule
            $schedule = FinCore::createRecognitionSchedule([
                'name'                => "Subscription #{$subscription->id} - {$subscription->plan_name}",
                'type'                => RecognitionType::DEFERRED_REVENUE->value,
                'method'              => RecognitionMethod::DAILY_PRO_RATA->value,
                'deferred_account_id' => config('erp.accounts.deferred_revenue'),
                'pnl_account_id'      => config('erp.accounts.subscription_revenue'),
                'total_amount'        => $subscription->total_amount,
                'start_date'          => $subscription->starts_at->toDateString(),
                'end_date'            => $subscription->ends_at->toDateString(),
                'sbu_code'            => $subscription->branch_code,
                'sourceable_type'     => Subscription::class,
                'sourceable_id'       => $subscription->id,
            ]);

            return response()->json(['schedule_code' => $schedule->code, 'lines' => $schedule->lines->count()]);
        });
    }
}
```

---

### 18. Multi-Dimensional Cost Center & Profit Center Accounting

Tag individual journal entry lines with **Cost Centers**, **Profit Centers**, **Departments**, and **Projects** beyond branch-level SBU codes to get granular divisional profitability, project P&L, and Cost Center budget variance reports.

#### Configuration & Mandatory Segment Validation
Enable global classification-based validation in `config/accounting.php` (or enforce per-account rules via `$account->required_dimensions`):

```php
// config/accounting.php
'dimensions' => [
    'enforce_mandatory_segments'   => env('ACCOUNTING_ENFORCE_MANDATORY_SEGMENTS', true),
    'validate_registered_segments' => env('ACCOUNTING_VALIDATE_REGISTERED_SEGMENTS', true),
    'mandatory_by_account_type'    => [
        'expense' => ['cost_center', 'department'],
        'revenue' => ['profit_center'],
    ],
],
```

#### Registering Segments & Tagging Journal Entry Lines
```php
use Nml\FinCore\Facades\FinCore;

// 1. Register master segments
FinCore::createSegment(['dimension' => 'profit_center', 'code' => 'PC-SAAS', 'name' => 'SaaS Division']);
FinCore::createSegment(['dimension' => 'cost_center', 'code' => 'CC-ENG', 'name' => 'Engineering']);
FinCore::createSegment(['dimension' => 'department', 'code' => 'DEPT-TECH', 'name' => 'Technology']);
FinCore::createSegment(['dimension' => 'project', 'code' => 'PRJ-ALPHA', 'name' => 'Project Alpha']);

// 2. Post a multi-dimensional journal entry
$entry = FinCore::createJournalEntry([
    'date'        => '2026-05-15',
    'reference'   => 'BILL-201',
    'description' => 'Cloud infrastructure bill for Project Alpha',
    'lines'       => [
        [
            'account_id'         => 25, // Cloud Hosting Expense
            'type'               => 'debit',
            'amount'             => 80000.00,
            'cost_center_code'   => 'CC-ENG',
            'profit_center_code' => 'PC-SAAS',
            'department_code'    => 'DEPT-TECH',
            'project_code'       => 'PRJ-ALPHA',
        ],
        [
            'account_id' => 2, // Bank Account
            'type'       => 'credit',
            'amount'     => 80000.00,
        ],
    ],
]);
$entry->post(); // Automatically validates mandatory & registered segments
```

#### Segment-Level Income Statement (P&L) & Divisional Breakdown
```php
// 1. P&L filtered by Profit Center + Project
$projectPnl = FinCore::getSegmentIncomeStatement(
    startDate: '2026-05-01',
    endDate: '2026-05-31',
    segments: [
        'profit_center' => 'PC-SAAS',
        'project'       => 'PRJ-ALPHA',
    ]
);
// Returns: ['period' => ..., 'revenue' => ['accounts' => [...], 'total' => 300000.0], 'expenses' => [...], 'net_income' => 220000.0]

// 2. Compare all Profit Centers side-by-side in one call
$breakdown = FinCore::getSegmentBreakdownReport(
    dimension: 'profit_center',
    startDate: '2026-05-01',
    endDate: '2026-05-31'
);
// Returns: ['dimension' => 'profit_center', 'segments' => ['PC-SAAS' => [...], 'PC-RETAIL' => [...]], 'totals' => [...]]
```

#### Cost Center Budget vs. Actual Variance Reporting
```php
// Set monthly Cost Center budget
FinCore::setSegmentBudget(
    accountId: 25,
    dimension: 'cost_center',
    segmentCode: 'CC-ENG',
    year: 2026,
    month: 6,
    amount: 100000.00
);

// Generate Cost Center variance report for June 2026
$variance = FinCore::getCostCenterVarianceReport(
    year: 2026,
    month: 6,
    segmentCode: 'CC-ENG',      // Optional: null returns all cost centers
    dimension: 'cost_center'
);
// Each row contains: segment_code, account_code, account_name, budget_amount, actual_amount, variance, variance_percentage, status ('Favorable'|'Unfavorable')
```

---

### 19. Intercompany Transactions & Multi-Entity Consolidation Engine

Manage multi-company corporate groups with automated reciprocal Due To / Due From postings, currency translation harmonization, and automatic elimination of intercompany revenues, expenses, payables, and receivables.

```php
use Nml\FinCore\Facades\FinCore;

// 1. Register legal entities in your corporate group
FinCore::createLegalEntity(['code' => 'HQ_LK', 'name' => 'NML Holdings (LK)', 'functional_currency' => 'LKR', 'sbu_code' => 'HQ_LK']);
FinCore::createLegalEntity(['code' => 'SUB_US', 'name' => 'NML Americas (US)', 'functional_currency' => 'USD', 'sbu_code' => 'SUB_US']);

// 2. Post reciprocal intercompany management fee (auto-posts Dr Due From / Cr IC Revenue in HQ, Dr IC Expense / Cr Due To in SUB)
$ic = FinCore::recordIntercompanyTransaction([
    'date'                      => '2026-04-20',
    'source_entity'             => 'HQ_LK',
    'target_entity'             => 'SUB_US',
    'transaction_type'          => 'revenue_expense',
    'amount'                    => 100000.00,
    'due_from_account_id'       => $dueFromAccountId,
    'due_to_account_id'         => $dueToAccountId,
    'source_counter_account_id' => $icRevenueAccountId,
    'target_counter_account_id' => $icExpenseAccountId,
    'description'               => 'Monthly group management fee',
]);

// 3. Consolidated Income Statement & Balance Sheet with currency harmonization + automatic eliminations
$consolidatedPnl = FinCore::getConsolidatedIncomeStatement(
    entityCodes: ['HQ_LK', 'SUB_US'],
    startDate: '2026-04-01',
    endDate: '2026-04-30',
    reportingCurrency: 'LKR',
    exchangeRates: ['USD' => 300.0],
    eliminateIntercompany: true
);

$consolidatedBs = FinCore::getConsolidatedBalanceSheet(
    entityCodes: ['HQ_LK', 'SUB_US'],
    asOfDate: '2026-04-30',
    reportingCurrency: 'LKR',
    exchangeRates: ['USD' => 300.0],
    eliminateIntercompany: true
);
// Returns: ['reporting_currency', 'entities', 'gross_totals', 'eliminations', 'consolidated' => ['assets', 'liabilities', 'equity', 'is_balanced']]
```

---

### 20. Comprehensive Tax Engine (Compound Taxes, WHT, Reverse Charge & Exemptions)

Handle multi-tier compound taxes (e.g., SSCL + VAT tax-on-tax), Withholding Tax (WHT) deduction at source with automatic certificates, Reverse Charge VAT/GST for imported services, partner exemption certificates, and Tax Audit Summaries.

```php
use Nml\FinCore\Facades\FinCore;

// 1. Multi-tier compound tax calculation (automatically checks partner exemption certificates)
$calc = FinCore::calculateCompoundTaxes(
    baseAmount: 100000.00,
    taxIds: [$ssclTaxId, $compoundVatTaxId],
    partnerableType: 'App\Models\Customer',
    partnerableId: 77,
    asOfDate: '2026-06-15'
);
// Returns: ['base_amount', 'total_tax', 'grand_total', 'is_exempt', 'lines' => [...]]

// 2. Vendor payment with Withholding Tax (WHT) deducted at source + certificate generation
$whtPayment = FinCore::postVendorPaymentWithWht([
    'date'               => '2026-05-15',
    'reference'          => 'PAY-V-101',
    'wht_tax_id'         => $whtTaxId,
    'gross_amount'       => 200000.00,
    'payable_account_id' => $apAccountId,
    'bank_account_id'    => $bankAccountId,
    'partnerable_type'   => 'App\Models\Vendor',
    'partnerable_id'     => 19,
]);
// Returns: ['journal_entry', 'certificate' (WithholdingTaxCertificate), 'wht_amount', 'net_paid']

// 3. Reverse Charge VAT/GST posting + Tax Audit Summary Report
FinCore::postReverseChargeEntry([
    'date'               => '2026-05-20',
    'tax_id'             => $reverseChargeTaxId,
    'amount'             => 100000.00,
    'expense_account_id' => $cloudExpenseAccountId,
    'payable_account_id' => $apAccountId,
]);

$taxAudit = FinCore::getTaxAuditSummary('2026-05-01', '2026-05-31');
// Returns: ['output_vat_total', 'input_vat_total', 'net_vat_payable', 'wht_total_deducted', 'wht_certificates_count', 'taxes' => [...]]
```

---

### 21. Automated Bank Statement Import & Parser (OFX, QIF, MT940, CAMT.053)

Ingest electronic bank statements directly from uploaded files in your ERP, automatically deduplicate transactions via SHA-256 hashes, and stage unmatched `BankStatementLine` rows for reconciliation:

```php
use Nml\FinCore\Facades\FinCore;

// Supported formats: 'ofx', 'qif', 'mt940', 'camt053'
$content = file_get_contents($request->file('statement')->getRealPath());

$result = FinCore::importBankStatement(
    accountId: $bankAccountId,
    content: $content,
    format: 'camt053',
    reconciliationId: $reconciliation->id // Optional
);

// Returns:
// [
//     'imported_count'  => 42,
//     'duplicate_count' => 3,
//     'lines'           => [BankStatementLine, ...],
//     'duplicates'      => [...]
// ]
```

---

### 22. Customer Credit Notes & Vendor Debit Notes (Line-Level Matching)

```php
use Nml\FinCore\Facades\FinCore;

// Issue Customer Credit Note (Dr Sales Returns, Cr AR)
$cn = FinCore::issueCreditNote([
    'date'               => '2026-06-05',
    'partnerable_type'   => 'App\Models\Customer',
    'partnerable_id'     => 10,
    'control_account_id' => $arAccountId,
    'counter_account_id' => $salesReturnsAccountId,
    'amount'             => 15000.00,
    'reason'             => 'Damaged items returned',
]);

// Allocate against a specific posted invoice AR line
FinCore::allocateCreditDebitNote($cn->id, $invoiceArLineId, 15000.00, 'Matched against INV-2026-01');

// Issue Vendor Debit Note (Dr AP, Cr Purchase Returns) with inline allocation
$dn = FinCore::issueDebitNote([
    'date'               => '2026-06-06',
    'partnerable_type'   => 'App\Models\Vendor',
    'partnerable_id'     => 22,
    'control_account_id' => $apAccountId,
    'counter_account_id' => $purchaseReturnsAccountId,
    'amount'             => 20000.00,
    'allocations'        => [['target_journal_entry_line_id' => $billApLineId, 'amount' => 20000.00]],
]);
```

---

### 23. Granular Sub-Ledger Soft Close & Hard Close Controls

Independently soft-close or hard-close sub-ledgers (`ar`, `ap`, `inventory`, `gl`) per fiscal period with full audit logging of locks, overrides, and re-open events:

```php
use Nml\FinCore\Facades\FinCore;

// Soft-close AP while keeping AR and GL open
FinCore::softCloseSubLedger($fiscalPeriodId, 'ap', userId: auth()->id(), notes: 'AP cutoff');

// Elevated admin override for a soft-closed entry (automatically recorded in audit log)
$entry->post(bypassPeriodLock: true, userId: auth()->id());

// Hard-close AP (blocks all postings) and reopen with mandatory audit reason
FinCore::hardCloseSubLedger($fiscalPeriodId, 'ap', userId: auth()->id());
FinCore::reopenSubLedger($fiscalPeriodId, 'ap', reason: 'External audit adjustment', userId: auth()->id(), forceHardCloseReopen: true);
```

---

### 24. Payment Run & Batch Disbursement Files (SEPA ISO 20022 / NACHA / CSV)

```php
use Nml\FinCore\Facades\FinCore;

$run = FinCore::createPaymentRun([
    'payment_date'    => '2026-06-25',
    'bank_account_id' => $bankAccountId,
    'ap_account_id'   => $apAccountId,
    'format'          => 'sepa_xml', // 'sepa_xml', 'nacha_ach', or 'csv'
    'currency'        => 'EUR',
    'items'           => [
        ['vendor_name' => 'Alpha Supplies', 'vendor_account' => 'DE89370400440532013001', 'amount' => 35000.00, 'reference' => 'BILL-01'],
        ['vendor_name' => 'Beta Logistics', 'vendor_account' => 'DE89370400440532013002', 'amount' => 15000.00, 'reference' => 'BILL-02'],
    ],
]);

// Download $run->file_content and dispatch to post the bulk AP settlement entry:
$dispatched = FinCore::dispatchPaymentRun($run->id, userId: auth()->id());
```

---

### 25. Early Payment Cash Discounts & Late Payment Interest

```php
use Nml\FinCore\Facades\FinCore;

// 2/10 Net 30 Early Settlement
$settlement = FinCore::settleWithEarlyDiscount([
    'settlement_type'     => 'receivable',
    'gross_amount'        => 100000.00,
    'invoice_date'        => '2026-06-01',
    'settlement_date'     => '2026-06-08',
    'discount_days'       => 10,
    'discount_rate'       => 2.0,
    'control_account_id'  => $arAccountId,
    'bank_account_id'     => $bankAccountId,
    'discount_account_id' => $cashDiscountAllowedAccountId,
]);

// Late Payment Interest Accrual on Overdue Balance
$interest = FinCore::accrueLatePaymentInterest([
    'overdue_amount'             => 100000.00,
    'annual_interest_rate'       => 12.0,
    'due_date'                   => '2026-05-01',
    'as_of_date'                 => '2026-05-31',
    'receivable_account_id'      => $arAccountId,
    'interest_income_account_id' => $interestIncomeAccountId,
]);
```

---

### 26. Flexible Ledger Transaction Tagging & Custom Analytical Attributes

```php
use Nml\FinCore\Facades\FinCore;

// Tag journal lines inline during creation
FinCore::createJournalEntry([
    'date'  => '2026-06-12',
    'lines' => [
        ['account_id' => $adExpenseId, 'type' => 'debit', 'amount' => 50000.00, 'tags' => ['campaign' => 'summer_sale', 'channel' => 'fb']],
        ['account_id' => $bankId, 'type' => 'credit', 'amount' => 50000.00],
    ],
])->post();

// Run tag-filtered Trial Balance & Campaign Profitability Summary
$tagTb = FinCore::getTagTrialBalance(['campaign' => 'summer_sale', 'channel' => 'fb'], '2026-06-01', '2026-06-30');
$campaignReport = FinCore::getTagSummaryReport('campaign', '2026-06-01', '2026-06-30');
```

---

### 27. Built-in Financial Ratios & Performance KPI Analytics

```php
use Nml\FinCore\Facades\FinCore;

$ratios = FinCore::getFinancialRatios('2026-01-01', '2026-06-30', sbuCode: 'COLOMBO_SBU');
// Returns:
// 'liquidity'     => ['current_ratio', 'quick_ratio', 'cash_ratio']
// 'solvency'      => ['debt_to_equity', 'debt_ratio', 'interest_coverage']
// 'profitability' => ['gross_profit_margin_pct', 'net_profit_margin_pct', 'roa_pct', 'roe_pct']
// 'efficiency'    => ['asset_turnover', 'dso_days', 'dpo_days']

$trends = FinCore::getFinancialRatioTrends([
    ['label' => 'Q1 2026', 'start_date' => '2026-01-01', 'end_date' => '2026-03-31'],
    ['label' => 'Q2 2026', 'start_date' => '2026-04-01', 'end_date' => '2026-06-30'],
]);
```

---

### 28. Comparative Financial Statements & Trend Variance (YoY / QoQ)

```php
use Nml\FinCore\Facades\FinCore;

$compPnl = FinCore::getComparativeIncomeStatement([
    ['label' => 'Q1 2026', 'start_date' => '2026-01-01', 'end_date' => '2026-03-31'],
    ['label' => 'Q2 2026', 'start_date' => '2026-04-01', 'end_date' => '2026-06-30'],
]);

$compBs = FinCore::getComparativeBalanceSheet([
    ['label' => 'FY 2025', 'date' => '2025-12-31'],
    ['label' => 'FY 2026', 'date' => '2026-12-31'],
]);
// Each subsequent period includes `variance` with `_diff` and `_pct` metrics
```

---

### 29. Parameterized Journal Entry Templates & Memorized Transactions

```php
use Nml\FinCore\Facades\FinCore;

FinCore::createJournalTemplate([
    'code'         => 'TPL-PAYROLL',
    'name'         => 'Monthly Payroll Disbursement',
    'lines_schema' => [
        ['account_id' => $salaryExpId, 'type' => 'debit', 'formula' => 'base_salary'],
        ['account_id' => $epfPayableId, 'type' => 'credit', 'formula' => 'base_salary * 8%'],
        ['account_id' => $bankId, 'type' => 'credit', 'formula' => 'base_salary * 92%'],
    ],
]);

// Instantiate via API or Artisan CLI:
$entry = FinCore::instantiateJournalTemplate('TPL-PAYROLL', ['base_salary' => 100000], '2026-06-30', autoPost: true);
// CLI: php artisan fincore:instantiate-template TPL-PAYROLL --param=base_salary=100000 --date=2026-06-30 --post
```

---

### 30. OECD SAF-T, XBRL & Multi-Tab Excel Compliance Exports

```php
use Nml\FinCore\Facades\FinCore;

$saftXml  = FinCore::exportSaftXml('2026-01-01', '2026-12-31', ['name' => 'Acme Holdings', 'tax_registration' => 'VAT-12345']);
$xbrlXml  = FinCore::exportXbrl('2026-01-01', '2026-12-31', entityIdentifier: 'ACME-LK');
$excelXml = FinCore::exportExcelWorkbook('2026-01-01', '2026-12-31'); // Multi-tab Trial Balance, P&L, Balance Sheet with =SUM() formulas
```

---

### 31. Sub-Ledger to General Ledger Automated Reconciliation Audit

```php
use Nml\FinCore\Facades\FinCore;

$audit = FinCore::runSubLedgerReconciliationAudit(asOfDate: '2026-06-30');
// Returns: ['is_healthy', 'accounts_receivable' => ['gl_control_balance', 'sub_ledger_balance', 'discrepancy', 'outliers'], 'accounts_payable' => [...], 'fixed_assets' => [...]]
```

---

### 32. Vendor 1099 & Tax Form Reporting Engine

```php
use Nml\FinCore\Facades\FinCore;

FinCore::registerVendorTaxProfile([
    'partnerable_type'    => 'App\Models\Vendor',
    'partnerable_id'      => 1,
    'vendor_name'         => 'Jane Consultant LLC',
    'tin'                 => '12-3456789',
    'classification'      => '1099-NEC',
    'w9_status'           => 'verified',
    'statutory_threshold' => 600.00,
]);

$summary1099 = FinCore::generate1099Report(taxYear: 2026, classification: '1099-NEC');
$csvExport   = FinCore::export1099ElectronicFile(taxYear: 2026, classification: '1099-NEC');
```

---

### 33. Cryptographic Hash Chaining & Ledger Integrity Verification

Every posted journal entry is automatically sealed with a sequential `chain_sequence`, `previous_hash`, and SHA-256 `entry_hash` covering its metadata and lines:

```php
use Nml\FinCore\Facades\FinCore;

$integrity = FinCore::verifyLedgerIntegrity();
// Returns: ['is_valid' => true, 'checked_count' => 150, 'violations' => []]
```

Run via Artisan CLI (e.g., nightly cron audit):
```bash
php artisan fincore:verify-ledger-integrity
```

---

### 34. Petty Cash Imprest Fund Management

```php
use Nml\FinCore\Facades\FinCore;

$fund = FinCore::createPettyCashFund([
    'code'                    => 'PCF-CMB',
    'name'                    => 'Colombo Office Imprest',
    'petty_cash_account_id'   => $pettyCashAccountId,
    'funding_bank_account_id' => $bankAccountId,
    'custodian_name'          => 'Nimal Perera',
    'float_limit'             => 25000.00,
    'replenishment_threshold' => 5000.00,
]);

// Disburse with receipt reference; auto-replenishes from bank when balance dips below threshold
$result = FinCore::recordPettyCashVoucher($fund->id, [
    'date'               => '2026-06-10',
    'expense_account_id' => $officeSuppliesAccountId,
    'amount'             => 6000.00,
    'payee'              => 'Courier Express',
    'receipt_reference'  => 'RCPT-902',
], autoReplenish: true);
```

---

### 35. Real-Time Accounting Webhooks & Domain Events

Subscribe to native Laravel domain events (`JournalEntryPosted`, `FiscalPeriodClosed`, `BankReconciled`, `BudgetExceeded`, `ForexRevalued`) or push HMAC-SHA256 signed webhooks (`X-FinCore-Signature`) to external ERP microservices:

```php
use Nml\FinCore\Facades\FinCore;

// Register a webhook endpoint
FinCore::registerWebhook([
    'name'        => 'ERP Billing Sync',
    'url'         => 'https://erp.example.com/webhooks/accounting',
    'secret'      => env('FINCORE_WEBHOOK_SECRET'),
    'events'      => ['JournalEntryPosted', 'FiscalPeriodClosed', 'BudgetExceeded'],
    'max_retries' => 3,
]);

// Retry failed webhook deliveries (e.g. via scheduled job) & monitor delivery health
$retry = FinCore::retryFailedWebhooks();
$stats = FinCore::getWebhookDeliveryStats(); // ['total', 'delivered', 'failed', 'pending']
```

---

### 36. Running Tests

Run the package test suite using PHPUnit:

```bash
./vendor/bin/phpunit
```
```
