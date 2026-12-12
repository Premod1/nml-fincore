<?php

namespace Nml\FinCore\Enums;

enum RecognitionLineStatus: string
{
    case PENDING = 'pending';
    case POSTED = 'posted';
    case SKIPPED = 'skipped';
    case CANCELLED = 'cancelled';
}
