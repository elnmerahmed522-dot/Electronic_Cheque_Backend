<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ElectronicCheque;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index()
    {
        // Stats
        $pendingCount = ElectronicCheque::where('status', 'pending')->count();
        $approvedCount = ElectronicCheque::where('status', 'approved')->count();
        $rejectedCount = ElectronicCheque::where('status', 'rejected')->count();

        // Pending Cheques List
        $pendingCheques = ElectronicCheque::where('status', 'pending')
                                          ->latest()
                                          ->take(10)
                                          ->get();

        return view('admin.dashboard', compact('pendingCount', 'approvedCount', 'rejectedCount', 'pendingCheques'));
    }
}
