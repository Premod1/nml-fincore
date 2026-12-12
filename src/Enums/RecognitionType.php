<?php

namespace Nml\FinCore\Enums;

enum RecognitionType: string
{
    case DEFERRED_REVENUE = 'deferred_revenue';
    case PREPAID_EXPENSE = 'prepaid_expense';
}
