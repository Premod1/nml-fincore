<?php

namespace Nml\FinCore\Models;

use Illuminate\Database\Eloquent\Model;

class JournalEntryTemplate extends Model
{
    protected $fillable = [
        'code',
        'name',
        'description',
        'type',
        'sbu_code',
        'parameters',
        'lines_schema',
        'is_active',
    ];

    protected $casts = [
        'parameters'   => 'array',
        'lines_schema' => 'array',
        'is_active'    => 'boolean',
    ];

    public function getTable(): string
    {
        return config('accounting.table_prefix', 'fincore_') . 'journal_entry_templates';
    }
}
