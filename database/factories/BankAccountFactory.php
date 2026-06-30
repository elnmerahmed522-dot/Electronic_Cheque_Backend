<?php

namespace Database\Factories;

use App\Models\BankAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\BankAccount>
 */
class BankAccountFactory extends Factory
{
    protected $model = BankAccount::class;

    public function definition(): array
    {
        return [
            'user_id'       => User::factory(),
            'account_number'=> 'ACC-' . str_pad($this->faker->unique()->numberBetween(1, 9999999999), 10, '0', STR_PAD_LEFT),
            'balance'       => $this->faker->randomFloat(2, 100, 10000),
            'held_balance'  => 0.00,
        ];
    }

    /**
     * Account with a specific balance for financial tests.
     */
    public function withBalance(float $balance): static
    {
        return $this->state(['balance' => $balance, 'held_balance' => 0.00]);
    }
}
