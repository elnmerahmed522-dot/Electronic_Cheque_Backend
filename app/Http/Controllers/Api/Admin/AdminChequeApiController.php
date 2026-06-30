<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ElectronicCheque;
use App\Services\ChequeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminChequeApiController extends Controller
{
    protected $chequeService;

    public function __construct(ChequeService $chequeService)
    {
        $this->chequeService = $chequeService;
    }

    /**
     * Get all cheques that require approval (e.g. pending and above a threshold)
     * For demonstration, we'll fetch 'pending' or 'sent' cheques, or ones flagged.
     */
    public function index(Request $request): JsonResponse
    {
        $perPage  = $request->input('per_page', 20);
        $status   = $request->input('status');   // optional filter

        $query = ElectronicCheque::with(['issuer:id,full_name,email', 'receiver:id,full_name,email'])
            ->whereNotIn('status', ['cashed', 'expired', 'transferred']) // exclude fully-done
            ->orderBy('created_at', 'desc');

        if ($status) {
            $query->where('status', $status);
        }

        $cheques = $query->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'data'   => $cheques->items(),
            'meta'   => [
                'current_page' => $cheques->currentPage(),
                'last_page'    => $cheques->lastPage(),
                'total'        => $cheques->total(),
            ],
        ]);
    }

    /**
     * Approve a cheque.
     */
    public function approve(Request $request, ElectronicCheque $cheque): JsonResponse
    {
        try {
            $this->chequeService->approve($cheque, $request->user(), $request->input('notes'));

            return response()->json([
                'status' => 'success',
                'message' => 'Cheque has been successfully approved.',
                'data' => $cheque->fresh()
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 400);
        }
    }

    /**
     * Reject a cheque.
     */
    public function reject(Request $request, ElectronicCheque $cheque): JsonResponse
    {
        try {
            // Require notes for rejection if needed, or get from request
            $notes = $request->input('notes') ?? 'Rejected by admin';
            $this->chequeService->reject($cheque, $request->user(), $notes);

            return response()->json([
                'status' => 'success',
                'message' => 'Cheque has been rejected.',
                'data' => $cheque->fresh()
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 400);
        }
    }
}
