<?php

namespace Nml\FinCore\Console\Commands;

use Illuminate\Console\Command;
use Nml\FinCore\Services\RevenueRecognitionEngine;

class ProcessRecognitionSchedulesCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'fincore:process-recognition
                            {--date= : The reference date to process due recognition lines as of (defaults to today)}
                            {--id= : Process a specific recognition schedule by ID}';

    /**
     * The console command description.
     */
    protected $description = 'Process and post due revenue recognition and prepaid expense amortization entries';

    /**
     * Execute the console command.
     */
    public function handle(RevenueRecognitionEngine $engine): int
    {
        $date = $this->option('date') ?: now()->format('Y-m-d');
        $scheduleId = $this->option('id') ? (int) $this->option('id') : null;

        $this->info("Processing due recognition & amortization schedules as of {$date}...");

        $result = $engine->processDueRecognitions($date, null, $scheduleId);
        $count = $result['processed_count'];

        if ($count === 0) {
            $this->info("No recognition or amortization entries were due as of {$date}.");
            return self::SUCCESS;
        }

        $this->info("Posted {$count} recognition journal entries (Total: " . number_format($result['total_recognized'], 2) . "):");

        $rows = [];
        foreach ($result['entries'] as $entry) {
            $rows[] = [
                'ID'           => $entry->id,
                'Entry Number' => $entry->entry_number,
                'Date'         => is_string($entry->date) ? $entry->date : $entry->date->format('Y-m-d'),
                'Reference'    => $entry->reference,
                'Description'  => $entry->description,
                'Amount'       => number_format($entry->getDebitSum(), 2),
            ];
        }

        $this->table(['ID', 'Entry Number', 'Date', 'Reference', 'Description', 'Amount'], $rows);

        return self::SUCCESS;
    }
}
