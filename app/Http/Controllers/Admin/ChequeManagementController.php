<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ElectronicCheque;
use App\Services\ChequeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ChequeManagementController extends Controller
{
    protected $chequeService;

    public function __construct(ChequeService $chequeService)
    {
        $this->chequeService = $chequeService;
    }

    public function review(ElectronicCheque $cheque)
    {
        return view('admin.cheques.review', compact('cheque'));
    }

    public function approve(Request $request, ElectronicCheque $cheque)
    {
        try {
            $this->chequeService->approve($cheque, Auth::user(), $request->notes);
            return redirect()->route('admin.dashboard')->with('success', 'Cheque approved successfully.');
        } catch (\Exception $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function reject(Request $request, ElectronicCheque $cheque)
    {
        $request->validate(['notes' => 'required|string']);

        try {
            $this->chequeService->reject($cheque, Auth::user(), $request->notes);
            return redirect()->route('admin.dashboard')->with('success', 'Cheque rejected successfully.');
        } catch (\Exception $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }
}
