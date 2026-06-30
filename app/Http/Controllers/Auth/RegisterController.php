<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;

class RegisterController extends Controller
{
    protected $auditService;

    public function __construct(AuditService $auditService)
    {
        $this->auditService = $auditService;
    }

    public function showRegistrationForm()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'terms' => ['required', 'accepted'],
        ]);

        try {
            DB::transaction(function () use ($request) {
                // 1. Create User
                $user = User::create([
                    'full_name' => $request->full_name,
                    'email' => $request->email,
                    'password' => Hash::make($request->password),
                ]);

                // Set role and is_active explicitly (not mass-assignable for security)
                $user->role = 'customer';
                $user->is_active = true;
                $user->save();

                // 2. Create Bank Account
                // Generate a random 10-digit account number
                $accountNumber = 'ACC-' . str_pad(random_int(0, 9999999999), 10, '0', STR_PAD_LEFT);
                
                $user->bankAccounts()->create([
                    'account_number' => $accountNumber,
                    'balance' => 1000.00, // Sign-up bonus for demo
                    'held_balance' => 0.00,
                ]);

                // 3. Log Action
                $this->auditService->log($user, 'auth.register', ['ip' => $request->ip()]);

                // 4. Login
                auth()->login($user);
            });

            return redirect()->route('dashboard');

        } catch (\Exception $e) {
            return back()->withErrors(['email' => 'Registration failed. Please try again.']);
        }
    }
}
