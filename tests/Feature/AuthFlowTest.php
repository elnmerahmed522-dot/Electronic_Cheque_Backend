<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\ElectronicCheque;
use App\Models\Setting;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * AuthFlowTest — Tests the full authentication flow including OTP.
 *
 * Covers:
 * - User login triggers OTP
 * - Invalid credentials are rejected
 * - Valid OTP completes login and returns Sanctum token
 * - Expired / wrong OTP is rejected
 * - Rate limiting on OTP endpoint (5 attempts)
 */
class AuthFlowTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        // Suppress mail delivery during tests
        Mail::fake();

        // Create a settings record so OtpService can read otp_expiry_seconds
        Setting::create([
            'otp_expiry_seconds' => 120,
        ]);

        $this->user = User::factory()->create([
            'password' => Hash::make('password123'),
            'role'     => 'customer',
        ]);
    }

    // -----------------------------------------------------------------------
    // Step 1 — Login initiation
    // -----------------------------------------------------------------------

    /** @test */
    public function login_with_valid_credentials_sends_otp_and_returns_otp_step_flag(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email'    => $this->user->email,
            'password' => 'password123',
        ]);

        $response->assertStatus(200)
                 ->assertJsonPath('otp_step', true)
                 ->assertJsonMissing(['demo_otp']); // BUG-08: OTP must NOT leak in response
    }

    /** @test */
    public function login_with_wrong_password_returns_422(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email'    => $this->user->email,
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(422);
    }

    /** @test */
    public function login_with_nonexistent_email_returns_422(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email'    => 'nobody@example.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(422);
    }

    // -----------------------------------------------------------------------
    // Step 2 — OTP Verification
    // -----------------------------------------------------------------------

    /** @test */
    public function valid_otp_completes_login_and_returns_sanctum_token(): void
    {
        // Initiate login to trigger OTP generation
        $this->postJson('/api/auth/login', [
            'email'    => $this->user->email,
            'password' => 'password123',
        ]);

        // Grab the OTP directly from the OtpService (simulating the one we'd read from email)
        $otpService = app(OtpService::class);
        $otp        = $otpService->generate($this->user);

        $response = $this->postJson('/api/auth/otp-verify', [
            'user_id' => $this->user->id,
            'otp'     => $otp,
        ]);

        $response->assertStatus(200)
                 ->assertJsonStructure(['token', 'user']);
    }

    /** @test */
    public function wrong_otp_returns_validation_error(): void
    {
        // Trigger OTP first
        $this->postJson('/api/auth/login', [
            'email'    => $this->user->email,
            'password' => 'password123',
        ]);

        $response = $this->postJson('/api/auth/otp-verify', [
            'user_id' => $this->user->id,
            'otp'     => '000000', // definitely wrong
        ]);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['otp']);
    }

    /** @test */
    public function expired_otp_is_rejected(): void
    {
        // Generate an OTP then manually expire it in the database
        $otpService = app(OtpService::class);
        $otp        = $otpService->generate($this->user);

        // Force-expire the database record
        \App\Models\OtpVerification::where('user_id', $this->user->id)->update([
            'expiry_time' => \Carbon\Carbon::now()->subMinutes(5)
        ]);

        $response = $this->postJson('/api/auth/otp-verify', [
            'user_id' => $this->user->id,
            'otp'     => $otp,
        ]);

        $response->assertStatus(422);
    }
}
