<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Auth\AuthApiController;
use App\Http\Controllers\Api\Customer\DashboardApiController;
use App\Http\Controllers\Api\Customer\ChequeApiController;
use App\Http\Controllers\Api\Customer\ReceivedChequeApiController;
use App\Http\Controllers\Api\Customer\UserApiController;
use App\Http\Controllers\Api\Teller\BankTellerApiController;
use App\Http\Controllers\Api\Admin\AdminUserApiController;
use App\Http\Controllers\Api\Admin\AdminRsaKeyApiController;
use App\Http\Controllers\Api\Admin\AdminAuditLogApiController;
use App\Http\Controllers\Api\Admin\AdminChequeApiController;
use App\Http\Controllers\Api\Customer\ReportApiController;
use App\Http\Controllers\Api\Customer\NotificationApiController;

/*
|--------------------------------------------------------------------------
| API Routes — Fortress Pay Electronic Cheque System
|--------------------------------------------------------------------------
|
| All routes return JSON. The React SPA communicates exclusively through
| these endpoints using Sanctum token authentication.
|
*/

// ── Public Routes (no auth required) ─────────────────────────────────────────

Route::prefix('auth')->group(function () {
    // Step 1: Validate credentials and issue OTP
    Route::post('/login',        [AuthApiController::class, 'login']);
    // Step 2: Submit OTP → receive Sanctum token
    Route::post('/otp-verify',   [AuthApiController::class, 'verifyOtp'])
         ->middleware('throttle:5,10');
    // Registration (self-service customer sign-up)
    Route::post('/register',     [AuthApiController::class, 'register']);
});
// ── Phase 4: Guest Cheque Routes ───────────────────────────────────────────────
Route::get('/guest/cheque/{token}', [\App\Http\Controllers\Api\GuestChequeApiController::class, 'details']);
Route::post('/guest/cheque/{token}/verify', [\App\Http\Controllers\Api\GuestChequeApiController::class, 'verify']);

// ── Protected Routes (Sanctum token required) ─────────────────────────────────

Route::middleware('auth:sanctum')->group(function () {

    // Auth
    Route::post('/auth/logout',  [AuthApiController::class, 'logout']);
    Route::get('/user',          [AuthApiController::class, 'me']);

    /*
    |-----------------------------------------------------------------------
    | Phase 2 routes (Customer)
    |-----------------------------------------------------------------------
    */
    Route::get('/dashboard',                   [DashboardApiController::class, 'index']);
    Route::get('/cheques/ledger',              [DashboardApiController::class, 'ledger']);
    Route::get('/cheques/sent',                [ChequeApiController::class, 'sent']);
    Route::post('/cheques',                    [ChequeApiController::class, 'store']);
    Route::post('/cheques/confirm',            [ChequeApiController::class, 'confirm']);
    Route::get('/cheques/received',            [ReceivedChequeApiController::class, 'index']);
    Route::post('/cheques/{cheque}/deposit',   [ReceivedChequeApiController::class, 'deposit']);
    Route::post('/cheques/bulk-deposit',       [ReceivedChequeApiController::class, 'bulkDeposit']);
    Route::get('/cheques/{cheque}',            [ChequeApiController::class, 'show']);
    Route::post('/cheques/{cheque}/cancel',    [ChequeApiController::class, 'cancel']);
    Route::get('/users/search',                [UserApiController::class, 'search']);
    Route::post('/user/profile',                [\App\Http\Controllers\Api\ProfileController::class, 'updateProfile']);
    Route::put('/user/profile',                [\App\Http\Controllers\Api\ProfileController::class, 'updateProfile']);
    Route::put('/user/password',               [\App\Http\Controllers\Api\ProfileController::class, 'changePassword']);
    Route::get('/notifications',               [NotificationApiController::class, 'index']);
    Route::put('/notifications/read-all',      [NotificationApiController::class, 'markAllAsRead']);
    Route::put('/notifications/{id}/read',     [NotificationApiController::class, 'markAsRead']);
    Route::get('/reports/analytics',           [ReportApiController::class, 'analytics']);

    /*
    |-----------------------------------------------------------------------
    | Phase 4 routes (Admin) — Protected: bank_admin only
    |-----------------------------------------------------------------------
    */
    Route::prefix('admin')->middleware('role:bank_admin')->group(function () {
        Route::get('/cheques',                     [AdminChequeApiController::class, 'index']);
        Route::post('/cheques/{cheque}/approve',   [AdminChequeApiController::class, 'approve']);
        Route::post('/cheques/{cheque}/reject',    [AdminChequeApiController::class, 'reject']);
        Route::get('/users',                       [AdminUserApiController::class, 'index']);
        Route::patch('/users/{user}',              [AdminUserApiController::class, 'update']);
        Route::put('/users/{user}',                [AdminUserApiController::class, 'update']);
        Route::get('/audit-logs',                  [AdminAuditLogApiController::class, 'index']);
        Route::apiResource('/rsa-keys',            AdminRsaKeyApiController::class);
        // OTP settings
        Route::get('/settings', function () {
            return response()->json([
                'otp_expiry_seconds' => cache()->get('otp_expiry_seconds', 120)
            ]);
        });
        Route::post('/settings',                   function (\Illuminate\Http\Request $r) {
            $r->validate(['otp_expiry_seconds' => 'required|integer|min:30|max:600']);
            // Store in cache/config for now; replace with DB model when AdminSettings is created
            cache()->forever('otp_expiry_seconds', $r->otp_expiry_seconds);
            return response()->json(['message' => 'Settings saved.', 'otp_expiry_seconds' => $r->otp_expiry_seconds]);
        });
    });


    /*
    |-----------------------------------------------------------------------
    | Phase 4 routes (Bank Teller Scanner) — Protected: bank_teller/bank_admin only
    |-----------------------------------------------------------------------
    */
    Route::prefix('scanner')->middleware('role:bank_teller,bank_admin')->group(function () {
        Route::post('/validate',           [BankTellerApiController::class, 'validate']);
        Route::post('/{cheque}/cash',      [BankTellerApiController::class, 'cash']);
        Route::post('/{cheque}/flag',      [BankTellerApiController::class, 'flag']);
        Route::get('/session-stats',       [BankTellerApiController::class, 'sessionStats']);
    });
});
