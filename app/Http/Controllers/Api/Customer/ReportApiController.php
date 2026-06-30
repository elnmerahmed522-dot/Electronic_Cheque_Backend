<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Models\ElectronicCheque;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ReportApiController extends Controller
{
    /**
     * Get financial analytics for the reporting dashboard.
     */
    public function analytics(Request $request): JsonResponse
    {
        $user = $request->user();
        
        // 1. Calculate Monthly Cash Flow (Last 6 Months)
        $sixMonthsAgo = Carbon::now()->subMonths(5)->startOfMonth();
        
        // Fetch all relevant cheques for the last 6 months
        $cheques = ElectronicCheque::where('created_at', '>=', $sixMonthsAgo)
            ->where(function($query) use ($user) {
                $query->where('issuer_id', $user->id)
                      ->orWhere('receiver_id', $user->id);
            })
            // Only count cheques that are not cancelled or rejected for flow
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->get();

        $cashFlowData = [];
        
        // Initialize last 6 months with 0
        for ($i = 5; $i >= 0; $i--) {
            $monthLabel = Carbon::now()->subMonths($i)->format('M');
            $cashFlowData[$monthLabel] = [
                'name' => $monthLabel,
                'incoming' => 0,
                'outgoing' => 0
            ];
        }

        // Populate actual values
        foreach ($cheques as $cheque) {
            $month = $cheque->created_at->format('M');
            if (isset($cashFlowData[$month])) {
                if ($cheque->issuer_id === $user->id) {
                    $cashFlowData[$month]['outgoing'] += $cheque->amount;
                }
                if ($cheque->receiver_id === $user->id) {
                    $cashFlowData[$month]['incoming'] += $cheque->amount;
                }
            }
        }

        // 2. Calculate Status Distribution (All time for this user's issued/received cheques)
        $statusCounts = ElectronicCheque::where('issuer_id', $user->id)
            ->orWhere('receiver_id', $user->id)
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->get();

        $statusMapping = [
            'cashed' => 'Cleared',
            'pending' => 'Pending',
            'approved' => 'Approved',
            'cancelled' => 'Cancelled',
            'rejected' => 'Rejected',
            'sent' => 'Sent'
        ];

        $distributionData = [];
        foreach ($statusCounts as $statusRecord) {
            $uiName = $statusMapping[$statusRecord->status] ?? ucfirst($statusRecord->status);
            $distributionData[] = [
                'name' => $uiName,
                'value' => $statusRecord->total,
                'rawStatus' => $statusRecord->status
            ];
        }

        // 3. Quick Summary Stats
        $totalReceived = ElectronicCheque::where('receiver_id', $user->id)
            ->where('status', 'cashed')
            ->sum('amount');
            
        $totalIssued = ElectronicCheque::where('issuer_id', $user->id)
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->sum('amount');
            
        $activeHolds = ElectronicCheque::where('receiver_id', $user->id)
            ->where('status', 'pending')
            ->count();

        return response()->json([
            'cashFlow' => array_values($cashFlowData),
            'statusDistribution' => empty($distributionData) ? [['name' => 'No Data', 'value' => 1]] : $distributionData,
            'summary' => [
                'totalReceived' => (float) $totalReceived,
                'totalIssued' => (float) $totalIssued,
                'activeHolds' => $activeHolds
            ]
        ]);
    }
}
