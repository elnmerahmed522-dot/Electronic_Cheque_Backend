<?php

namespace Database\Seeders;

use App\Models\BankAccount;
use App\Models\User;
use Illuminate\Database\Seeder;

class BankAccountSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::all();

        foreach ($users as $user) {
            // Skip admin (usually doesn't have a personal bank account in this context, or maybe they do)
            if ($user->role === 'bank_admin') continue;

            BankAccount::create([
                'user_id' => $user->id,
                'account_number' => 'ACC-' . str_pad($user->id, 8, '0', STR_PAD_LEFT), // Will be encrypted by model
                'balance' => rand(1000, 50000) + (rand(0, 99) / 100),
                'held_balance' => 0,
            ]);
        }
    }
}
