<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    /**
     * Handle an incoming request.
     *
     * Checks that the authenticated user has one of the required roles.
     * Returns JSON responses (not redirects) — compatible with API + Sanctum.
     *
     * Usage in routes:
     *   Route::middleware(['auth:sanctum', 'role:bank_admin'])
     *   Route::middleware(['auth:sanctum', 'role:bank_teller,bank_admin'])
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        // If no authenticated user, return 401
        if (!$user) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Unauthenticated.',
            ], 401);
        }

        // Check if the user's role is in the allowed roles list
        if (in_array($user->role, $roles)) {
            return $next($request);
        }

        // Role not allowed — return 403 Forbidden
        return response()->json([
            'status'  => 'error',
            'message' => 'Unauthorized. You do not have permission to perform this action.',
            'your_role'      => $user->role,
            'required_roles' => $roles,
        ], 403);
    }
}

