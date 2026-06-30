<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class GuestChequeNotification extends Mailable
{
    use Queueable, SerializesModels;

    public $issuerName;
    public $amount;
    public $currency;
    public $guestLink;

    /**
     * Create a new message instance.
     */
    public function __construct($issuerName, $amount, $currency, $guestLink)
    {
        $this->issuerName = $issuerName;
        $this->amount = $amount;
        $this->currency = $currency;
        $this->guestLink = $guestLink;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'You have received an Electronic Cheque via Fortress Pay',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            htmlString: "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; background: #0f172a; color: #fff; padding: 30px; border-radius: 12px;'>
                <h2 style='color: #34d399;'>Fortress Pay - Electronic Cheque</h2>
                <p>Hello,</p>
                <p>You have received a highly secure electronic cheque from <strong>{$this->issuerName}</strong>.</p>
                <div style='background: #1e293b; padding: 20px; border-radius: 8px; margin: 20px 0;'>
                    <p style='margin: 0; color: #94a3b8; font-size: 12px; text-transform: uppercase;'>Amount</p>
                    <h3 style='margin: 5px 0 0 0; font-size: 24px; color: #34d399;'>{$this->currency} " . number_format($this->amount, 2) . "</h3>
                </div>
                <p>To view your cheque and generate the time-limited QR Code for cashing at the bank, please click the secure link below. You will need the 4-digit Security PIN provided to you by the issuer.</p>
                <a href='{$this->guestLink}' style='display: inline-block; padding: 12px 24px; background: #10b981; color: #000; font-weight: bold; text-decoration: none; border-radius: 8px; margin-top: 10px;'>Claim Cheque</a>
                <p style='margin-top: 30px; font-size: 11px; color: #64748b;'>This link will expire in 7 days for security reasons. Do not share your PIN with anyone.</p>
            </div>
            ",
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}


