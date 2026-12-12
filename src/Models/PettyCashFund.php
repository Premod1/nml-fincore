<?php

namespace Nml\FinCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PettyCashFund extends Model
{
    protected $fillable = [
        'code',
        'name',
        'petty_cash_account_id',
        'funding_bank_account_id',
        'custodian_user_id',
        'custodian_name',
        'float_limit',
        'current_balance',
        'replenishment_threshold',
        'sbu_code',
        'is_active',
    ];

    protected $casts = [
        'float_limit'             => 'float',
        'current_balance'         => 'float',
        'replenishment_threshold' => 'float',
        'is_active'               => 'boolean',
    ];

    public function getTable(): string
    {
        return config('accounting.table_prefix', 'fincore_') . 'petty_cash_funds';
    }

    public function vouchers(): HasMany
    {
        return $this->hasMany(PettyCashVoucher::class, 'fund_id');
    }

    public function needsReplenishment(): bool
    {
        return $this->current_balance <= $this->replenishment_threshold;
    }
}
