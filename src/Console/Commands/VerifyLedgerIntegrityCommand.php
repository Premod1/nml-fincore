<?php

namespace Nml\FinCore\Console\Commands;

use Illuminate\Console\Command;
use Nml\FinCore\Services\LedgerIntegrityEngine;

class VerifyLedgerIntegrityCommand extends Command
{
    protected $signature = 'fincore:verify-ledger-integrity';

    protected $description = 'Verify cryptographic SHA-256 hash chain integrity across all posted journal entries';

    public function handle(LedgerIntegrityEngine $engine): int
    {
        $result = $engine->verifyLedgerIntegrity();

        if ($result['is_valid']) {
            $this->info("Ledger integrity VERIFIED: {$result['checked_count']} hash-chained journal entries intact.");
            return self::SUCCESS;
        }

        $this->error("LEDGER TAMPERING DETECTED ({$result['checked_count']} entries checked, " . count($result['violations']) . ' violations):');
        foreach ($result['violations'] as $v) {
            $this->line(" - [{$v['entry_number']}] {$v['reason']}");
        }

        return self::FAILURE;
    }
}
