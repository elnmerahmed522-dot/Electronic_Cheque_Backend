<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Models\ElectronicCheque;
use App\Models\User;
use App\Notifications\SystemNotification;
use App\Services\ChequeService;
use App\Services\OtpService;
use App\Mail\OtpMail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ChequeApiController extends Controller
{
    public function __construct(
        protected ChequeService $chequeService,
        protected OtpService $otpService
    ) {}

    /**
     * Get list of sent cheques
     */
    public function sent(Request $request): JsonResponse
    {
        $user = $request->user();
        $perPage = $request->input('per_page', 10);

        $cheques = ElectronicCheque::with(['receiver:id,full_name'])
            ->where('issuer_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        $cheques->getCollection()->transform(function ($cheque) {
            return [
                'id' => $cheque->id,
                'display_id' => '#CHQ-' . str_pad($cheque->id, 4, '0', STR_PAD_LEFT),
                'receiver_name' => $cheque->receiver->full_name ?? $cheque->payee_name ?? 'Unknown',
                'payee_name' => $cheque->payee_name, // Added for external payees
                'amount' => (float) $cheque->amount,
                'currency' => $cheque->currency ?? 'USD',
                'status' => $cheque->status,
                'is_secured' => !is_null($cheque->digital_signature),
                'created_at' => $cheque->created_at,
                'issue_date' => $cheque->issue_date,
            ];
        });

        return response()->json($cheques);
    }

    /**
     * Get specific cheque details
     */
    public function show(Request $request, ElectronicCheque $cheque): JsonResponse
    {
        $user = $request->user();

        // Ensure user is issuer or receiver
        if ($cheque->issuer_id !== $user->id && $cheque->receiver_id !== $user->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $cheque->load(['issuer:id,full_name,email', 'receiver:id,full_name,email']);

        return response()->json([
            'id'               => $cheque->id,
            'display_id'       => '#CHQ-' . str_pad($cheque->id, 4, '0', STR_PAD_LEFT),
            'issuer'           => $cheque->issuer,
            'receiver'         => $cheque->receiver,
            'payee_name'       => $cheque->payee_name,
            'amount'           => (float) $cheque->amount,
            'currency'         => $cheque->currency ?? 'USD',
            'status'           => $cheque->status,
            'issue_date'       => $cheque->issue_date,
            'expiry_date'      => $cheque->expiry_date,
            'qr_code'          => $cheque->qr_code,          // Scannable token for Teller
            'qr_code_image'    => $cheque->qr_code_image,    // Base64 PNG data URI for display
            'memo'             => $cheque->memo,
            'created_at'       => $cheque->created_at,
            'digital_signature'=> $cheque->digital_signature,
        ]);
    }

    /**
     * Step 1: Initiate cheque creation and send OTP
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'receiver_id' => 'nullable|exists:users,id',
            'payee_name'  => 'required_without:receiver_id|string|max:255',
            'payee_email' => 'nullable|email|max:255',
            'guest_pin'   => 'required_with:payee_email|nullable|string|size:4',
            'payee_account' => 'nullable|string|max:255',
            'amount'      => 'required|numeric|min:0.01',
            'currency'    => 'required|string|size:3',
            'issue_date'  => 'required|date',
            'maturity_date' => 'nullable|date|after_or_equal:issue_date',
            'memo'        => 'nullable|string|max:255',
        ]);

        $user = $request->user();

        if ($request->receiver_id && $user->id == $request->receiver_id) {
             throw ValidationException::withMessages(['receiver_id' => 'Cannot issue cheque to yourself']);
        }

        // Generate OTP
        $otp = $this->otpService->generate($user);
        \Log::info("OTP for User {$user->full_name} is: {$otp}");

        // Dispatch OTP Mail
        $expirySeconds = \App\Models\Setting::current()->otp_expiry_seconds ?? 120;
        $expiryMinutes = max(1, (int) round($expirySeconds / 60));
        Mail::to($user->email)->queue(new OtpMail($otp, $user->full_name, 'Cheque Issuance Verification', $expiryMinutes));

        // Store cheque data in cache keyed by user ID
        $cacheKey = 'pending_cheque_' . $user->id;
        cache()->put($cacheKey, [
            'receiver_id'   => $request->receiver_id,
            'payee_name'    => $request->payee_name,
            'payee_email'   => $request->payee_email,
            'guest_pin'     => $request->guest_pin,
            'payee_account' => $request->payee_account,
            'amount'        => $request->amount,
            'currency'      => $request->currency,
            'issue_date'    => $request->issue_date,
            'maturity_date' => $request->maturity_date,
            'memo'          => $request->memo,
        ], now()->addMinutes(10));

        $responseData = [
            'message' => 'OTP sent successfully. Please verify to issue cheque.',
            'otp_step' => true,
        ];

        return response()->json($responseData);
    }

    /**
     * Step 2: Verify OTP and create cheque
     */
    public function confirm(Request $request): JsonResponse
    {
        $request->validate([
            'otp' => 'required|string|size:6',
        ]);

        $user = $request->user();

        if (!$this->otpService->verify($user, $request->otp)) {
            throw ValidationException::withMessages(['otp' => 'Invalid or expired OTP.']);
        }

        $cacheKey = 'pending_cheque_' . $user->id;
        $chequeData = cache()->get($cacheKey);

        if (!$chequeData) {
            return response()->json(['message' => 'Cheque data expired or not found. Please restart the process.'], 400);
        }

        try {
            DB::beginTransaction();

            // Set guest fields if present
            if (!empty($chequeData['payee_email'])) {
                $chequeData['guest_pin_hash'] = Hash::make($chequeData['guest_pin']);
                $chequeData['guest_token'] = Str::random(60);
                $chequeData['guest_token_expires_at'] = now()->addDays(7);
            }

            // Create the cheque using the service with the full data array
            $cheque = $this->chequeService->create($user, $chequeData);

            // Update status to sent since it is confirmed
            $cheque->update(['status' => 'sent']);

            // Clear cache
            cache()->forget($cacheKey);

            // Notify the receiver (if they are a registered user)
            if ($cheque->receiver_id && $cheque->receiver) {
                $displayId = '#CHQ-' . str_pad($cheque->id, 4, '0', STR_PAD_LEFT);
                $cheque->receiver->notify(new SystemNotification(
                    '💸 New Cheque Received',
                    "{$user->full_name} has issued you a cheque ({$displayId}) for " . number_format($cheque->amount, 2) . ' ' . ($cheque->currency ?? 'USD') . '.',
                    'success',
                    '/my-cheques',
                    $cheque->id
                ));
            } elseif ($cheque->payee_email && $cheque->guest_token) {
                // Send Guest Email
                $guestLink = config('app.frontend_url', 'http://localhost:3000') . '/claim-cheque/' . $cheque->guest_token;
                Mail::to($cheque->payee_email)->queue(
                    new \App\Mail\GuestChequeNotification($user->full_name, $cheque->amount, $cheque->currency ?? 'USD', $guestLink)
                );
            }

            // Notify the issuer that the cheque is on its way
            $displayId = '#CHQ-' . str_pad($cheque->id, 4, '0', STR_PAD_LEFT);
            $user->notify(new SystemNotification(
                '✅ Cheque Issued Successfully',
                "Your cheque ({$displayId}) for " . number_format($cheque->amount, 2) . ' ' . ($cheque->currency ?? 'USD') . ' has been issued and is now active.',
                'info',
                '/my-cheques',
                $cheque->id
            ));

            DB::commit();

            return response()->json([
                'message' => 'Cheque issued successfully.',
                'cheque'  => [
                    'id'            => $cheque->id,
                    'display_id'    => '#CHQ-' . str_pad($cheque->id, 4, '0', STR_PAD_LEFT),
                    'amount'        => (float) $cheque->amount,
                    'currency'      => $cheque->currency,
                    'payee_name'    => $cheque->receiver->full_name ?? $cheque->payee_name,
                    'payee_account' => $cheque->payee_account,
                    'issue_date'    => $cheque->issue_date,
                    'expiry_date'   => $cheque->expiry_date,
                    'qr_code'       => $cheque->qr_code,          // Scannable token
                    'qr_code_image' => $cheque->qr_code_image,    // Base64 PNG for display
                    'status'        => $cheque->status,
                ]
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 400);
        }
    }

    /**
     * Cancel a cheque (must be pending)
     */
    public function cancel(Request $request, ElectronicCheque $cheque): JsonResponse
    {
        $user = $request->user();

        if ($cheque->issuer_id !== $user->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        try {
            $this->chequeService->cancel($cheque, $user);
            return response()->json(['message' => 'Cheque cancelled successfully.']);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 400);
        }
    }
}
