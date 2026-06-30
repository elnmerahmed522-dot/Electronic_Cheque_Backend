<?php

namespace App\Http\Controllers;

use App\Models\ElectronicCheque;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class ReportController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        
        // 1. Monthly Volume (Sum of transactions involved in this month)
        // For a customer, this could be cheques issued OR received. 
        // Let's count transactions linked to cheques they are involved in.
        $startOfMonth = Carbon::now()->startOfMonth();
        
        $monthlyVolume = Transaction::whereHas('cheque', function ($query) use ($user) {
            $query->where('issuer_id', $user->id)
                  ->orWhere('receiver_id', $user->id);
        })
        ->where('created_at', '>=', $startOfMonth)
        ->where('status', 'completed')
        ->sum('amount');

        // 2. Previous Month Volume for comparison
        $startOfLastMonth = Carbon::now()->subMonth()->startOfMonth();
        $endOfLastMonth = Carbon::now()->subMonth()->endOfMonth();
        
        $lastMonthVolume = Transaction::whereHas('cheque', function ($query) use ($user) {
            $query->where('issuer_id', $user->id)
                  ->orWhere('receiver_id', $user->id);
        })
        ->whereBetween('created_at', [$startOfLastMonth, $endOfLastMonth])
        ->where('status', 'completed')
        ->sum('amount');
        
        $volumeGrowth = 0;
        if ($lastMonthVolume > 0) {
            $volumeGrowth = (($monthlyVolume - $lastMonthVolume) / $lastMonthVolume) * 100;
        }

        // 3. Approval Rate (For Issuer: Approved / Total Issued)
        $totalIssued = ElectronicCheque::where('issuer_id', $user->id)->count();
        $totalApproved = ElectronicCheque::where('issuer_id', $user->id)
                                        ->whereIn('status', ['approved', 'sent', 'completed', 'cashed'])
                                        ->count();
        
        $approvalRate = $totalIssued > 0 ? ($totalApproved / $totalIssued) * 100 : 0;

        // 4. Fees Saved (Mock calculation: e.g., 1% of total volume saved compared to traditional banking)
        // Or flat fee of $10 per cheque.
        $totalLifetimeVolume = Transaction::whereHas('cheque', function ($query) use ($user) {
            $query->where('issuer_id', $user->id)
                  ->orWhere('receiver_id', $user->id);
        })->where('status', 'completed')->sum('amount');
        
        $feesSaved = $totalLifetimeVolume * 0.005; // 0.5% savings

        return view('customer.reports', compact('monthlyVolume', 'volumeGrowth', 'approvalRate', 'feesSaved'));
    }
}
