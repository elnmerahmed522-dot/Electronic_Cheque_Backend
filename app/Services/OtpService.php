<?php

namespace App\Services;

use App\Models\OtpVerification;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Carbon\Carbon;

class OtpService
{
    /**
     * Maximum allowed failed OTP attempts before the code is burned.
     */
    private const MAX_FAILED_ATTEMPTS = 5;

    /**
     * Generate a new OTP for the user.
     *
     * @param User $user
     * @return string The plain text OTP code
     */
    public function generate(User $user): string
    {
        // 1. Invalidate previous unused OTPs
        OtpVerification::where('user_id', $user->id)
            ->where('is_used', false)
            ->update(['expiry_time' => Carbon::now()]);

        // 2. Generate new 6-digit code
        $code = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        // 3. Store hashed code in DB
        $expirySeconds = \App\Models\Setting::current()->otp_expiry_seconds ?? 120;
        OtpVerification::create([
            'user_id' => $user->id,
            'otp_code' => Hash::make($code),
            'expiry_time' => Carbon::now()->addSeconds($expirySeconds),
            'failed_attempts' => 0,
        ]);

        return $code;
    }

    /**
     * Verify the provided OTP code.
     * Includes brute-force protection: after MAX_FAILED_ATTEMPTS,
     * the OTP is permanently burned and a new one must be generated.
     *
     * @param User $user
     * @param string $code
     * @return bool
     */
    public function verify(User $user, string $code): bool
    {
        // Find the latest valid OTP
        $otp = OtpVerification::where('user_id', $user->id)
            ->where('is_used', false)
            ->where('expiry_time', '>', Carbon::now())
            ->latest()
            ->first();

        if (!$otp) {
            return false;
        }

        // Check if OTP has been locked out due to too many failed attempts
        if ($otp->failed_attempts >= self::MAX_FAILED_ATTEMPTS) {
            // Burn the OTP — force user to request a new one
            $otp->update(['is_used' => true]);
            return false;
        }

        if (!Hash::check($code, $otp->otp_code)) {
            // Increment failed attempt counter
            $otp->increment('failed_attempts');
            return false;
        }

        // Mark as used
        $otp->update(['is_used' => true]);

        return true;
    }
}
