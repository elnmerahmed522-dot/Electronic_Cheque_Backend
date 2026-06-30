<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminUserApiController extends Controller
{
    /**
     * List all users
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = $request->input('per_page', 15);
        $search = $request->input('search');

        $query = User::query();

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $users = $query->orderBy('created_at', 'desc')->paginate($perPage);

        return response()->json($users);
    }

    /**
     * Update a user's role or status
     */
    public function update(Request $request, User $user): JsonResponse
    {
        $request->validate([
            'role' => 'sometimes|string|in:customer,bank_admin,receiver,bank_teller',
            'is_active' => 'sometimes|boolean',
        ]);

        // Prevent admin from deactivating themselves
        if ($request->has('is_active') && !$request->is_active && $user->id === $request->user()->id) {
            return response()->json(['message' => 'You cannot deactivate your own account.'], 403);
        }

        $user->update($request->only(['role', 'is_active']));

        return response()->json([
            'message' => 'User updated successfully.',
            'user' => $user
        ]);
    }
}
