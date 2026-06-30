<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminAuditLogApiController extends Controller
{
    /**
     * List all audit logs
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = $request->input('per_page', 20);

        $logs = AuditLog::with('user:id,full_name,email')
            ->orderBy('action_date', 'desc')
            ->paginate($perPage);

        return response()->json($logs);
    }
}
