<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Models\ElectronicCheque;
use App\Services\ChequeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReceivedChequeApiController extends Controller
{
    public function __construct(
        protected ChequeService $chequeService
    ) {}

    /**
     * Get list of received cheques with aggregate stats
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $perPage = $request->input('per_page', 10);

        // Fetch cheques where user is receiver
        $query = ElectronicCheque::with(['issuer:id,full_name'])
            ->where('receiver_id', $user->id);

        // Aggregate Stats
        // "Unclaimed" could mean approved or sent, but not yet cashed/deposited
        $unclaimedAmount = (clone $query)->whereIn('status', ['approved', 'sent', 'verified'])->sum('amount');
        
        // Pending clearance
        $pendingQuery = (clone $query)->where('status', 'pending');
        $pendingCount = $pendingQuery->count();
        $pendingAmount = $pendingQuery->sum('amount');

        // Paginated List
        $cheques = $query->orderBy('created_at', 'desc')->paginate($perPage);

        $cheques->getCollection()->transform(function ($cheque) {
            $statusDisplay = ucfirst($cheque->status);
            if ($cheque->status === 'cashed') {
                $statusDisplay = 'Deposited to Wallet';
            }

            return [
                'id' => $cheque->id,
                'display_id' => '#CHQ-' . str_pad($cheque->id, 4, '0', STR_PAD_LEFT),
                'issuer_name' => $cheque->issuer->full_name ?? 'Unknown',
                'amount' => (float) $cheque->amount,
                'currency' => $cheque->currency ?? 'USD',
                'status' => $cheque->status,
                'status_display' => $statusDisplay,
                'is_secured' => !is_null($cheque->digital_signature),
                'created_at' => $cheque->created_at,
                'issue_date' => $cheque->issue_date,
            ];
        });

        return response()->json([
            'stats' => [
                'unclaimed_amount' => (float) $unclaimedAmount,
                'pending_count' => $pendingCount,
                'pending_amount' => (float) $pendingAmount,
            ],
            'cheques' => $cheques
        ]);
    }

    /**
     * Deposit/Cash a specific cheque
     */
    public function deposit(Request $request, ElectronicCheque $cheque): JsonResponse
    {
        $user = $request->user();

        if ($cheque->receiver_id !== $user->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        try {
            // ChequeService::cash handles the transaction and status update
            $this->chequeService->cash($cheque, $user);
            return response()->json(['message' => 'Cheque deposited successfully.']);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 400);
        }
    }

    /**
     * Bulk deposit multiple cheques
     */
    public function bulkDeposit(Request $request): JsonResponse
    {
        $request->validate([
            'cheque_ids' => 'required|array',
            'cheque_ids.*' => 'integer|exists:electronic_cheques,id'
        ]);

        $user = $request->user();
        $cheques = ElectronicCheque::whereIn('id', $request->cheque_ids)
            ->where('receiver_id', $user->id)
            ->whereIn('status', ['approved', 'sent', 'verified']) // Only depositable statuses
            ->get();

        if ($cheques->isEmpty()) {
            return response()->json(['message' => 'No eligible cheques found for deposit.'], 400);
        }

        $successCount = 0;
        $failedCount = 0;

        DB::beginTransaction();
        try {
            foreach ($cheques as $cheque) {
                try {
                    $this->chequeService->cash($cheque, $user);
                    $successCount++;
                } catch (\Exception $e) {
                    $failedCount++;
                    // Optionally log individual failures
                }
            }
            DB::commit();

            return response()->json([
                'message' => "Bulk deposit complete. {$successCount} successful, {$failedCount} failed.",
                'success_count' => $successCount,
                'failed_count' => $failedCount
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => 'Bulk deposit failed: ' . $e->getMessage()], 500);
        }
    }
}
