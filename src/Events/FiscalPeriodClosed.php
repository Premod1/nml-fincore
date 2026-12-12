<?php

namespace Nml\FinCore\Events;

class FiscalPeriodClosed
{
    public function __construct(public readonly array $payload)
    {
    }
}
