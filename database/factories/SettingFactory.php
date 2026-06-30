<?php

namespace Database\Factories;

use App\Models\Setting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Setting>
 */
class SettingFactory extends Factory
{
    protected $model = Setting::class;

    public function definition(): array
    {
        return [
            'daily_transaction_limit'         => 50000.00,
            'standard_transaction_fee'        => 2.50,
            'min_withdrawal_amount'           => 10.00,
            'risk_threshold_score'            => 75,
            'allow_international_transactions'=> true,
            'auto_approve_verified_users'     => false,
            'maintenance_mode'               => false,
            'system_timezone'                => 'UTC',
            'default_currency'               => 'USD',
            'otp_expiry_seconds'             => 120,
        ];
    }
}
