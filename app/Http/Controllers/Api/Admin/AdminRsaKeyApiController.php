<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\RsaKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminRsaKeyApiController extends Controller
{
    /**
     * List all RSA keys
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = $request->input('per_page', 15);

        $keys = RsaKey::with('user:id,full_name')
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return response()->json($keys);
    }

    /**
     * Store a newly created RSA key
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'public_key' => 'required|string',
            'key_type' => 'required|in:system,user,teller',
            'user_id' => 'required_if:key_type,user,teller|exists:users,id|nullable',
        ]);

        // Generate a unique fingerprint for the public key
        // A simple way is to hash the public key
        $fingerprint = hash('sha256', $request->public_key);

        // Check if fingerprint already exists
        if (RsaKey::where('fingerprint', $fingerprint)->exists()) {
            return response()->json(['message' => 'This RSA public key already exists in the system.'], 400);
        }

        $rsaKey = RsaKey::create([
            'user_id' => $request->user_id,
            'public_key' => $request->public_key,
            'fingerprint' => $fingerprint,
            'status' => 'active',
            'key_type' => $request->key_type,
        ]);

        return response()->json([
            'message' => 'RSA Key added successfully.',
            'rsa_key' => $rsaKey
        ], 201);
    }

    /**
     * Remove or revoke the specified RSA key
     */
    public function destroy(RsaKey $rsaKey): JsonResponse
    {
        // For audit purposes, we might just want to revoke it instead of deleting
        $rsaKey->update(['status' => 'revoked']);
        
        return response()->json([
            'message' => 'RSA Key revoked successfully.'
        ]);
    }
}
