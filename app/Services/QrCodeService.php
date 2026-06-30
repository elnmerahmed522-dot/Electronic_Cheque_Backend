<?php

namespace App\Services;

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Common\Version;
use chillerlan\QRCode\Data\QRMatrix;
use chillerlan\QRCode\Output\QRMarkupSVG;

class QrCodeService
{
    /**
     * Generate a QR code image as a Base64-encoded data URI.
     *
     * The QR code encodes the cheque's unique token + digital signature
     * so the Teller can scan and validate it cryptographically.
     *
     * @param  string  $qrToken        The unique hash stored in electronic_cheques.qr_code
     * @param  string  $digitalSig     The RSA digital signature for integrity proof
     * @return string                  Base64 data URI: "data:image/svg+xml;base64,..."
     */
    public function generate(string $qrToken, string $digitalSig): string
    {
        // Payload encoded inside the QR: token + short signature fingerprint
        // We only embed the token (lookup key) to keep QR data small and scannable.
        // The full signature stays server-side for verification.
        $payload = json_encode([
            'token' => $qrToken,
            'sig'   => substr(hash('sha256', $digitalSig), 0, 16), // 16-char fingerprint
        ]);

        $options = new QROptions([
            'version'         => Version::AUTO,        // QR version (auto grows if needed)
            'outputInterface' => QRMarkupSVG::class,
            'eccLevel'        => EccLevel::H, // High error correction (30%) - more robust
            'scale'           => 10,       // Pixel scale per module → 10px per cell
            'outputBase64'    => true,     // Return base64 string
            'quietzoneSize'   => 2,        // White border modules
            // Styling
            'moduleValues'    => [
                // Light modules
                QRMatrix::M_NULL             => '#ffffff',
                QRMatrix::M_DARKMODULE_LIGHT => '#ffffff',
                QRMatrix::M_DATA             => '#ffffff',
                QRMatrix::M_FINDER           => '#ffffff',
                QRMatrix::M_SEPARATOR        => '#ffffff',
                QRMatrix::M_ALIGNMENT        => '#ffffff',
                QRMatrix::M_TIMING           => '#ffffff',
                QRMatrix::M_FORMAT           => '#ffffff',
                QRMatrix::M_VERSION          => '#ffffff',
                QRMatrix::M_QUIETZONE        => '#ffffff',
                QRMatrix::M_LOGO             => '#ffffff',
                QRMatrix::M_FINDER_DOT_LIGHT => '#ffffff',
                // Dark modules (the actual QR data cells)
                QRMatrix::M_DARKMODULE       => '#001a44',  // Deep bank blue
                QRMatrix::M_DATA_DARK        => '#001a44',
                QRMatrix::M_FINDER_DARK      => '#001a44',
                QRMatrix::M_SEPARATOR_DARK   => '#001a44',
                QRMatrix::M_ALIGNMENT_DARK   => '#001a44',
                QRMatrix::M_TIMING_DARK      => '#001a44',
                QRMatrix::M_FORMAT_DARK      => '#001a44',
                QRMatrix::M_VERSION_DARK     => '#001a44',
                QRMatrix::M_QUIETZONE_DARK   => '#001a44',
                QRMatrix::M_LOGO_DARK        => '#001a44',
                QRMatrix::M_FINDER_DOT       => '#001a44',
            ],
        ]);

        $qrCode = new QRCode($options);

        // Returns: "data:image/png;base64,iVBORw0KGgo..."
        return $qrCode->render($payload);
    }

    /**
     * Generate a short-lived Dynamic QR token string (DYN-...) for the guest portal.
     * The actual cache entry (token → cheque_id) is managed by the calling controller.
     *
     * @param  int  $chequeId
     * @return string  e.g. "DYN-A3F9B2C1D4E5F678"
     */
    public function generateDynamicToken(int $chequeId): string
    {
        return 'DYN-' . strtoupper(substr(
            hash('sha256', $chequeId . microtime() . config('app.key')),
            0, 16
        ));
    }
}
