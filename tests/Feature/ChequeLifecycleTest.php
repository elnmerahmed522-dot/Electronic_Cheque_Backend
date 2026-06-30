<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\ElectronicCheque;
use App\Models\Setting;
use App\Models\User;
use App\Services\ChequeService;
use App\Services\SignatureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * ChequeLifecycleTest — Tests the full cheque lifecycle via ChequeService.
 *
 * Covers:
 * - Issuing a cheque holds funds correctly
 * - Cannot issue cheque with insufficient balance
 * - Cannot issue to self
 * - Admin approval changes status to 'approved'
 * - Admin rejection releases held funds to issuer
 * - Cashing a cheque transfers held balance to receiver
 * - Cannot cash an expired cheque
 * - Cancellation releases funds back to issuer
 */
class ChequeLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected User $issuer;
    protected User $receiver;
    protected User $admin;
    protected BankAccount $issuerAccount;
    protected ChequeService $chequeService;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Notification::fake();

        Setting::create(['otp_expiry_seconds' => 120]);

        $this->issuer   = User::factory()->create(['role' => 'customer', 'password' => Hash::make('pw')]);
        $this->receiver = User::factory()->create(['role' => 'customer', 'password' => Hash::make('pw')]);
        $this->admin    = User::factory()->create(['role' => 'bank_admin',  'password' => Hash::make('pw')]);

        $this->issuerAccount = BankAccount::factory()->create([
            'user_id'      => $this->issuer->id,
            'balance'      => 5000.00,
            'held_balance' => 0,
        ]);

        $this->chequeService = app(ChequeService::class);
    }

    // -----------------------------------------------------------------------
    // Issuance
    // -----------------------------------------------------------------------

    /** @test */
    public function issuing_a_cheque_holds_funds_in_issuer_account(): void
    {
        $this->chequeService->create($this->issuer, [
            'receiver_id' => $this->receiver->id,
            'amount'      => 1000.00,
            'currency'    => 'USD',
            'issue_date'  => now()->toDateString(),
        ]);

        $this->issuerAccount->refresh();

        $this->assertEquals(4000.00, (float) $this->issuerAccount->balance);
        $this->assertEquals(1000.00, (float) $this->issuerAccount->held_balance);
    }

    /** @test */
    public function issuing_a_cheque_creates_qr_code_image(): void
    {
        $cheque = $this->chequeService->create($this->issuer, [
            'receiver_id' => $this->receiver->id,
            'amount'      => 500.00,
            'currency'    => 'USD',
            'issue_date'  => now()->toDateString(),
        ]);

        // qr_code_image should be a Base64 data URI SVG
        $this->assertNotNull($cheque->qr_code_image);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $cheque->qr_code_image);
    }

    /** @test */
    public function cannot_issue_cheque_with_insufficient_balance(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);

        $this->chequeService->create($this->issuer, [
            'receiver_id' => $this->receiver->id,
            'amount'      => 99999.00, // Way more than the 5000 balance
            'currency'    => 'USD',
            'issue_date'  => now()->toDateString(),
        ]);
    }

    /** @test */
    public function cannot_issue_cheque_to_self(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);

        $this->chequeService->create($this->issuer, [
            'receiver_id' => $this->issuer->id, // Self
            'amount'      => 100.00,
            'currency'    => 'USD',
            'issue_date'  => now()->toDateString(),
        ]);
    }

    // -----------------------------------------------------------------------
    // Approval & Rejection
    // -----------------------------------------------------------------------

    /** @test */
    public function admin_can_approve_a_pending_cheque(): void
    {
        $cheque = $this->chequeService->create($this->issuer, [
            'receiver_id' => $this->receiver->id,
            'amount'      => 200.00,
            'currency'    => 'USD',
            'issue_date'  => now()->toDateString(),
        ]);
        $cheque->update(['status' => 'pending']);

        $this->chequeService->approve($cheque, $this->admin, 'All good');

        $this->assertEquals('approved', $cheque->fresh()->status);
    }

    /** @test */
    public function admin_rejection_releases_held_funds_to_issuer(): void
    {
        $cheque = $this->chequeService->create($this->issuer, [
            'receiver_id' => $this->receiver->id,
            'amount'      => 300.00,
            'currency'    => 'USD',
            'issue_date'  => now()->toDateString(),
        ]);
        $cheque->update(['status' => 'pending']);

        $balanceBefore = (float) $this->issuerAccount->fresh()->balance;

        $this->chequeService->reject($cheque, $this->admin, 'Suspicious activity');

        $this->issuerAccount->refresh();

        $this->assertEquals('rejected', $cheque->fresh()->status);
        $this->assertEquals(0.00, (float) $this->issuerAccount->held_balance);
        $this->assertEquals($balanceBefore + 300.00, (float) $this->issuerAccount->balance);
    }

    // -----------------------------------------------------------------------
    // Cashing
    // -----------------------------------------------------------------------

    /** @test */
    public function cashing_a_cheque_transfers_funds_to_receiver(): void
    {
        $cheque = $this->chequeService->create($this->issuer, [
            'receiver_id' => $this->receiver->id,
            'amount'      => 500.00,
            'currency'    => 'USD',
            'issue_date'  => now()->toDateString(),
        ]);
        $cheque->update(['status' => 'approved']);

        $this->chequeService->cash($cheque, $this->receiver);

        $this->assertEquals('cashed', $cheque->fresh()->status);
        $this->assertEquals(0.00, (float) $this->issuerAccount->fresh()->held_balance);

        $receiverAccount = BankAccount::where('user_id', $this->receiver->id)->first();
        $this->assertEquals(500.00, (float) $receiverAccount->balance);
    }

    /** @test */
    public function cannot_cash_an_expired_cheque(): void
    {
        $cheque = $this->chequeService->create($this->issuer, [
            'receiver_id' => $this->receiver->id,
            'amount'      => 100.00,
            'currency'    => 'USD',
            'issue_date'  => now()->toDateString(),
        ]);
        // Force expiry date to the past
        $cheque->update(['status' => 'approved', 'expiry_date' => now()->subDay()]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessageMatches('/expired/i');

        $this->chequeService->cash($cheque->fresh(), $this->receiver);
    }

    // -----------------------------------------------------------------------
    // Cancellation
    // -----------------------------------------------------------------------

    /** @test */
    public function issuer_can_cancel_a_pending_cheque_and_funds_are_returned(): void
    {
        $cheque = $this->chequeService->create($this->issuer, [
            'receiver_id' => $this->receiver->id,
            'amount'      => 400.00,
            'currency'    => 'USD',
            'issue_date'  => now()->toDateString(),
        ]);
        $cheque->update(['status' => 'pending']);

        $this->chequeService->cancel($cheque, $this->issuer);

        $this->issuerAccount->refresh();
        $this->assertEquals('cancelled', $cheque->fresh()->status);
        $this->assertEquals(0.00, (float) $this->issuerAccount->held_balance);
        $this->assertEquals(5000.00, (float) $this->issuerAccount->balance);
    }

    /** @test */
    public function cannot_cancel_a_cashed_cheque(): void
    {
        $cheque = $this->chequeService->create($this->issuer, [
            'receiver_id' => $this->receiver->id,
            'amount'      => 100.00,
            'currency'    => 'USD',
            'issue_date'  => now()->toDateString(),
        ]);
        $cheque->update(['status' => 'cashed', 'held_balance' => 0]);

        $this->expectException(\Exception::class);

        $this->chequeService->cancel($cheque->fresh(), $this->issuer);
    }
}
