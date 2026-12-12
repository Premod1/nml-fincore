<?php

namespace Nml\FinCore\Console\Commands;

use Illuminate\Console\Command;
use Nml\FinCore\Services\JournalTemplateEngine;

class InstantiateJournalTemplateCommand extends Command
{
    protected $signature = 'fincore:instantiate-template
                            {code : The template code to instantiate}
                            {--param=* : Key=Value parameter pairs (e.g., --param=base_salary=100000)}
                            {--date= : Entry date (YYYY-MM-DD)}
                            {--post : Automatically post the generated journal entry}';

    protected $description = 'Instantiate a parameterized memorized journal entry template';

    public function handle(JournalTemplateEngine $engine): int
    {
        $params = [];
        foreach ((array) $this->option('param') as $pair) {
            if (str_contains($pair, '=')) {
                [$k, $v] = explode('=', $pair, 2);
                $params[trim($k)] = is_numeric($v) ? (float) $v : trim($v);
            }
        }

        $entry = $engine->instantiate(
            $this->argument('code'),
            $params,
            $this->option('date') ?: null,
            null,
            (bool) $this->option('post')
        );

        $this->info("Created {$entry->entry_number} (Status: {$entry->status->value}, Total: " . number_format($entry->getDebitSum(), 2) . ')');

        return self::SUCCESS;
    }
}
