<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\ElectronicCheque;
use App\Models\BankAccount;
use App\Notifications\ChequeNotification;
use App\Services\ChequeService;
use App\Services\AuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    protected $chequeService;
    protected $issuer;
    protected $receiver;
    protected $admin;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->chequeService = app(ChequeService::class);
        
        $this->issuer = User::factory()->create(['role' => 'customer']);
        $this->receiver = User::factory()->create(['role' => 'customer']);
        $this->admin = User::factory()->create(['role' => 'bank_admin']);

        BankAccount::create(['user_id' => $this->issuer->id, 'account_number' => 'ISS-1', 'balance' => 1000]);
        BankAccount::create(['user_id' => $this->receiver->id, 'account_number' => 'REC-1', 'balance' => 0]);
    }

    public function test_notification_is_sent_on_cheque_creation()
    {
        Notification::fake();

        $this->chequeService->create($this->issuer, [
            'receiver_id' => $this->receiver->id,
            'amount' => 100,
            'issue_date' => now()->format('Y-m-d'),
        ]);

        Notification::assertSentTo($this->receiver, ChequeNotification::class, function ($notification) {
            return $notification->action === 'created';
        });
    }

    public function test_notifications_are_sent_on_cheque_approval()
    {
        Notification::fake();

        $cheque = ElectronicCheque::create([
            'issuer_id' => $this->issuer->id,
            'receiver_id' => $this->receiver->id,
            'amount' => 100,
            'status' => 'pending',
            'issue_date' => now(),
            'expiry_date' => now()->addMonths(6),
            'digital_signature' => 'test_sig'
        ]);

        $this->chequeService->approve($cheque, $this->admin);

        Notification::assertSentTo($this->issuer, ChequeNotification::class, function ($notification) {
            return $notification->action === 'approved';
        });

        Notification::assertSentTo($this->receiver, ChequeNotification::class, function ($notification) {
            return $notification->action === 'approved';
        });
    }

    public function test_notification_is_sent_on_cheque_rejection()
    {
        Notification::fake();

        $cheque = ElectronicCheque::create([
            'issuer_id' => $this->issuer->id,
            'receiver_id' => $this->receiver->id,
            'amount' => 100,
            'status' => 'pending',
            'issue_date' => now(),
            'expiry_date' => now()->addMonths(6),
            'digital_signature' => 'test_sig'
        ]);

        $this->chequeService->reject($cheque, $this->admin);

        Notification::assertSentTo($this->issuer, ChequeNotification::class, function ($notification) {
            return $notification->action === 'rejected';
        });
    }

    public function test_notifications_are_sent_on_cheque_cashing()
    {
        Notification::fake();

        $cheque = $this->chequeService->create($this->issuer, [
            'receiver_id' => $this->receiver->id,
            'amount' => 100,
            'currency' => 'USD',
            'issue_date' => now()->toDateString(),
        ]);
        $cheque->update(['status' => 'approved']);

        // Need held balance for cashing logic
        $this->issuer->bankAccounts()->first()->update(['held_balance' => 100]);

        $this->chequeService->cash($cheque, $this->receiver);

        Notification::assertSentTo($this->issuer, ChequeNotification::class, function ($notification) {
            return $notification->action === 'cashed';
        });

        Notification::assertSentTo($this->receiver, ChequeNotification::class, function ($notification) {
            return $notification->action === 'cashed';
        });
    }

    public function test_notification_is_sent_on_cheque_cancellation()
    {
        Notification::fake();

        $cheque = ElectronicCheque::create([
            'issuer_id' => $this->issuer->id,
            'receiver_id' => $this->receiver->id,
            'amount' => 100,
            'status' => 'pending',
            'issue_date' => now(),
            'expiry_date' => now()->addMonths(6),
            'digital_signature' => 'test_sig'
        ]);

        $this->chequeService->cancel($cheque, $this->issuer);

        Notification::assertSentTo($this->receiver, ChequeNotification::class, function ($notification) {
            return $notification->action === 'cancelled';
        });
    }
}
