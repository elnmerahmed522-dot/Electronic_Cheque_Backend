<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Carbon\Carbon;

class AuditService
{
    /**
     * Log a user action.
     *
     * @param User|null $user The user performing the action (optional for system actions)
     * @param string $action The action name (e.g., 'cheque.created')
     * @param array|null $details Additional details for the log
     * @param string|null $ipAddress The IP address of the user
     * @return void
     */
    public function log(?User $user, string $action, ?array $details = null, ?string $ipAddress = null): void
    {
        AuditLog::create([
            'user_id' => $user ? $user->id : null,
            'action' => $action,
            'details' => $details,
            'ip_address' => $ipAddress ?? request()->ip(),
            'action_date' => Carbon::now(),
        ]);
    }
}
