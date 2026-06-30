<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditService;
use App\Services\OtpService;
use App\Mail\OtpMail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;

/**
 * AuthApiController
 *
 * Handles all authentication flows for the React SPA via JSON responses.
 * Uses a two-step login: credentials → OTP → Sanctum token.
 *
 * Flow:
 *   1. POST /api/auth/login       — validate credentials, send OTP
 *   2. POST /api/auth/otp-verify  — verify OTP, return Bearer token
 *   3. GET  /api/user             — return authenticated user details
 *   4. POST /api/auth/logout      — revoke current token
 */
class AuthApiController extends Controller
{
    public function __construct(
        protected OtpService   $otpService,
        protected AuditService $auditService
    ) {}

    // ──────────────────────────────────────────────────────────────────────────
    // Step 1 — Validate credentials and issue OTP
    // ──────────────────────────────────────────────────────────────────────────

    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        /** @var User $user */
        $user = User::where('email', $request->email)->first();

        // Verify credentials without creating a session
        if (!Auth::validate($request->only('email', 'password'))) {
            if ($user) {
                $this->auditService->log($user, 'auth.failed', [
                    'ip' => $request->ip(),
                    'reason' => 'invalid_credentials'
                ]);
            }
            throw ValidationException::withMessages([
                'email' => 'The provided credentials do not match our records.',
            ]);
        }

        if (!$user->is_active) {
            $this->auditService->log($user, 'auth.failed', [
                'ip' => $request->ip(),
                'reason' => 'inactive_account'
            ]);
            return response()->json([
                'message' => 'Your account is inactive. Please contact support.',
            ], 403);
        }

        // Generate and store the OTP
        $otp = $this->otpService->generate($user);
        \Log::info("Login OTP for User {$user->full_name} is: {$otp}");

        // Dispatch OTP Mail
        $expirySeconds = \App\Models\Setting::current()->otp_expiry_seconds ?? 120;
        $expiryMinutes = max(1, (int) round($expirySeconds / 60));
        Mail::to($user->email)->queue(new OtpMail($otp, $user->full_name, 'Login Verification', $expiryMinutes));

        $responseData = [
            'message'  => 'OTP sent successfully. Please verify to continue.',
            'otp_step' => true,
            'user_id'  => $user->id,
        ];

        return response()->json($responseData, 200);
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Step 2 — Verify OTP and return Sanctum Bearer token
    // ──────────────────────────────────────────────────────────────────────────

    public function verifyOtp(Request $request): JsonResponse
    {
        $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'otp'     => 'required|string|size:6',
        ]);

        /** @var User $user */
        $user = User::findOrFail($request->user_id);

        if (!$this->otpService->verify($user, $request->otp)) {
            throw ValidationException::withMessages([
                'otp' => 'The provided OTP is invalid or has expired.',
            ]);
        }

        // Update last login timestamp
        $user->update(['last_login_at' => now()]);

        // Revoke all previous tokens for this user (single session policy)
        $user->tokens()->delete();

        // Create a new Sanctum token
        $token = $user->createToken('spa-token')->plainTextToken;

        $this->auditService->log($user, 'auth.login', [
            'ip' => $request->ip(),
        ]);

        return response()->json([
            'message' => 'Authentication successful.',
            'token'   => $token,
            'user'    => $this->formatUser($user),
        ], 200);
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Register — Customer self-registration
    // ──────────────────────────────────────────────────────────────────────────

    public function register(Request $request): JsonResponse
    {
        $request->validate([
            'full_name'             => ['required', 'string', 'max:255'],
            'email'                 => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'phone'                 => ['nullable', 'string', 'max:20'],
            'password'              => ['required', 'confirmed', Rules\Password::defaults()],
            'terms'                 => ['required', 'accepted'],
        ]);

        try {
            $user = DB::transaction(function () use ($request) {
                // 1. Create User
                $user = User::create([
                    'full_name' => $request->full_name,
                    'email'     => $request->email,
                    'phone'     => $request->phone,
                    'password'  => Hash::make($request->password),
                ]);

                // 2. Set role and is_active explicitly (not mass-assignable)
                $user->role      = 'customer';
                $user->is_active = true;
                $user->save();

                // 3. Create Bank Account with demo balance
                $user->bankAccounts()->create([
                    'account_number' => 'ACC-' . str_pad(random_int(0, 9999999999), 10, '0', STR_PAD_LEFT),
                    'balance'        => 1000.00,
                    'held_balance'   => 0.00,
                ]);

                // 4. Audit
                $this->auditService->log($user, 'auth.register', [
                    'ip' => request()->ip(),
                ]);

                return $user;
            });

            // Issue token immediately after registration (skip OTP for new sign-ups)
            $token = $user->createToken('spa-token')->plainTextToken;

            return response()->json([
                'message' => 'Account created successfully.',
                'token'   => $token,
                'user'    => $this->formatUser($user),
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Registration failed. Please try again.',
            ], 500);
        }
    }

    // ──────────────────────────────────────────────────────────────────────────
    // GET /api/user — Return current authenticated user
    // ──────────────────────────────────────────────────────────────────────────

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user()->load('bankAccounts');

        return response()->json([
            'user' => $this->formatUser($user),
        ]);
    }

    // ──────────────────────────────────────────────────────────────────────────
    // POST /api/auth/logout — Revoke the current token
    // ──────────────────────────────────────────────────────────────────────────

    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->auditService->log($user, 'auth.logout', [
            'ip' => $request->ip(),
        ]);

        // Revoke only the current token
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Helpers
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Build a safe, consistent user payload for all API responses.
     * Never expose password, remember_token, or raw account_number.
     */
    private function formatUser(User $user): array
    {
        $account = $user->bankAccounts->first();

        return [
            'id'            => $user->id,
            'full_name'     => $user->full_name,
            'email'         => $user->email,
            'phone'         => $user->phone,
            'role'          => $user->role,
            'is_active'     => $user->is_active,
            'avatar'        => $user->avatar ?? null,   // relative path e.g. /storage/avatars/xxx.jpg
            'last_login_at' => $user->last_login_at,
            'created_at'    => $user->created_at,
            'account'       => $account ? [
                'balance'      => (float) $account->balance,
                'held_balance' => (float) $account->held_balance,
            ] : null,
        ];
    }
}
