<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;

use App\Models\Setting;

class SettingsController extends Controller
{
    protected $auditService;

    public function __construct(AuditService $auditService)
    {
        $this->auditService = $auditService;
    }

    public function edit()
    {
        $settings = Setting::current();
        return view('admin.settings', compact('settings'));
    }

    public function update(Request $request)
    {
        $settings = Setting::current();

        $validated = $request->validate([
            'daily_transaction_limit' => ['required', 'numeric', 'min:0'],
            'standard_transaction_fee' => ['required', 'numeric', 'min:0', 'max:100'],
            'min_withdrawal_amount' => ['required', 'numeric', 'min:0'],
            'risk_threshold_score' => ['required', 'integer', 'min:0', 'max:100'],
            'allow_international_transactions' => ['boolean'],
            'auto_approve_verified_users' => ['boolean'],
            'maintenance_mode' => ['boolean'],
            'system_timezone' => ['required', 'string'],
            'default_currency' => ['required', 'string', 'size:3'],
        ]);

        // Fix toggles if they are not present in request (they won't be if unchecked)
        $validated['allow_international_transactions'] = $request->has('allow_international_transactions');
        $validated['auto_approve_verified_users'] = $request->has('auto_approve_verified_users');
        $validated['maintenance_mode'] = $request->has('maintenance_mode');

        $settings->update($validated);
        
        $this->auditService->log(Auth::user(), 'system.settings.updated');

        return back()->with('success', 'System settings updated successfully.');
    }

    public function security()
    {
        return view('admin.security', ['user' => Auth::user()]);
    }

    public function updateSecurity(Request $request)
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        Auth::user()->update([
            'password' => Hash::make($request->password),
        ]);

        $this->auditService->log(Auth::user(), 'admin.security.updated');

        return back()->with('success', 'Security settings updated successfully.');
    }
}
