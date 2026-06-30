<?php

namespace Database\Seeders;

use App\Models\ElectronicCheque;
use App\Models\Transaction;
use App\Models\User;
use App\Models\ChequeApproval;
use Illuminate\Database\Seeder;
use Carbon\Carbon;

class ChequeSeeder extends Seeder
{
    public function run(): void
    {
        $customers = User::where('role', 'customer')->get();
        $receivers = User::where('role', 'receiver')->get();
        $admin = User::where('role', 'bank_admin')->first();

        if ($customers->isEmpty() || $receivers->isEmpty()) return;

        // 1. Pending Cheques
        foreach ($customers as $index => $customer) {
             $receiver = $receivers->random();
             $amount = rand(100, 1000);
             
             $cheque = ElectronicCheque::create([
                'issuer_id' => $customer->id,
                'receiver_id' => $receiver->id,
                'amount' => $amount,
                'status' => 'pending',
                'issue_date' => Carbon::now(),
                'expiry_date' => Carbon::now()->addMonths(6),
                'memo' => 'Payment for service #' . ($index + 1),
             ]);
             
             // Initial transaction log (Using 'transfer' as a placeholder for creation/sending since 'creation' isn't in enum)
             // Or better, let's stick to what's available: 'cash', 'transfer', 'deposit'.
             // Maybe 'transfer' fits best for issuance? Or maybe I should update migration to include 'issuance'.
             // For now, I'll use 'transfer' and status 'pending'.
             Transaction::create([
                 'cheque_id' => $cheque->id,
                 'amount' => $amount,
                 'transaction_type' => 'transfer',
                 'status' => 'pending',
                 'transaction_date' => Carbon::now(),
             ]);
        }

        // 2. Approved/Completed Cheques
        for ($i = 0; $i < 5; $i++) {
             $customer = $customers->random();
             $receiver = $receivers->random();
             $amount = rand(500, 5000);
             
             $cheque = ElectronicCheque::create([
                'issuer_id' => $customer->id,
                'receiver_id' => $receiver->id,
                'amount' => $amount,
                'status' => 'cashed', // Changed from completed to cashed
                'issue_date' => Carbon::now()->subDays(rand(1, 10)),
                'expiry_date' => Carbon::now()->addMonths(6),
                'memo' => 'Completed payment',
             ]);

             // Creation TX
             Transaction::create([
                 'cheque_id' => $cheque->id,
                 'amount' => $amount,
                 'transaction_type' => 'transfer',
                 'status' => 'completed',
                 'transaction_date' => $cheque->issue_date,
             ]);
             
             // Approval
             ChequeApproval::create([
                 'cheque_id' => $cheque->id,
                 'admin_id' => $admin->id,
                 'approval_status' => 'approved',
                 'notes' => 'Auto approved by seeder',
                 'approval_date' => $cheque->issue_date->addMinutes(30),
             ]);

             // Completion TX
             Transaction::create([
                 'cheque_id' => $cheque->id,
                 'amount' => $amount,
                 'transaction_type' => 'deposit',
                 'status' => 'completed',
                 'transaction_date' => $cheque->issue_date->addHours(2),
             ]);
        }
        
         // 3. Rejected Cheques
        for ($i = 0; $i < 3; $i++) {
             $customer = $customers->random();
             $receiver = $receivers->random();
             $amount = rand(5000, 10000);
             
             $cheque = ElectronicCheque::create([
                'issuer_id' => $customer->id,
                'receiver_id' => $receiver->id,
                'amount' => $amount,
                'status' => 'rejected',
                'issue_date' => Carbon::now()->subDays(rand(1, 5)),
                'expiry_date' => Carbon::now()->addMonths(6),
                'memo' => 'High value payment',
             ]);

             // Creation
              Transaction::create([
                 'cheque_id' => $cheque->id,
                 'amount' => $amount,
                 'transaction_type' => 'transfer',
                 'status' => 'pending',
                 'transaction_date' => $cheque->issue_date,
             ]);
             
             // Rejection
             ChequeApproval::create([
                 'cheque_id' => $cheque->id,
                 'admin_id' => $admin->id,
                 'approval_status' => 'rejected',
                 'notes' => 'Suspicious activity detected',
                 'approval_date' => $cheque->issue_date->addHours(1),
             ]);
             
             // Rejection TX
              Transaction::create([
                 'cheque_id' => $cheque->id,
                 'amount' => $amount,
                 'transaction_type' => 'transfer', // Changed from cancellation to transfer (failed)
                 'status' => 'failed',
                 'transaction_date' => $cheque->issue_date->addHours(1),
             ]);
        }
    }
}
