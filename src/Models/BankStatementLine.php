<?php

namespace Nml\FinCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankStatementLine extends Model
{
    protected $fillable = [
        'account_id',
        'bank_reconciliation_id',
        'format',
        'external_id',
        'transaction_hash',
        'transaction_date',
        'amount',
        'type',
        'reference',
        'description',
        'status',
        'matched_journal_entry_line_id',
        'raw_payload',
    ];

    protected $casts = [
        'transaction_date' => 'date',
        'amount'           => 'float',
        'raw_payload'      => 'array',
    ];

    public function getTable(): string
    {
        return config('accounting.table_prefix', 'fincore_') . 'bank_statement_lines';
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function reconciliation(): BelongsTo
    {
        return $this->belongsTo(BankReconciliation::class, 'bank_reconciliation_id');
    }

    public function matchedLine(): BelongsTo
    {
        return $this->belongsTo(JournalEntryLine::class, 'matched_journal_entry_line_id');
    }
}
