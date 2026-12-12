<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Tests\TestCase;

class CreditDebitNoteTest extends TestCase
{
    protected Account $arAccount;
    protected Account $apAccount;
    protected Account $salesReturnsAccount;
    protected Account $purchaseReturnsAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->arAccount = Account::create(['code' => '1200', 'name' => 'Accounts Receivable', 'type' => AccountType::ASSET->value, 'subtype' => 'receivable']);
        $this->apAccount = Account::create(['code' => '2000', 'name' => 'Accounts Payable', 'type' => AccountType::LIABILITY->value, 'subtype' => 'payable']);
        $this->salesReturnsAccount = Account::create(['code' => '4100', 'name' => 'Sales Returns & Allowances', 'type' => AccountType::REVENUE->value, 'subtype' => 'operating_revenue']);
        $this->purchaseReturnsAccount = Account::create(['code' => '5100', 'name' => 'Purchase Returns', 'type' => AccountType::EXPENSE->value, 'subtype' => 'operating_expense']);
    }

    public function test_customer_credit_note_and_line_level_allocation(): void
    {
        $invoice = FinCore::createJournalEntry([
            'date'  => '2026-06-01',
            'lines' => [
                ['account_id' => $this->arAccount->id, 'type' => 'debit', 'amount' => 50000.00, 'partnerable_type' => 'App\\Models\\Customer', 'partnerable_id' => 10],
                ['account_id' => $this->salesReturnsAccount->id, 'type' => 'credit', 'amount' => 50000.00],
            ],
        ]);
        $invoice->post();
        $arLine = $invoice->lines()->where('account_id', $this->arAccount->id)->first();

        $cn = FinCore::issueCreditNote([
            'date'               => '2026-06-05',
            'partnerable_type'   => 'App\\Models\\Customer',
            'partnerable_id'     => 10,
            'control_account_id' => $this->arAccount->id,
            'counter_account_id' => $this->salesReturnsAccount->id,
            'amount'             => 15000.00,
            'reason'             => 'Damaged items returned',
        ]);

        $this->assertEquals('issued', $cn->status);
        $this->assertEquals(15000.00, $cn->remaining_amount);

        // Partial allocation 10,000 -> partially_allocated
        FinCore::allocateCreditDebitNote($cn->id, $arLine->id, 10000.00, 'Matched against INV-1');
        $cn->refresh();
        $this->assertEquals('partially_allocated', $cn->status);
        $this->assertEquals(5000.00, $cn->remaining_amount);

        // Final allocation 5,000 -> fully_allocated
        FinCore::allocateCreditDebitNote($cn->id, $arLine->id, 5000.00);
        $cn->refresh();
        $this->assertEquals('fully_allocated', $cn->status);
        $this->assertEquals(0.00, $cn->remaining_amount);

        // Over-allocation must throw AccountingException
        $this->expectException(AccountingException::class);
        FinCore::allocateCreditDebitNote($cn->id, $arLine->id, 100.00);
    }

    public function test_vendor_debit_note_with_inline_allocation(): void
    {
        $bill = FinCore::createJournalEntry([
            'date'  => '2026-06-02',
            'lines' => [
                ['account_id' => $this->purchaseReturnsAccount->id, 'type' => 'debit', 'amount' => 80000.00],
                ['account_id' => $this->apAccount->id, 'type' => 'credit', 'amount' => 80000.00, 'partnerable_type' => 'App\\Models\\Vendor', 'partnerable_id' => 22],
            ],
        ]);
        $bill->post();
        $apLine = $bill->lines()->where('account_id', $this->apAccount->id)->first();

        $dn = FinCore::issueDebitNote([
            'date'               => '2026-06-06',
            'partnerable_type'   => 'App\\Models\\Vendor',
            'partnerable_id'     => 22,
            'control_account_id' => $this->apAccount->id,
            'counter_account_id' => $this->purchaseReturnsAccount->id,
            'amount'             => 20000.00,
            'reason'             => 'Defective raw materials returned',
            'allocations'        => [
                ['target_journal_entry_line_id' => $apLine->id, 'amount' => 20000.00],
            ],
        ]);

        $this->assertEquals('fully_allocated', $dn->status);
        $this->assertEquals(20000.00, $dn->allocated_amount);
        $this->assertEquals(60000.00, $this->apAccount->getCurrentBalance());
    }
}
