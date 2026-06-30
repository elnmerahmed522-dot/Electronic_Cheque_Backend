<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Models\ElectronicCheque;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Carbon\Carbon;

class DashboardApiController extends Controller
{
    /**
     * Get dashboard summary statistics
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $account = $user->bankAccounts()->first();

        // Calculate 30-day sent volume
        $thirtyDaysAgo = Carbon::now()->subDays(30);
        $sentVolume30d = ElectronicCheque::where('issuer_id', $user->id)
            ->where('created_at', '>=', $thirtyDaysAgo)
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->sum('amount');

        // Total issued cheques count
        $issuedCount = ElectronicCheque::where('issuer_id', $user->id)->count();

        return response()->json([
            'balance' => $account ? (float) $account->balance : 0.00,
            'held_balance' => $account ? (float) $account->held_balance : 0.00,
            'sent_volume_30d' => (float) $sentVolume30d,
            'issued_count' => $issuedCount,
        ]);
    }

    /**
     * Get recent ledger entries (both sent and received cheques)
     */
    public function ledger(Request $request): JsonResponse
    {
        $user = $request->user();
        
        $perPage = $request->input('per_page', 10);

        // Fetch cheques where user is either issuer or receiver
        $cheques = ElectronicCheque::with(['issuer:id,full_name', 'receiver:id,full_name'])
            ->where(function ($query) use ($user) {
                $query->where('issuer_id', $user->id)
                      ->orWhere('receiver_id', $user->id);
            })
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        // Format the response
        $cheques->getCollection()->transform(function ($cheque) use ($user) {
            $type = $cheque->issuer_id === $user->id ? 'sent' : 'received';
            $counterparty = $type === 'sent' 
                ? ($cheque->receiver->full_name ?? $cheque->payee_name ?? 'Unknown') 
                : ($cheque->issuer->full_name ?? 'Unknown');

            // Map backend status to UI status logic if needed, or pass as is
            // 'created', 'pending', 'approved', 'sent', 'verified', 'cashed', 'transferred', 'expired', 'rejected', 'cancelled'
            $statusDisplay = ucfirst($cheque->status);
            if ($cheque->status === 'cashed') {
                $statusDisplay = 'Cleared';
            }

            return [
                'id' => $cheque->id,
                'display_id' => '#CHQ-' . str_pad($cheque->id, 4, '0', STR_PAD_LEFT),
                'type' => $type, // 'sent' or 'received'
                'counterparty_name' => $counterparty,
                'amount' => (float) $cheque->amount,
                'currency' => $cheque->currency ?? 'USD',
                'status' => $cheque->status, // Raw status
                'status_display' => $statusDisplay,
                'is_secured' => !is_null($cheque->digital_signature),
                'created_at' => $cheque->created_at,
                'issue_date' => $cheque->issue_date,
            ];
        });

        return response()->json($cheques);
    }
}
