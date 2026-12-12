<?php

namespace Nml\FinCore\Enums;

enum RecognitionMethod: string
{
    case STRAIGHT_LINE = 'straight_line';
    case DAILY_PRO_RATA = 'daily_pro_rata';
    case MILESTONE = 'milestone';
}
