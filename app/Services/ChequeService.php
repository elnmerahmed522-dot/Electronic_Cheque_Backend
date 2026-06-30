<?php

namespace App\Services;

use App\Models\ElectronicCheque;
use App\Models\User;
use App\Models\Transaction;
use App\Models\BankAccount;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;
use App\Notifications\ChequeNotification;
use Illuminate\Support\Facades\Notification;


class ChequeService
{
    protected $auditService;
    protected $signatureService;
    protected $qrCodeService;

    public function __construct(
        AuditService $auditService,
        SignatureService $signatureService,
        QrCodeService $qrCodeService
    ) {
        $this->auditService     = $auditService;
        $this->signatureService = $signatureService;
        $this->qrCodeService    = $qrCodeService;
    }

    /**
     * Create a new cheque and hold funds.
     *
     * Security measures applied:
     * - lockForUpdate() prevents race conditions on balance
     * - Self-issuance validation
     * - RSA digital signature for tamper detection
     */
    public function create(User $issuer, array $data): ElectronicCheque
    {
        return DB::transaction(function () use ($issuer, $data) {
            // 0. Prevent self-issuance if receiver is an internal user
            if (isset($data['receiver_id']) && $issuer->id == $data['receiver_id']) {
                throw ValidationException::withMessages([
                    'receiver_id' => 'You cannot issue a cheque to yourself.',
                ]);
            }

            // 1. Lock the account row
            $account = $issuer->bankAccounts()->lockForUpdate()->firstOrFail();
            $amount = $data['amount'];

            // 2. Balance Check
            if ($account->balance < $amount) {
                throw ValidationException::withMessages(['amount' => 'Insufficient funds.']);
            }

            // 3. Hold Funds
            $account->decrement('balance', $amount);
            $account->increment('held_balance', $amount);

            // 4. Compute expiry date (6 months from issue date)
            $issueDate = $data['issue_date'] ?? Carbon::now()->toDateString();
            $expiryDate = Carbon::parse($issueDate)->addMonths(6);

            // 5. Build signature payload and sign with RSA
            $signaturePayload = [
                'issuer_id'      => $issuer->id,
                'receiver_id'    => $data['receiver_id'] ?? null,
                'payee_name'     => $data['payee_name'] ?? null,
                'payee_account'  => $data['payee_account'] ?? null,
                'amount'         => $amount,
                'currency'       => $data['currency'] ?? 'USD',
                'issue_date'     => $issueDate,
                'maturity_date'  => $data['maturity_date'] ?? null,
                'expiry_date'    => $expiryDate->toDateString(),
            ];

            $digitalSignature = $this->signatureService->sign($signaturePayload);

            // 6. Generate unique QR token (SHA-256 lookup key stored in DB)
            $qrToken = hash('sha256', $issuer->id . ($data['receiver_id'] ?? $data['payee_name'] ?? 'guest') . $amount . microtime(true) . config('app.key'));

            // 7. Generate Base64 QR Code Image using the token + sig fingerprint
            $qrCodeImage = $this->qrCodeService->generate($qrToken, $digitalSignature);

            // 8. Create Cheque — store both the scannable token AND the image
            $cheque = ElectronicCheque::create([
                'issuer_id'         => $issuer->id,
                'receiver_id'       => $data['receiver_id'] ?? null,
                'payee_name'        => $data['payee_name'] ?? null,
                'payee_email'       => $data['payee_email'] ?? null,
                'guest_pin_hash'    => $data['guest_pin_hash'] ?? null,
                'guest_token'       => $data['guest_token'] ?? null,
                'guest_token_expires_at' => $data['guest_token_expires_at'] ?? null,
                'payee_account'     => $data['payee_account'] ?? null,
                'amount'            => $amount,
                'currency'          => $data['currency'] ?? 'USD',
                'status'            => 'pending',
                'issue_date'        => $issueDate,
                'maturity_date'     => $data['maturity_date'] ?? null,
                'expiry_date'       => $expiryDate,
                'memo'              => $data['memo'] ?? null,
                'digital_signature' => $digitalSignature,
                'qr_code'           => $qrToken,         // Lookup key for scanner
                'qr_code_image'     => $qrCodeImage,     // Base64 PNG for display
            ]);

            $this->auditService->log($issuer, 'cheque.created', [
                'cheque_id'   => $cheque->id,
                'amount'      => $amount,
                'currency'    => $cheque->currency,
                'receiver_id' => $data['receiver_id'] ?? null,
                'payee_name'  => $data['payee_name'] ?? null,
            ]);

            // Notify Receiver (if internal)
            if ($cheque->receiver) {
                $cheque->receiver->notify(new ChequeNotification($cheque, 'created'));
            }

            return $cheque;
        });
    }

    /**
     * Admin approves a cheque.
     */
    public function approve(ElectronicCheque $cheque, User $admin, ?string $notes = null): void
    {
        if (!in_array($cheque->status, ['pending', 'sent'])) {
            throw new \Exception('Cheque is not pending or sent.');
        }

        DB::transaction(function () use ($cheque, $admin, $notes) {
            // Lock the cheque row to prevent concurrent approval/rejection
            $cheque = ElectronicCheque::where('id', $cheque->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Re-check status after acquiring lock
            if (!in_array($cheque->status, ['pending', 'sent'])) {
                throw new \Exception('Cheque is no longer pending or sent.');
            }

            $cheque->update(['status' => 'approved']);

            $cheque->approval()->create([
                'admin_id' => $admin->id,
                'approval_status' => 'approved',
                'notes' => $notes,
                'approval_date' => Carbon::now(),
            ]);

            $this->auditService->log($admin, 'cheque.approved', ['cheque_id' => $cheque->id]);

            // Notify Issuer and Receiver
            $cheque->issuer->notify(new ChequeNotification($cheque, 'approved'));
            if ($cheque->receiver) {
                $cheque->receiver->notify(new ChequeNotification($cheque, 'approved'));
            }
        });

    }

    /**
     * Admin rejects a cheque (releases held funds).
     */
    public function reject(ElectronicCheque $cheque, User $admin, ?string $notes = null): void
    {
        if (!in_array($cheque->status, ['pending', 'sent'])) {
            throw new \Exception('Cheque is not pending or sent.');
        }

        DB::transaction(function () use ($cheque, $admin, $notes) {
            // 1. Lock cheque row
            $cheque = ElectronicCheque::where('id', $cheque->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Re-check status after acquiring lock
            if (!in_array($cheque->status, ['pending', 'sent'])) {
                throw new \Exception('Cheque is no longer pending or sent.');
            }

            // 2. Update Status
            $cheque->update(['status' => 'rejected']);

            // 3. Release Funds — lock the account first
            $account = $cheque->issuer->bankAccounts()->lockForUpdate()->first();
            if ($account) {
                $account->decrement('held_balance', $cheque->amount);
                $account->increment('balance', $cheque->amount);
            }

            // 4. Log Approval Rejection
            $cheque->approval()->create([
                'admin_id' => $admin->id,
                'approval_status' => 'rejected',
                'notes' => $notes,
                'approval_date' => Carbon::now(),
            ]);

            $this->auditService->log($admin, 'cheque.rejected', ['cheque_id' => $cheque->id]);

            // Notify Issuer
            $cheque->issuer->notify(new ChequeNotification($cheque, 'rejected'));
        });

    }

    /**
     * Receiver cashes the cheque (Transfer held funds to receiver).
     *
     * Security measures applied:
     * - lockForUpdate() on cheque, issuer account, and receiver account
     * - RSA signature verification to detect tampering
     * - Expiry date validation
     */
    public function cash(ElectronicCheque $cheque, ?User $receiver = null): void
    {
        DB::transaction(function () use ($cheque, $receiver) {
            // 1. Lock the cheque row to prevent double-cashing
            $cheque = ElectronicCheque::where('id', $cheque->id)
                ->lockForUpdate()
                ->firstOrFail();

            // 2. Status check
            if (!in_array($cheque->status, ['approved', 'sent', 'verified'])) {
                throw new \Exception('Cheque cannot be cashed in current status: ' . $cheque->status);
            }

            // 3. Expiry check
            if ($cheque->expiry_date->isPast()) {
                $cheque->update(['status' => 'expired']);
                throw new \Exception('This cheque has expired and cannot be cashed.');
            }

            // 4. Verify digital signature — MUST match the payload in create()
            if ($cheque->digital_signature) {
                $signaturePayload = [
                    'issuer_id'      => $cheque->issuer_id,
                    'receiver_id'    => $cheque->receiver_id,
                    'payee_name'     => $cheque->payee_name,
                    'payee_account'  => $cheque->payee_account,
                    'amount'         => (float) $cheque->amount,
                    'currency'       => $cheque->currency,
                    'issue_date'     => $cheque->issue_date->toDateString(),
                    'maturity_date'  => $cheque->maturity_date ? $cheque->maturity_date->toDateString() : null,
                    'expiry_date'    => $cheque->expiry_date->toDateString(),
                ];

                if (!$this->signatureService->verify($signaturePayload, $cheque->digital_signature)) {
                    $this->auditService->log($receiver ?? $cheque->issuer, 'cheque.tamper_detected', [
                        'cheque_id' => $cheque->id,
                        'severity'  => 'CRITICAL',
                    ]);
                    throw new \Exception('Cheque integrity verification failed. Possible tampering detected.');
                }
            }

            // 5. Lock issuer account and deduct held balance
            $issuerAccount = BankAccount::where('user_id', $cheque->issuer_id)
                ->lockForUpdate()
                ->firstOrFail();
            $issuerAccount->decrement('held_balance', $cheque->amount);

            // 6. Handle Beneficiary (Internal or External)
            if ($cheque->receiver_id && $receiver) {
                // Internal Transfer
                $receiverAccount = BankAccount::where('user_id', $receiver->id)
                    ->lockForUpdate()
                    ->first();

                if (!$receiverAccount) {
                    $receiverAccount = BankAccount::create([
                        'user_id' => $receiver->id,
                        'account_number' => 'ACC-' . str_pad(random_int(0, 9999999999), 10, '0', STR_PAD_LEFT),
                        'balance' => 0,
                        'held_balance' => 0,
                    ]);
                }
                $receiverAccount->increment('balance', $cheque->amount);
            } else {
                // External Payout (Cash withdrawal from bank)
                // Nothing to increment in system DB, but we log it as a cash withdrawal.
            }

            // 7. Update Cheque Status
            $cheque->update(['status' => 'cashed']);

            // 8. Create Transaction Record
            Transaction::create([
                'cheque_id' => $cheque->id,
                'amount' => $cheque->amount,
                'transaction_type' => 'cash', // Representing funds leaving the system
                'status' => 'completed',
                'transaction_date' => Carbon::now(),
            ]);

            $this->auditService->log($receiver ?? $cheque->issuer, 'cheque.cashed', [
                'cheque_id' => $cheque->id,
                'amount' => $cheque->amount,
                'type' => $cheque->receiver_id ? 'internal_transfer' : 'cash_payout'
            ]);

            // Notify Issuer
            $cheque->issuer->notify(new ChequeNotification($cheque, 'cashed'));
            
            // Notify Receiver (if internal)
            if ($cheque->receiver) {
                $cheque->receiver->notify(new ChequeNotification($cheque, 'cashed'));
            }
        });
    }

    /**
     * Cancel a cheque (release funds). Only if not yet cashed.
     */
    public function cancel(ElectronicCheque $cheque, User $user): void
    {
        // Only issuer or admin can cancel
        if ($user->id !== $cheque->issuer_id && !$user->isBankAdmin()) {
            throw new \Exception('Unauthorized to cancel this cheque.');
        }

        DB::transaction(function () use ($cheque, $user) {
            // 1. Lock the cheque row
            $cheque = ElectronicCheque::where('id', $cheque->id)
                ->lockForUpdate()
                ->firstOrFail();

            // 2. Status check (safe — row is locked)
            if (in_array($cheque->status, ['cashed', 'transferred', 'rejected', 'cancelled'])) {
                throw new \Exception('Cannot cancel a cheque that has already been processed.');
            }

            $cheque->update(['status' => 'cancelled']);

            // 3. Release Funds — lock the account first
            $account = $cheque->issuer->bankAccounts()->lockForUpdate()->first();
            $account->decrement('held_balance', $cheque->amount);
            $account->increment('balance', $cheque->amount);

            $this->auditService->log($user, 'cheque.cancelled', ['cheque_id' => $cheque->id]);

            // Notify Receiver
            $cheque->receiver->notify(new ChequeNotification($cheque, 'cancelled'));
        });

    }
}
