<?php

namespace Nml\FinCore\Events;

use Nml\FinCore\Models\JournalEntry;

class JournalEntryPosted
{
    public function __construct(public readonly JournalEntry $entry)
    {
    }
}
