<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $account = $user->bankAccounts()->first();
        
        // Stats
        $balance = $account ? $account->balance : 0;
        $activeChequesCount = $user->issuedCheques()->whereIn('status', ['created', 'pending', 'approved', 'sent'])->count();
        $receivedChequesCount = $user->receivedCheques()->whereIn('status', ['sent', 'approved'])->count(); // Actionable cheques

        // Recent Transactions (limit 5)
        // We need a way to get transactions for this account. 
        // Transactions are linked to cheques. 
        // We can get transactions where the cheque issuer OR receiver is the user.
        // For simplicity, let's just get transactions via cheques related to user.
        // A better way would be to have a relationship on User/BankAccount to Transactions directly or through Cheques.
        
        // Let's rely on the fact that Transactions are linked to Cheques.
        // And Cheques are linked to Users.
        // But Transaction doesn't store user_id directly.
        // This is a small design gap in the ERD vs implementation convenience, but we can query it.
        // "Get transactions where cheque.issuer_id = user.id OR cheque.receiver_id = user.id"
        
        $recentTransactions = \App\Models\Transaction::whereHas('cheque', function($q) use ($user) {
            $q->where('issuer_id', $user->id)
              ->orWhere('receiver_id', $user->id);
        })->latest('transaction_date')->take(5)->get();

        return view('customer.dashboard', compact('user', 'account', 'balance', 'activeChequesCount', 'receivedChequesCount', 'recentTransactions'));
    }
}
