<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ElectronicCheque;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class GuestChequeApiController extends Controller
{
    /**
     * Fetch cheque details (without sensitive QR data)
     */
    public function details(Request $request, $token): JsonResponse
    {
        $cheque = ElectronicCheque::where('guest_token', $token)->first();

        if (!$cheque) {
            return response()->json(['message' => 'Invalid or expired cheque link.'], 404);
        }

        if ($cheque->guest_token_expires_at && $cheque->guest_token_expires_at->isPast()) {
            if ($cheque->status !== 'expired') {
                $cheque->update(['status' => 'expired']);
            }
            return response()->json(['message' => 'This cheque link has expired.'], 400);
        }

        if ($cheque->status === 'expired') {
             return response()->json(['message' => 'This cheque has expired.'], 400);
        }

        if ($cheque->status === 'cashed') {
            return response()->json(['message' => 'This cheque has already been cashed.'], 400);
        }
        
        if ($cheque->status === 'cancelled') {
            return response()->json(['message' => 'This cheque was cancelled by the issuer.'], 400);
        }
        
        if ($cheque->status === 'locked') {
            return response()->json(['message' => 'This cheque has been locked due to multiple failed verification attempts.'], 403);
        }

        return response()->json([
            'issuer_name' => $cheque->issuer->full_name ?? 'Unknown',
            'amount' => (float) $cheque->amount,
            'currency' => $cheque->currency ?? 'USD',
            'issue_date' => $cheque->issue_date,
            'maturity_date' => $cheque->maturity_date,
            'payee_account' => $cheque->payee_account,
            'status' => $cheque->status,
        ]);
    }

    /**
     * Verify the PIN provided by the guest
     */
    public function verify(Request $request, $token): JsonResponse
    {
        $request->validate([
            'pin' => 'required|string|size:4',
        ]);

        $cheque = ElectronicCheque::where('guest_token', $token)->first();

        if (!$cheque) {
            return response()->json(['message' => 'Invalid or expired cheque link.'], 404);
        }

        if ($cheque->status === 'locked') {
             return response()->json(['message' => 'This cheque is locked.'], 403);
        }

        if (!Hash::check($request->pin, $cheque->guest_pin_hash)) {
            // Rate Limiting
            $cheque->pin_attempts += 1;
            $cheque->save();

            if ($cheque->pin_attempts >= 3) {
                $cheque->update(['status' => 'locked']);
                return response()->json(['message' => 'Maximum attempts reached. Cheque is now locked.'], 403);
            }

            $remaining = 3 - $cheque->pin_attempts;
            return response()->json(['message' => "Invalid PIN. {$remaining} attempts remaining."], 400);
        }

        // PIN is correct, reset attempts
        $cheque->update(['pin_attempts' => 0]);

        // Generate the 5-minute dynamic QR hash
        $dynamicHash = 'DYN-' . Str::random(40);
        $expiryMinutes = 5;

        Cache::put("dynamic_qr_{$dynamicHash}", $cheque->id, now()->addMinutes($expiryMinutes));

        return response()->json([
            'message' => 'Identity verified.',
            'dynamic_qr' => $dynamicHash,
            'expires_in_seconds' => $expiryMinutes * 60,
        ]);
    }
}
