<?php

namespace Nml\FinCore\Events;

class BankReconciled
{
    public function __construct(public readonly array $payload)
    {
    }
}
