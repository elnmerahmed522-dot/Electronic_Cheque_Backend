<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use Illuminate\Http\Request;

class TransactionController extends Controller
{
    public function index()
    {
        $transactions = Transaction::with(['cheque.issuer', 'cheque.receiver'])->latest('transaction_date')->paginate(15);
        return view('admin.transactions', compact('transactions'));
    }

    public function update(Request $request, Transaction $transaction)
    {
        $request->validate([
            'status' => 'required|in:pending,completed,failed'
        ]);

        $transaction->update([
            'status' => $request->status
        ]);

        // Send notification to the user associated with the transaction
        if ($transaction->user) {
            $transaction->user->notify(new \App\Notifications\TransactionStatusUpdated($transaction));
        }

        return back()->with('success', 'Transaction status updated and user notified.');
    }
}
