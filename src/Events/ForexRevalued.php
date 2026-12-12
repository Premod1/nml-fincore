<?php

namespace Nml\FinCore\Events;

class ForexRevalued
{
    public function __construct(public readonly array $payload)
    {
    }
}
