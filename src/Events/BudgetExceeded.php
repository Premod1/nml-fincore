<?php

namespace Nml\FinCore\Events;

class BudgetExceeded
{
    public function __construct(public readonly array $payload)
    {
    }
}
