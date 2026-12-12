<?php

namespace Nml\FinCore\Services;

use Carbon\Carbon;
use Nml\FinCore\Enums\JvStatus;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Models\JournalEntry;

class ComplianceExportEngine
{
    /**
     * Export OECD Standard Audit File for Tax (SAF-T) XML containing MasterFiles & GeneralLedgerEntries.
     */
    public function exportSaftXml(
        string $startDate,
        string $endDate,
        array $companyInfo = [],
        ?string $sbuCode = null
    ): string {
        $start = Carbon::parse($startDate)->toDateString();
        $end = Carbon::parse($endDate)->toDateString();
        $currency = strtoupper((string) ($companyInfo['currency'] ?? config('accounting.currency', 'LKR')));
        $companyName = htmlspecialchars((string) ($companyInfo['name'] ?? 'NML FinCore Entity'), ENT_XML1);
        $taxReg = htmlspecialchars((string) ($companyInfo['tax_registration'] ?? 'TAX-000000'), ENT_XML1);
        $country = htmlspecialchars((string) ($companyInfo['country'] ?? 'LK'), ENT_XML1);

        $accounts = Account::where('is_active', true)->orderBy('code')->get();
        $entriesQuery = JournalEntry::with('lines.account')
            ->where('status', JvStatus::POSTED->value)
            ->whereDate('date', '>=', $start)
            ->whereDate('date', '<=', $end)
            ->orderBy('date')
            ->orderBy('id');

        if ($sbuCode) {
            $entriesQuery->where('sbu_code', $sbuCode);
        }

        $entries = $entriesQuery->get();
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        $accountsXml = '';
        foreach ($accounts as $acc) {
            $code = htmlspecialchars($acc->code, ENT_XML1);
            $name = htmlspecialchars($acc->name, ENT_XML1);
            $type = htmlspecialchars($acc->type->value, ENT_XML1);
            $accountsXml .= "      <Account><AccountID>{$code}</AccountID><AccountDescription>{$name}</AccountDescription><AccountType>{$type}</AccountType></Account>\n";
        }

        $txXml = '';
        foreach ($entries as $entry) {
            $txId = htmlspecialchars($entry->entry_number, ENT_XML1);
            $txDate = $entry->date->toDateString();
            $desc = htmlspecialchars((string) ($entry->description ?? ''), ENT_XML1);
            $linesXml = '';

            foreach ($entry->lines as $idx => $line) {
                $accCode = htmlspecialchars((string) ($line->account->code ?? $line->account_id), ENT_XML1);
                $amt = number_format((float) $line->amount, 2, '.', '');
                if ($line->type === 'debit') {
                    $totalDebit += (float) $line->amount;
                    $amtTag = "<DebitAmount><Amount>{$amt}</Amount></DebitAmount>";
                } else {
                    $totalCredit += (float) $line->amount;
                    $amtTag = "<CreditAmount><Amount>{$amt}</Amount></CreditAmount>";
                }
                $lineDesc = htmlspecialchars((string) ($line->description ?? ''), ENT_XML1);
                $linesXml .= "          <Line><RecordID>" . ($idx + 1) . "</RecordID><AccountID>{$accCode}</AccountID><Description>{$lineDesc}</Description>{$amtTag}</Line>\n";
            }

            $txXml .= "        <Transaction><TransactionID>{$txId}</TransactionID><TransactionDate>{$txDate}</TransactionDate><Description>{$desc}</Description>\n{$linesXml}        </Transaction>\n";
        }

        $td = number_format($totalDebit, 2, '.', '');
        $tc = number_format($totalCredit, 2, '.', '');
        $created = now()->toDateString();

        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
            . "<AuditFile xmlns=\"urn:OECD:StandardAuditFile-Tax:2.00\">\n"
            . "  <Header>\n"
            . "    <AuditFileVersion>2.00</AuditFileVersion>\n"
            . "    <AuditFileCountry>{$country}</AuditFileCountry>\n"
            . "    <AuditFileDateCreated>{$created}</AuditFileDateCreated>\n"
            . "    <SoftwareCompanyName>NML FinCore</SoftwareCompanyName>\n"
            . "    <Company><RegistrationNumber>{$taxReg}</RegistrationNumber><Name>{$companyName}</Name></Company>\n"
            . "    <DefaultCurrencyCode>{$currency}</DefaultCurrencyCode>\n"
            . "    <SelectionCriteria><SelectionStartDate>{$start}</SelectionStartDate><SelectionEndDate>{$end}</SelectionEndDate></SelectionCriteria>\n"
            . "  </Header>\n"
            . "  <MasterFiles>\n"
            . "    <GeneralLedgerAccounts>\n{$accountsXml}    </GeneralLedgerAccounts>\n"
            . "  </MasterFiles>\n"
            . "  <GeneralLedgerEntries>\n"
            . "    <NumberOfEntries>{$entries->count()}</NumberOfEntries>\n"
            . "    <TotalDebit>{$td}</TotalDebit>\n"
            . "    <TotalCredit>{$tc}</TotalCredit>\n"
            . "    <Journal>\n"
            . "      <JournalID>GL</JournalID>\n"
            . "      <Description>General Ledger</Description>\n"
            . $txXml
            . "    </Journal>\n"
            . "  </GeneralLedgerEntries>\n"
            . "</AuditFile>";
    }

    /**
     * Export XBRL-tagged IFRS financial statements (Balance Sheet & Income Statement).
     */
    public function exportXbrl(
        string $startDate,
        string $endDate,
        string $entityIdentifier = 'NML-FINCORE',
        ?string $sbuCode = null
    ): string {
        $ledger = app(LedgerEngine::class);
        $pnl = $ledger->getIncomeStatement($startDate, $endDate, $sbuCode);
        $bs = $ledger->getBalanceSheet($endDate, $sbuCode);

        $currency = strtoupper((string) config('accounting.currency', 'LKR'));
        $entity = htmlspecialchars($entityIdentifier, ENT_XML1);
        $start = Carbon::parse($startDate)->toDateString();
        $end = Carbon::parse($endDate)->toDateString();

        $fmt = static fn (float $v): string => number_format($v, 2, '.', '');

        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
            . "<xbrli:xbrl xmlns:xbrli=\"http://www.xbrl.org/2003/instance\" xmlns:iso4217=\"http://www.xbrl.org/2003/iso4217\" xmlns:ifrs-full=\"http://xbrl.ifrs.org/taxonomy/2024-03-27/ifrs-full\">\n"
            . "  <xbrli:context id=\"CurrentDuration\"><xbrli:entity><xbrli:identifier scheme=\"http://fincore.nml/entity\">{$entity}</xbrli:identifier></xbrli:entity><xbrli:period><xbrli:startDate>{$start}</xbrli:startDate><xbrli:endDate>{$end}</xbrli:endDate></xbrli:period></xbrli:context>\n"
            . "  <xbrli:context id=\"CurrentInstant\"><xbrli:entity><xbrli:identifier scheme=\"http://fincore.nml/entity\">{$entity}</xbrli:identifier></xbrli:entity><xbrli:period><xbrli:instant>{$end}</xbrli:instant></xbrli:period></xbrli:context>\n"
            . "  <xbrli:unit id=\"U_{$currency}\"><xbrli:measure>iso4217:{$currency}</xbrli:measure></xbrli:unit>\n"
            . "  <ifrs-full:Revenue contextRef=\"CurrentDuration\" unitRef=\"U_{$currency}\" decimals=\"2\">" . $fmt((float) $pnl['revenue']['total']) . "</ifrs-full:Revenue>\n"
            . "  <ifrs-full:Expense contextRef=\"CurrentDuration\" unitRef=\"U_{$currency}\" decimals=\"2\">" . $fmt((float) $pnl['expenses']['total']) . "</ifrs-full:Expense>\n"
            . "  <ifrs-full:ProfitLoss contextRef=\"CurrentDuration\" unitRef=\"U_{$currency}\" decimals=\"2\">" . $fmt((float) $pnl['net_income']) . "</ifrs-full:ProfitLoss>\n"
            . "  <ifrs-full:Assets contextRef=\"CurrentInstant\" unitRef=\"U_{$currency}\" decimals=\"2\">" . $fmt((float) $bs['assets']['total']) . "</ifrs-full:Assets>\n"
            . "  <ifrs-full:Liabilities contextRef=\"CurrentInstant\" unitRef=\"U_{$currency}\" decimals=\"2\">" . $fmt((float) $bs['liabilities']['total']) . "</ifrs-full:Liabilities>\n"
            . "  <ifrs-full:Equity contextRef=\"CurrentInstant\" unitRef=\"U_{$currency}\" decimals=\"2\">" . $fmt((float) $bs['equity']['total']) . "</ifrs-full:Equity>\n"
            . "</xbrli:xbrl>";
    }

    /**
     * Export a formatted multi-tab Excel SpreadsheetML (.xml/.xls) workbook with live Excel =SUM() formulas
     * containing Trial Balance, Income Statement, and Balance Sheet worksheets.
     */
    public function exportExcelWorkbook(string $startDate, string $endDate, ?string $sbuCode = null): string
    {
        $ledger = app(LedgerEngine::class);
        $tb = $ledger->getTrialBalance($startDate, $endDate, $sbuCode);
        $pnl = $ledger->getIncomeStatement($startDate, $endDate, $sbuCode);
        $bs = $ledger->getBalanceSheet($endDate, $sbuCode);

        $tbRows = "<Row><Cell><Data ss:Type=\"String\">Code</Data></Cell><Cell><Data ss:Type=\"String\">Account</Data></Cell><Cell><Data ss:Type=\"String\">Debit</Data></Cell><Cell><Data ss:Type=\"String\">Credit</Data></Cell></Row>\n";
        $tbCount = count($tb['accounts']);
        foreach ($tb['accounts'] as $row) {
            $code = htmlspecialchars($row['account']->code, ENT_XML1);
            $name = htmlspecialchars($row['account']->name, ENT_XML1);
            $tbRows .= "<Row><Cell><Data ss:Type=\"String\">{$code}</Data></Cell><Cell><Data ss:Type=\"String\">{$name}</Data></Cell><Cell><Data ss:Type=\"Number\">{$row['debit']}</Data></Cell><Cell><Data ss:Type=\"Number\">{$row['credit']}</Data></Cell></Row>\n";
        }
        $sumRange = $tbCount > 0 ? "R[-{$tbCount}]C:R[-1]C" : "R[-1]C:R[-1]C";
        $tbRows .= "<Row><Cell><Data ss:Type=\"String\">TOTAL</Data></Cell><Cell><Data ss:Type=\"String\"></Data></Cell><Cell ss:Formula=\"=SUM({$sumRange})\"><Data ss:Type=\"Number\">{$tb['total_debits']}</Data></Cell><Cell ss:Formula=\"=SUM({$sumRange})\"><Data ss:Type=\"Number\">{$tb['total_credits']}</Data></Cell></Row>\n";

        $pnlRows = "<Row><Cell><Data ss:Type=\"String\">Metric</Data></Cell><Cell><Data ss:Type=\"String\">Amount</Data></Cell></Row>\n"
            . "<Row><Cell><Data ss:Type=\"String\">Total Revenue</Data></Cell><Cell><Data ss:Type=\"Number\">{$pnl['revenue']['total']}</Data></Cell></Row>\n"
            . "<Row><Cell><Data ss:Type=\"String\">Total Expenses</Data></Cell><Cell><Data ss:Type=\"Number\">{$pnl['expenses']['total']}</Data></Cell></Row>\n"
            . "<Row><Cell><Data ss:Type=\"String\">Net Income</Data></Cell><Cell ss:Formula=\"=R[-2]C-R[-1]C\"><Data ss:Type=\"Number\">{$pnl['net_income']}</Data></Cell></Row>\n";

        $bsRows = "<Row><Cell><Data ss:Type=\"String\">Section</Data></Cell><Cell><Data ss:Type=\"String\">Total</Data></Cell></Row>\n"
            . "<Row><Cell><Data ss:Type=\"String\">Total Assets</Data></Cell><Cell><Data ss:Type=\"Number\">{$bs['assets']['total']}</Data></Cell></Row>\n"
            . "<Row><Cell><Data ss:Type=\"String\">Total Liabilities</Data></Cell><Cell><Data ss:Type=\"Number\">{$bs['liabilities']['total']}</Data></Cell></Row>\n"
            . "<Row><Cell><Data ss:Type=\"String\">Total Equity</Data></Cell><Cell><Data ss:Type=\"Number\">{$bs['equity']['total']}</Data></Cell></Row>\n"
            . "<Row><Cell><Data ss:Type=\"String\">Liabilities + Equity</Data></Cell><Cell ss:Formula=\"=SUM(R[-2]C:R[-1]C)\"><Data ss:Type=\"Number\">" . ($bs['liabilities']['total'] + $bs['equity']['total']) . "</Data></Cell></Row>\n";

        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
            . "<Workbook xmlns=\"urn:schemas-microsoft-com:office:spreadsheet\" xmlns:ss=\"urn:schemas-microsoft-com:office:spreadsheet\">\n"
            . "  <Worksheet ss:Name=\"Trial Balance\"><Table>\n{$tbRows}  </Table></Worksheet>\n"
            . "  <Worksheet ss:Name=\"Income Statement\"><Table>\n{$pnlRows}  </Table></Worksheet>\n"
            . "  <Worksheet ss:Name=\"Balance Sheet\"><Table>\n{$bsRows}  </Table></Worksheet>\n"
            . "</Workbook>";
    }
}
