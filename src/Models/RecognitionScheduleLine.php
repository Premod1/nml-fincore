<?php

namespace Nml\FinCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Nml\FinCore\Enums\RecognitionLineStatus;

class RecognitionScheduleLine extends Model
{
    protected $fillable = [
        'schedule_id',
        'sequence',
        'period_start',
        'period_end',
        'scheduled_date',
        'days_count',
        'milestone_name',
        'milestone_percentage',
        'is_milestone_completed',
        'amount',
        'status',
        'journal_entry_id',
        'posted_at',
        'notes',
    ];

    protected $casts = [
        'sequence'               => 'integer',
        'period_start'           => 'date',
        'period_end'             => 'date',
        'scheduled_date'         => 'date',
        'days_count'             => 'integer',
        'milestone_percentage'   => 'float',
        'is_milestone_completed' => 'boolean',
        'amount'                 => 'float',
        'status'                 => RecognitionLineStatus::class,
        'posted_at'              => 'datetime',
    ];

    public function getTable(): string
    {
        return config('accounting.table_prefix', 'fincore_') . 'recognition_schedule_lines';
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(RecognitionSchedule::class, 'schedule_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }
}
