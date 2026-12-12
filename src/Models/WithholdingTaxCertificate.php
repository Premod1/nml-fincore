<?php

namespace Nml\FinCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WithholdingTaxCertificate extends Model
{
    protected $fillable = [
        'certificate_number',
        'journal_entry_id',
        'tax_id',
        'partnerable_type',
        'partnerable_id',
        'payment_date',
        'gross_amount',
        'wht_rate',
        'wht_amount',
        'net_paid',
        'currency',
        'status',
        'metadata',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'gross_amount' => 'float',
        'wht_rate'     => 'float',
        'wht_amount'   => 'float',
        'net_paid'     => 'float',
        'metadata'     => 'array',
    ];

    public function getTable(): string
    {
        return config('accounting.table_prefix', 'fincore_') . 'withholding_tax_certificates';
    }

    public function tax(): BelongsTo
    {
        return $this->belongsTo(Tax::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
