<?php

namespace Nml\FinCore\Enums;

enum SegmentDimension: string
{
    case COST_CENTER = 'cost_center';
    case PROFIT_CENTER = 'profit_center';
    case DEPARTMENT = 'department';
    case PROJECT = 'project';

    public function columnName(): string
    {
        return match ($this) {
            self::COST_CENTER   => 'cost_center_code',
            self::PROFIT_CENTER => 'profit_center_code',
            self::DEPARTMENT    => 'department_code',
            self::PROJECT       => 'project_code',
        };
    }
}
