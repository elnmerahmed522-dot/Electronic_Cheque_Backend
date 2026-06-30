<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserApiController extends Controller
{
    /**
     * Search for users (payees) by name or email
     */
    public function search(Request $request): JsonResponse
    {
        $request->validate([
            'q' => 'required|string|min:2'
        ]);

        $query = $request->input('q');
        $currentUser = $request->user();

        // Search for active customers (excluding the current user)
        $users = User::where('is_active', true)
            ->where('id', '!=', $currentUser->id)
            ->where(function ($q) use ($query) {
                $q->where('full_name', 'like', "%{$query}%")
                  ->orWhere('email', 'like', "%{$query}%");
            })
            ->select('id', 'full_name', 'email', 'avatar')
            ->limit(10)
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $users
        ]);
    }
}
