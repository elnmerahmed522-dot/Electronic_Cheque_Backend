<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use App\Models\ElectronicCheque;

class ChequeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public $cheque;
    public $action;
    public $customMessage;

    /**
     * Create a new notification instance.
     */
    public function __construct(ElectronicCheque $cheque, string $action, ?string $customMessage = null)
    {
        $this->cheque = $cheque;
        $this->action = $action;
        $this->customMessage = $customMessage;
    }

    /**
     * Get the notification's delivery channels.
     * Send email for 'created' and 'approved' actions to the receiver only.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $isReceiver = ($notifiable->id === $this->cheque->receiver_id);

        // Send email to the registered receiver when cheque is created or approved
        if ($isReceiver && in_array($this->action, ['created', 'approved'])) {
            return ['database', 'mail'];
        }

        return ['database'];
    }

    /**
     * Build the email notification for a registered receiver.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $cheque     = $this->cheque;
        $displayId  = '#CHQ-' . str_pad($cheque->id, 4, '0', STR_PAD_LEFT);
        $issuerName = $cheque->issuer->full_name ?? 'FortressPay User';
        $amount     = number_format((float) $cheque->amount, 2);
        $currency   = $cheque->currency ?? 'USD';
        $frontendUrl = config('app.frontend_url', 'http://localhost:3000');

        if ($this->action === 'created') {
            $subject = "💸 You received an Electronic Cheque — {$displayId}";
            $headline = 'You have received an Electronic Cheque!';
            $bodyText = "{$issuerName} has issued you a secure electronic cheque. To cash it, please visit any FortressPay Bank branch and ask the Bank Teller to scan your cheque QR code.";
        } else {
            $subject = "✅ Your Cheque {$displayId} has been Approved";
            $headline = 'Your Cheque is Bank-Approved & Ready!';
            $bodyText = "The bank has officially approved cheque {$displayId} issued to you by {$issuerName}. You can now visit any branch and ask the Bank Teller to scan and cash it.";
        }

        return (new MailMessage)
            ->subject($subject)
            ->view('emails.cheque-received', [
                'headline'   => $headline,
                'bodyText'   => $bodyText,
                'displayId'  => $displayId,
                'issuerName' => $issuerName,
                'amount'     => $amount,
                'currency'   => $currency,
                'frontendUrl'=> $frontendUrl,
            ]);
    }

    /**
     * Get the array representation of the notification.
     */
    public function toArray(object $notifiable): array
    {
        $message = $this->customMessage ?: $this->getDefaultMessage($notifiable);

        return [
            'cheque_id' => $this->cheque->id,
            'action'    => $this->action,
            'amount'    => $this->cheque->amount,
            'message'   => $message,
        ];
    }

    /**
     * Generate a default message based on the action and the recipient.
     */
    protected function getDefaultMessage(object $notifiable): string
    {
        $isIssuer = ($notifiable->id === $this->cheque->issuer_id);

        switch ($this->action) {
            case 'created':
                return "A new cheque #{$this->cheque->id} for {$this->cheque->amount} has been issued to you.";
            case 'approved':
                return $isIssuer
                    ? "Your cheque #{$this->cheque->id} has been approved by the bank."
                    : "Cheque #{$this->cheque->id} issued to you has been approved and is ready.";
            case 'rejected':
                return "Your cheque #{$this->cheque->id} was rejected by the bank.";
            case 'cashed':
                return $isIssuer
                    ? "Funds for cheque #{$this->cheque->id} have been deducted as the receiver cashed it."
                    : "You have successfully cashed cheque #{$this->cheque->id} for {$this->cheque->amount}.";
            case 'cancelled':
                return "Cheque #{$this->cheque->id} issued to you has been cancelled by the issuer.";
            default:
                return "Cheque #{$this->cheque->id} status updated.";
        }
    }
}

