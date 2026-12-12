<?php

namespace Nml\FinCore\Enums;

enum RecognitionScheduleStatus: string
{
    case ACTIVE = 'active';
    case PAUSED = 'paused';
    case COMPLETED = 'completed';
    case TERMINATED = 'terminated';
}
