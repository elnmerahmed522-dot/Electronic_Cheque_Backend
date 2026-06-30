<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'full_name'    => 'sometimes|string|max:255',
            'phone'        => 'sometimes|string|max:20',
            'avatar'       => 'sometimes|file|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
        ]);

        if (isset($validated['phone'])) {
            $user->phone = $validated['phone'];
            $user->phone_number = $validated['phone'];
        }

        if (isset($validated['full_name'])) {
            $user->full_name = $validated['full_name'];
        }

        if ($request->hasFile('avatar')) {
            // Delete old avatar file if it exists and is stored locally
            if ($user->avatar && \Illuminate\Support\Str::startsWith($user->avatar, '/storage/')) {
                $oldPath = str_replace('/storage/', 'public/', $user->avatar);
                \Illuminate\Support\Facades\Storage::delete($oldPath);
            }
            // Store new avatar
            $path = $request->file('avatar')->store('avatars', 'public');
            $user->avatar = '/storage/' . $path;
        }

        $user->save();

        // Reload bank accounts to return same structure as GET /api/user
        $user->load('bankAccounts');
        $account = $user->bankAccounts->first();

        // Return the RELATIVE avatar path (e.g. /storage/avatars/xxx.jpg).
        // The Frontend builds the full URL dynamically via utils/avatarUrl.js
        // using the baseURL from api.js — so update-ip.js keeps everything in sync.
        return response()->json([
            'status'  => 'success',
            'message' => 'Profile updated successfully',
            'data'    => [
                'id'            => $user->id,
                'full_name'     => $user->full_name,
                'email'         => $user->email,
                'phone'         => $user->phone,
                'role'          => $user->role,
                'is_active'     => $user->is_active,
                'avatar'        => $user->avatar ?? null,
                'last_login_at' => $user->last_login_at,
                'created_at'    => $user->created_at,
                'account'       => $account ? [
                    'balance'      => (float) $account->balance,
                    'held_balance' => (float) $account->held_balance,
                ] : null,
            ],
        ]);
    }

    public function changePassword(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:8|confirmed',
        ]);

        if (!\Hash::check($validated['current_password'], $user->password)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Current password is incorrect.',
            ], 400);
        }

        $user->password = \Hash::make($validated['new_password']);
        $user->save();

        return response()->json([
            'status' => 'success',
            'message' => 'Password changed successfully',
        ]);
    }
}
