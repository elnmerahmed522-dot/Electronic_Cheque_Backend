<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\ElectronicCheque;
use App\Services\ChequeService;
use App\Services\OtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;

class ChequeController extends Controller
{
    protected $chequeService;
    protected $otpService;

    public function __construct(ChequeService $chequeService, OtpService $otpService)
    {
        $this->chequeService = $chequeService;
        $this->otpService = $otpService;
    }

    public function create()
    {
        // Get potential receivers (all users except self and bank admin)
        $receivers = User::where('id', '!=', Auth::id())
                         ->where('role', '!=', 'bank_admin')
                         ->get();
        return view('customer.create-cheque', compact('receivers'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'receiver_id' => 'required|exists:users,id',
            'amount' => 'required|numeric|min:1',
            'issue_date' => 'required|date|after_or_equal:today',
            'memo' => 'nullable|string|max:255',
        ]);

        // Store data in session and send OTP
        Session::put('pending_cheque', $request->all());
        $otp = $this->otpService->generate(Auth::user());
        Session::flash('demo_otp', $otp);

        return redirect()->route('cheques.otp');
    }

    public function showOtpForm()
    {
        if (!Session::has('pending_cheque')) {
            return redirect()->route('cheques.create');
        }
        return view('customer.cheque-otp');
    }

    public function confirm(Request $request)
    {
        $request->validate(['otp' => 'required|string|size:6']);

        if (!$this->otpService->verify(Auth::user(), $request->otp)) {
            return back()->withErrors(['otp' => 'Invalid or expired OTP.']);
        }

        $data = Session::get('pending_cheque');
        
        try {
            $cheque = $this->chequeService->create(Auth::user(), $data);
            Session::forget('pending_cheque');
            
            return redirect()->route('cheques.sent')->with('success', 'Cheque created successfully after verification.');
        } catch (\Exception $e) {
            return redirect()->route('cheques.create')->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function sentCheques()
    {
        $cheques = Auth::user()->issuedCheques()->latest()->paginate(10);
        return view('customer.sent-cheques', compact('cheques'));
    }

    public function cancel(ElectronicCheque $cheque)
    {
        try {
            $this->chequeService->cancel($cheque, Auth::user());
            return back()->with('success', 'Cheque cancelled successfully.');
        } catch (\Exception $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function proof(ElectronicCheque $cheque)
    {
        // Check authorization
        if ($cheque->issuer_id !== Auth::id() && $cheque->receiver_id !== Auth::id()) {
            abort(403);
        }

        return view('customer.cheque-proof', compact('cheque'));
    }
}
