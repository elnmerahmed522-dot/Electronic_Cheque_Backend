<?php

namespace App\Http\Controllers\Api\Teller;

use App\Http\Controllers\Controller;
use App\Models\ElectronicCheque;
use App\Notifications\SystemNotification;
use App\Services\ChequeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BankTellerApiController extends Controller
{
    public function __construct(
        protected ChequeService $chequeService
    ) {}

    /**
     * Validate a scanned QR code
     */
    public function validate(Request $request): JsonResponse
    {
        $request->validate([
            'qr_code' => 'required|string',
        ]);

        $qrCode = $request->qr_code;
        $cheque = null;

        // Check if it's a Dynamic QR Code (from the Guest Portal)
        if (str_starts_with($qrCode, 'DYN-')) {
            $chequeId = \Illuminate\Support\Facades\Cache::get("dynamic_qr_{$qrCode}");
            if ($chequeId) {
                $cheque = ElectronicCheque::with(['issuer:id,full_name', 'receiver:id,full_name'])->find($chequeId);
            } else {
                return response()->json([
                    'is_valid' => false,
                    'message' => 'Dynamic QR Code has expired or is invalid. Please ask the payee to regenerate it.'
                ], 404);
            }
        } else {
            // Standard static QR code validation
            $cheque = ElectronicCheque::with(['issuer:id,full_name', 'receiver:id,full_name'])
                ->where('qr_code', $qrCode)
                ->first();
        }

        if (!$cheque) {
            return response()->json([
                'is_valid' => false,
                'message' => 'Invalid QR Code or Cheque not found.'
            ], 404);
        }

        return response()->json([
            'is_valid' => true,
            'cheque' => [
                'id' => $cheque->id,
                'display_id' => '#CHQ-' . str_pad($cheque->id, 4, '0', STR_PAD_LEFT),
                'issuer_name' => $cheque->issuer->full_name ?? 'Unknown',
                'receiver_name' => $cheque->receiver->full_name ?? 'Unknown',
                'amount' => (float) $cheque->amount,
                'currency' => $cheque->currency ?? 'USD',
                'status' => $cheque->status,
                'issue_date' => $cheque->issue_date,
                'is_secured' => !is_null($cheque->digital_signature),
            ]
        ]);
    }

    /**
     * Cash/Deposit the cheque (Teller Action)
     */
    public function cash(Request $request, ElectronicCheque $cheque): JsonResponse
    {
        // Must be in a valid state to cash
        if (!in_array($cheque->status, ['approved', 'sent', 'verified'])) {
            return response()->json(['message' => 'Cheque cannot be cashed in its current state (' . $cheque->status . ').'], 400);
        }

        $teller = $request->user();

        try {
            DB::beginTransaction();
            
            $this->chequeService->cash($cheque, $cheque->receiver);
            
            // Log teller action
            if (class_exists(\App\Models\AuditLog::class)) {
                \App\Models\AuditLog::create([
                    'user_id' => $teller->id,
                    'action' => 'teller.cashed_cheque',
                    'action_date' => now(),
                    'ip_address' => $request->ip(),
                    'details' => json_encode(['cheque_id' => $cheque->id]),
                ]);
            }

            // Notify the issuer that their cheque was cashed
            $displayId = '#CHQ-' . str_pad($cheque->id, 4, '0', STR_PAD_LEFT);
            if ($cheque->issuer) {
                $cheque->issuer->notify(new SystemNotification(
                    '🏦 Cheque Cleared',
                    "Your cheque ({$displayId}) for " . number_format($cheque->amount, 2) . ' ' . ($cheque->currency ?? 'USD') . ' has been successfully cashed by a bank teller.',
                    'success',
                    '/my-cheques',
                    $cheque->id
                ));
            }

            // Notify the receiver as well
            if ($cheque->receiver) {
                $cheque->receiver->notify(new SystemNotification(
                    '💰 Funds Received',
                    "Cheque ({$displayId}) for " . number_format($cheque->amount, 2) . ' ' . ($cheque->currency ?? 'USD') . ' has been cashed and funds have been processed.',
                    'success',
                    '/received',
                    $cheque->id
                ));
            }

            DB::commit();
            return response()->json(['message' => 'Cheque cashed successfully.']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 400);
        }
    }

    /**
     * Flag the cheque for review
     */
    public function flag(Request $request, ElectronicCheque $cheque): JsonResponse
    {
        $request->validate([
            'reason' => 'required|string|max:255',
        ]);

        $teller = $request->user();

        $cheque->update(['status' => 'flagged']);

        // Log the flag action
        if (class_exists(\App\Models\AuditLog::class)) {
            \App\Models\AuditLog::create([
                'user_id' => $teller->id,
                'action' => 'teller.flagged_cheque',
                'action_date' => now(),
                'ip_address' => $request->ip(),
                'details' => json_encode([
                    'cheque_id' => $cheque->id,
                    'reason' => $request->reason
                ]),
            ]);
        }

        return response()->json(['message' => 'Cheque has been flagged for review.']);
    }

    /**
     * Get session stats for the teller dashboard
     */
    public function sessionStats(Request $request): JsonResponse
    {
        $teller = $request->user();

        // Count how many audit logs this teller has today for cashing cheques
        $processedCount = 0;
        if (class_exists(\App\Models\AuditLog::class)) {
            $processedCount = \App\Models\AuditLog::where('user_id', $teller->id)
                ->where('action', 'teller.cashed_cheque')
                ->whereDate('action_date', today())
                ->count();
        }

        return response()->json([
            'processed_today' => $processedCount,
        ]);
    }
}
