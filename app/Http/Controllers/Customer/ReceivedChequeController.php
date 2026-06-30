<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\ElectronicCheque;
use App\Services\ChequeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ReceivedChequeController extends Controller
{
    protected $chequeService;

    public function __construct(ChequeService $chequeService)
    {
        $this->chequeService = $chequeService;
    }

    public function index()
    {
        $cheques = Auth::user()->receivedCheques()->latest()->paginate(10);
        return view('customer.received-cheques', compact('cheques'));
    }

    public function deposit(ElectronicCheque $cheque)
    {
        // Ensure user owns this cheque receipt
        if ($cheque->receiver_id !== Auth::id()) {
            abort(403);
        }

        try {
            $this->chequeService->cash($cheque, Auth::user());
            return back()->with('success', 'Cheque deposited successfully.');
        } catch (\Exception $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }
}
