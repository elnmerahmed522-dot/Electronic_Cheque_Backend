<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuditService;
use App\Services\OtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    protected $otpService;
    protected $auditService;

    public function __construct(OtpService $otpService, AuditService $auditService)
    {
        $this->otpService = $otpService;
        $this->auditService = $auditService;
    }

    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        if (Auth::validate($request->only('email', 'password'))) {
            $user = \App\Models\User::where('email', $request->email)->first();

            if (!$user->is_active) {
                throw ValidationException::withMessages([
                    'email' => __('Your account is inactive.'),
                ]);
            }

            // Generate OTP
            $otp = $this->otpService->generate($user);

            // Store user ID in session for OTP verification step
            session(['auth.otp_user_id' => $user->id]);
            
            // In a real app, send OTP via SMS/Email. 
            // For demo, we flash it to the session to display on screen.
            session()->flash('demo_otp', $otp);

            return redirect()->route('otp.verify');
        }

        throw ValidationException::withMessages([
            'email' => __('The provided credentials do not match our records.'),
        ]);
    }

    public function showOtpForm()
    {
        if (!session()->has('auth.otp_user_id')) {
            return redirect()->route('login');
        }

        return view('auth.otp-verify');
    }

    public function verifyOtp(Request $request)
    {
        $request->validate([
            'otp' => 'required|string|size:6',
        ]);

        $userId = session('auth.otp_user_id');
        
        if (!$userId) {
            return redirect()->route('login');
        }

        $user = \App\Models\User::find($userId);

        if (!$user || !$this->otpService->verify($user, $request->otp)) {
            throw ValidationException::withMessages([
                'otp' => __('The provided OTP is invalid or has expired.'),
            ]);
        }

        // Login the user
        Auth::login($user);
        session()->forget('auth.otp_user_id');
        
        $this->auditService->log($user, 'auth.login');

        // Redirect based on role
        if ($user->isBankAdmin()) {
            return redirect()->intended(route('admin.dashboard'));
        }

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request)
    {
        $user = Auth::user();
        if ($user) {
            $this->auditService->log($user, 'auth.logout');
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
