<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Tests\TestCase;

class BankStatementImportTest extends TestCase
{
    protected Account $bankAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bankAccount = Account::create([
            'code'    => '1100',
            'name'    => 'Seylan Bank A/C',
            'type'    => AccountType::ASSET->value,
            'subtype' => 'bank',
        ]);
    }

    public function test_ofx_import_and_duplicate_detection(): void
    {
        $ofx = <<<OFX
<OFX>
  <BANKMSGSRSV1>
    <STMTTRNRS>
      <STMTRS>
        <BANKTRANLIST>
          <STMTTRN>
            <TRNTYPE>CREDIT
            <DTPOSTED>20260610120000
            <TRNAMT>50000.00
            <FITID>OFX-1001
            <NAME>Acme Corp Payment
            <MEMO>INV-2026-01
          </STMTTRN>
          <STMTTRN>
            <TRNTYPE>DEBIT
            <DTPOSTED>20260612120000
            <TRNAMT>-12500.50
            <FITID>OFX-1002
            <NAME>AWS Cloud
          </STMTTRN>
        </BANKTRANLIST>
      </STMTRS>
    </STMTTRNRS>
  </BANKMSGSRSV1>
</OFX>
OFX;

        $first = FinCore::importBankStatement($this->bankAccount->id, $ofx, 'ofx');
        $this->assertEquals(2, $first['imported_count']);
        $this->assertEquals(0, $first['duplicate_count']);
        $this->assertEquals('debit', $first['lines'][0]->type);
        $this->assertEquals(50000.00, $first['lines'][0]->amount);
        $this->assertEquals('credit', $first['lines'][1]->type);
        $this->assertEquals(12500.50, $first['lines'][1]->amount);

        // Re-importing same statement must detect 100% duplicates
        $second = FinCore::importBankStatement($this->bankAccount->id, $ofx, 'ofx');
        $this->assertEquals(0, $second['imported_count']);
        $this->assertEquals(2, $second['duplicate_count']);
    }

    public function test_qif_mt940_and_camt053_parsers(): void
    {
        // QIF
        $qif = "!Type:Bank\nD06/15/2026\nT25000.00\nPAcme Deposit\nNREF-QIF-1\n^\nD06/16/2026\nT-4000.00\nPTelecom Bill\n^\n";
        $qifRes = FinCore::importBankStatement($this->bankAccount->id, $qif, 'qif');
        $this->assertEquals(2, $qifRes['imported_count']);
        $this->assertEquals('2026-06-15', $qifRes['lines'][0]->transaction_date->toDateString());
        $this->assertEquals(25000.00, $qifRes['lines'][0]->amount);

        // SWIFT MT940
        $mt940 = ":20:STMT2026\n:61:2606180618C15000,75NTRFINV99//BANKREF1\n:86:Customer Wire Transfer\n:61:2606190619D3200,00NTRFBILL12//BANKREF2\n:86:Supplier Payment\n";
        $mtRes = FinCore::importBankStatement($this->bankAccount->id, $mt940, 'mt940');
        $this->assertEquals(2, $mtRes['imported_count']);
        $this->assertEquals('debit', $mtRes['lines'][0]->type);
        $this->assertEquals(15000.75, $mtRes['lines'][0]->amount);
        $this->assertEquals('credit', $mtRes['lines'][1]->type);
        $this->assertEquals(3200.00, $mtRes['lines'][1]->amount);

        // ISO 20022 CAMT.053
        $camt = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.053.001.02">
  <BkToCstmrStmt>
    <Stmt>
      <Ntry>
        <Amt Ccy="LKR">80000.00</Amt>
        <CdtDbtInd>CRDT</CdtDbtInd>
        <BookgDt><Dt>2026-06-20</Dt></BookgDt>
        <AcctSvcrRef>CAMT-REF-01</AcctSvcrRef>
        <AddtlNtryInf>Export Settlement</AddtlNtryInf>
      </Ntry>
    </Stmt>
  </BkToCstmrStmt>
</Document>
XML;
        $camtRes = FinCore::importBankStatement($this->bankAccount->id, $camt, 'camt053');
        $this->assertEquals(1, $camtRes['imported_count']);
        $this->assertEquals('debit', $camtRes['lines'][0]->type);
        $this->assertEquals(80000.00, $camtRes['lines'][0]->amount);
        $this->assertEquals('CAMT-REF-01', $camtRes['lines'][0]->reference);
    }

    public function test_unsupported_format_throws_exception(): void
    {
        $this->expectException(AccountingException::class);
        FinCore::parseBankStatement('raw', 'pdf');
    }
}
