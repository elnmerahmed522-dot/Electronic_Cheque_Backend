<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $fillable = [
        'daily_transaction_limit',
        'standard_transaction_fee',
        'min_withdrawal_amount',
        'risk_threshold_score',
        'allow_international_transactions',
        'auto_approve_verified_users',
        'maintenance_mode',
        'system_timezone',
        'default_currency',
        'otp_expiry_seconds',
    ];

    protected $casts = [
        'daily_transaction_limit' => 'decimal:2',
        'standard_transaction_fee' => 'decimal:2',
        'min_withdrawal_amount' => 'decimal:2',
        'risk_threshold_score' => 'integer',
        'allow_international_transactions' => 'boolean',
        'auto_approve_verified_users' => 'boolean',
        'maintenance_mode' => 'boolean',
        'otp_expiry_seconds' => 'integer',
    ];

    public static function current()
    {
        return static::first() ?: static::create();
    }
}
