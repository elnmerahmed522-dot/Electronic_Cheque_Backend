<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FortressPay — Electronic Cheque</title>
</head>
<body style="margin:0; padding:0; background-color:#0b0f19; font-family: Arial, sans-serif;">
    <table width="100%" cellpadding="0" cellspacing="0" style="background-color:#0b0f19; padding: 40px 20px;">
        <tr>
            <td align="center">
                <table width="600" cellpadding="0" cellspacing="0" style="max-width:600px; width:100%; background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); border-radius: 20px; border: 1px solid rgba(52,211,153,0.2); overflow:hidden;">

                    <!-- Header -->
                    <tr>
                        <td style="background: linear-gradient(135deg, #064e3b, #065f46); padding: 30px 40px; text-align:center;">
                            <div style="display:inline-block; background:rgba(255,255,255,0.1); border-radius:50%; width:60px; height:60px; line-height:60px; font-size:28px; margin-bottom:12px;">🏦</div>
                            <h1 style="margin:0; color:#ffffff; font-size:22px; font-weight:800; letter-spacing:0.05em;">FortressPay</h1>
                            <p style="margin:4px 0 0 0; color:rgba(255,255,255,0.7); font-size:12px; text-transform:uppercase; letter-spacing:0.1em;">Electronic Cheque System</p>
                        </td>
                    </tr>

                    <!-- Body -->
                    <tr>
                        <td style="padding: 40px;">

                            <!-- Headline -->
                            <h2 style="margin: 0 0 16px 0; color: #34d399; font-size: 22px; font-weight: 700;">
                                {{ $headline }}
                            </h2>

                            <p style="color: #94a3b8; font-size: 15px; line-height: 1.7; margin: 0 0 30px 0;">
                                {{ $bodyText }}
                            </p>

                            <!-- Cheque Details Card -->
                            <table width="100%" cellpadding="0" cellspacing="0" style="background: rgba(255,255,255,0.04); border: 1px solid rgba(52,211,153,0.15); border-radius: 12px; margin-bottom: 30px;">
                                <tr>
                                    <td style="padding: 24px 28px;">
                                        <p style="margin: 0 0 4px 0; color: #64748b; font-size: 11px; text-transform:uppercase; letter-spacing:0.08em;">Cheque Reference</p>
                                        <p style="margin: 0 0 20px 0; color: #f1f5f9; font-size: 18px; font-weight: 800; font-family: monospace; letter-spacing: 0.1em;">{{ $displayId }}</p>

                                        <table width="100%" cellpadding="0" cellspacing="0">
                                            <tr>
                                                <td width="50%" style="padding-bottom:16px;">
                                                    <p style="margin:0 0 2px 0; color:#64748b; font-size:11px; text-transform:uppercase;">Amount</p>
                                                    <p style="margin:0; color:#34d399; font-size:24px; font-weight:800;">{{ $currency }} {{ $amount }}</p>
                                                </td>
                                                <td width="50%" style="padding-bottom:16px;">
                                                    <p style="margin:0 0 2px 0; color:#64748b; font-size:11px; text-transform:uppercase;">Issued By</p>
                                                    <p style="margin:0; color:#f1f5f9; font-size:15px; font-weight:600;">{{ $issuerName }}</p>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            </table>

                            <!-- Steps to Cash -->
                            <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom: 30px;">
                                <tr>
                                    <td>
                                        <p style="margin: 0 0 16px 0; color: #f1f5f9; font-size: 14px; font-weight: 700; text-transform:uppercase; letter-spacing:0.05em;">How to Cash Your Cheque</p>

                                        <!-- Step 1 -->
                                        <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:12px;">
                                            <tr>
                                                <td width="40" valign="top">
                                                    <div style="width:32px; height:32px; background:rgba(52,211,153,0.15); border-radius:50%; text-align:center; line-height:32px; color:#34d399; font-weight:800; font-size:14px;">1</div>
                                                </td>
                                                <td style="padding-left:12px;">
                                                    <p style="margin:4px 0 0 0; color:#cbd5e1; font-size:13px; line-height:1.5;">Log in to your FortressPay account and go to <strong style="color:#f8fafc;">Received Cheques</strong> to view the cheque details and QR Code.</p>
                                                </td>
                                            </tr>
                                        </table>

                                        <!-- Step 2 -->
                                        <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:12px;">
                                            <tr>
                                                <td width="40" valign="top">
                                                    <div style="width:32px; height:32px; background:rgba(52,211,153,0.15); border-radius:50%; text-align:center; line-height:32px; color:#34d399; font-weight:800; font-size:14px;">2</div>
                                                </td>
                                                <td style="padding-left:12px;">
                                                    <p style="margin:4px 0 0 0; color:#cbd5e1; font-size:13px; line-height:1.5;">Visit any <strong style="color:#f8fafc;">FortressPay Bank Branch</strong> with a valid government-issued ID.</p>
                                                </td>
                                            </tr>
                                        </table>

                                        <!-- Step 3 -->
                                        <table width="100%" cellpadding="0" cellspacing="0">
                                            <tr>
                                                <td width="40" valign="top">
                                                    <div style="width:32px; height:32px; background:rgba(52,211,153,0.15); border-radius:50%; text-align:center; line-height:32px; color:#34d399; font-weight:800; font-size:14px;">3</div>
                                                </td>
                                                <td style="padding-left:12px;">
                                                    <p style="margin:4px 0 0 0; color:#cbd5e1; font-size:13px; line-height:1.5;">Ask the <strong style="color:#f8fafc;">Bank Teller</strong> to scan your cheque QR Code using the FortressPay Scanner system. Funds will be transferred instantly.</p>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            </table>

                            <!-- CTA Button -->
                            <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom: 30px;">
                                <tr>
                                    <td align="center">
                                        <a href="{{ $frontendUrl }}/received-cheques"
                                           style="display:inline-block; background: linear-gradient(135deg, #10b981, #059669); color:#ffffff; text-decoration:none; padding:14px 36px; border-radius:10px; font-size:14px; font-weight:700; letter-spacing:0.03em;">
                                            View My Cheques →
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            <!-- Security Note -->
                            <table width="100%" cellpadding="0" cellspacing="0" style="background:rgba(239,68,68,0.08); border:1px solid rgba(239,68,68,0.2); border-radius:10px;">
                                <tr>
                                    <td style="padding: 16px 20px;">
                                        <p style="margin:0; color:#fca5a5; font-size:12px; line-height:1.6;">
                                            🔒 <strong>Security Notice:</strong> FortressPay will never ask for your password or OTP via email. If you did not expect this cheque, please contact support immediately.
                                        </p>
                                    </td>
                                </tr>
                            </table>

                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="padding: 20px 40px 30px; text-align:center; border-top: 1px solid rgba(255,255,255,0.05);">
                            <p style="margin:0; color:#475569; font-size:11px; line-height:1.6;">
                                © {{ date('Y') }} FortressPay — Electronic Cheque System. All rights reserved.<br>
                                This is an automated notification. Please do not reply to this email.
                            </p>
                        </td>
                    </tr>

                </table>
            </td>
        </tr>
    </table>
</body>
</html>
