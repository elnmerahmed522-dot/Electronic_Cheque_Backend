<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Bank Admin
        $admin = User::create([
            'full_name' => 'Bank Administrator',
            'email' => 'admin@fintechpay.com',
            'password' => Hash::make('password'),
            'phone' => '1234567890',
        ]);
        $admin->role = 'bank_admin';
        $admin->is_active = true;
        $admin->save();

        // 2. Main Demo Customer
        $customer = User::create([
            'full_name' => 'Ahmed Customer',
            'email' => 'customer@fintechpay.com',
            'password' => Hash::make('password'),
            'phone' => '0987654321',
        ]);
        $customer->role = 'customer';
        $customer->is_active = true;
        $customer->save();

        // 3. Main Demo Receiver
        $receiver = User::create([
            'full_name' => 'Sarah Receiver',
            'email' => 'receiver@fintechpay.com',
            'password' => Hash::make('password'),
            'phone' => '1122334455',
        ]);
        $receiver->role = 'receiver';
        $receiver->is_active = true;
        $receiver->save();

        // 4. Additional Random Customers
        $users = User::factory(5)->create(['password' => Hash::make('password')]);
        $users->each(function ($user) {
            $user->role = 'customer';
            $user->is_active = true;
            $user->save();
        });
        
        // 5. Additional Random Receivers
        $users = User::factory(5)->create(['password' => Hash::make('password')]);
        $users->each(function ($user) {
            $user->role = 'receiver';
            $user->is_active = true;
            $user->save();
        });
    }
}
