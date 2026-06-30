<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OtpMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public $otp;
    public $userName;
    public $actionName;
    public $expiryMinutes;

    /**
     * Create a new message instance.
     */
    public function __construct(string $otp, string $userName, string $actionName, int $expiryMinutes = 2)
    {
        $this->otp = $otp;
        $this->userName = $userName;
        $this->actionName = $actionName;
        $this->expiryMinutes = $expiryMinutes;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[FortressPay] Your OTP Code for {$this->actionName}",
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            htmlString: "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; background: #0b0f19; color: #f8fafc; padding: 40px 30px; border-radius: 16px; border: 1px solid rgba(255,255,255,0.05); text-align: center;'>
                <div style='display: inline-block; padding: 12px; background: rgba(52, 211, 153, 0.1); border-radius: 12px; margin-bottom: 24px;'>
                    <span style='font-size: 32px; color: #34d399;'>🛡️</span>
                </div>
                <h2 style='margin: 0 0 10px 0; color: #34d399; font-size: 24px; font-weight: 800;'>FortressPay Security Verification</h2>
                <p style='color: #94a3b8; font-size: 16px; margin-bottom: 30px;'>Hello {$this->userName},</p>
                <p style='color: #cbd5e1; font-size: 14px; line-height: 1.6;'>You requested a verification code to complete the following action:<br><strong style='color: #f8fafc;'>{$this->actionName}</strong></p>
                
                <div style='background: #1e293b; padding: 24px; border-radius: 12px; margin: 30px 0; border: 1px solid rgba(255,255,255,0.05);'>
                    <p style='margin: 0 0 10px 0; color: #94a3b8; font-size: 12px; text-transform: uppercase; letter-spacing: 0.1em;'>One-Time Password (OTP)</p>
                    <h1 style='margin: 0; font-size: 42px; font-family: monospace; letter-spacing: 0.25em; color: #34d399; font-weight: bold;'>{$this->otp}</h1>
                </div>
                
                <p style='color: #e2e8f0; font-size: 13px;'>This code is valid for <strong style='color: #34d399;'>{$this->expiryMinutes} minutes</strong>.</p>
                <p style='color: #ef4444; font-size: 12px; margin-top: 10px;'>If you did not request this verification code, please secure your account immediately.</p>
                <hr style='border: 0; border-top: 1px solid rgba(255,255,255,0.05); margin: 30px 0;'>
                <p style='font-size: 11px; color: #64748b; margin: 0;'>FortressPay Digital Cheque System. All rights reserved.</p>
            </div>
            ",
        );
    }

    /**
     * Get the attachments for the message.
     */
    public function attachments(): array
    {
        return [];
    }
}
