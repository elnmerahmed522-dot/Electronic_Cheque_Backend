<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\ElectronicCheque;
use App\Models\Setting;
use App\Models\User;
use App\Services\SignatureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * SignatureVerificationTest — Tests RSA digital signature security.
 *
 * Covers:
 * - Signing a payload produces a non-empty signature string
 * - Verifying the original payload against its signature returns true
 * - Mutating any field in the payload makes verification fail (tamper detection)
 * - Completely wrong signature string is rejected
 * - Empty/null signature is gracefully handled
 */
class SignatureVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected SignatureService $signatureService;

    protected array $validPayload = [
        'issuer_id'     => 1,
        'receiver_id'   => 2,
        'payee_name'    => null,
        'payee_account' => null,
        'amount'        => 1500.00,
        'currency'      => 'USD',
        'issue_date'    => '2026-06-01',
        'maturity_date' => null,
        'expiry_date'   => '2026-12-01',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Notification::fake();

        Setting::create(['otp_expiry_seconds' => 120]);

        $this->signatureService = app(SignatureService::class);
    }

    // -----------------------------------------------------------------------
    // Signing
    // -----------------------------------------------------------------------

    /** @test */
    public function signing_a_payload_returns_a_non_empty_string(): void
    {
        $signature = $this->signatureService->sign($this->validPayload);

        $this->assertNotEmpty($signature);
        $this->assertIsString($signature);
    }

    /** @test */
    public function two_identical_payloads_produce_the_same_signature(): void
    {
        $sig1 = $this->signatureService->sign($this->validPayload);
        $sig2 = $this->signatureService->sign($this->validPayload);

        $this->assertEquals($sig1, $sig2);
    }

    // -----------------------------------------------------------------------
    // Verification — Happy Path
    // -----------------------------------------------------------------------

    /** @test */
    public function verifying_original_payload_against_its_signature_returns_true(): void
    {
        $signature = $this->signatureService->sign($this->validPayload);

        $this->assertTrue(
            $this->signatureService->verify($this->validPayload, $signature)
        );
    }

    // -----------------------------------------------------------------------
    // Verification — Tamper Detection (Security Critical)
    // -----------------------------------------------------------------------

    /** @test */
    public function mutating_amount_in_payload_fails_verification(): void
    {
        $signature = $this->signatureService->sign($this->validPayload);

        $tamperedPayload           = $this->validPayload;
        $tamperedPayload['amount'] = 9999999.00; // TAMPERED!

        $this->assertFalse(
            $this->signatureService->verify($tamperedPayload, $signature)
        );
    }

    /** @test */
    public function mutating_issuer_id_in_payload_fails_verification(): void
    {
        $signature = $this->signatureService->sign($this->validPayload);

        $tamperedPayload              = $this->validPayload;
        $tamperedPayload['issuer_id'] = 999; // TAMPERED!

        $this->assertFalse(
            $this->signatureService->verify($tamperedPayload, $signature)
        );
    }

    /** @test */
    public function mutating_receiver_id_in_payload_fails_verification(): void
    {
        $signature = $this->signatureService->sign($this->validPayload);

        $tamperedPayload                = $this->validPayload;
        $tamperedPayload['receiver_id'] = 999; // TAMPERED!

        $this->assertFalse(
            $this->signatureService->verify($tamperedPayload, $signature)
        );
    }

    /** @test */
    public function mutating_currency_in_payload_fails_verification(): void
    {
        $signature = $this->signatureService->sign($this->validPayload);

        $tamperedPayload             = $this->validPayload;
        $tamperedPayload['currency'] = 'EGP'; // TAMPERED!

        $this->assertFalse(
            $this->signatureService->verify($tamperedPayload, $signature)
        );
    }

    /** @test */
    public function mutating_expiry_date_in_payload_fails_verification(): void
    {
        $signature = $this->signatureService->sign($this->validPayload);

        $tamperedPayload                = $this->validPayload;
        $tamperedPayload['expiry_date'] = '2030-01-01'; // TAMPERED — extended expiry!

        $this->assertFalse(
            $this->signatureService->verify($tamperedPayload, $signature)
        );
    }

    // -----------------------------------------------------------------------
    // Edge Cases
    // -----------------------------------------------------------------------

    /** @test */
    public function completely_wrong_signature_string_is_rejected(): void
    {
        $this->assertFalse(
            $this->signatureService->verify($this->validPayload, 'invalid-garbage-signature-string')
        );
    }

    /** @test */
    public function empty_signature_string_is_rejected(): void
    {
        $this->assertFalse(
            $this->signatureService->verify($this->validPayload, '')
        );
    }
}
