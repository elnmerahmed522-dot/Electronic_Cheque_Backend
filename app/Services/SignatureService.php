<?php

namespace App\Services;

use InvalidArgumentException;
use RuntimeException;
use Carbon\Carbon;

class SignatureService
{
    private string $privateKeyPath;
    private string $publicKeyPath;

    public function __construct()
    {
        $this->privateKeyPath = storage_path('app/keys/cheque_private.pem');
        $this->publicKeyPath  = storage_path('app/keys/cheque_public.pem');
    }

    /**
     * Build the canonical payload that gets signed.
     * Includes every field that must be tamper-proof.
     * Fields are sorted and formatted deterministically.
     *
     * @param array $data Must contain: issuer_id, receiver_id, amount, issue_date, expiry_date
     * @return string JSON-encoded canonical payload
     */
    public function buildPayload(array $data): string
    {
        $required = ['issuer_id', 'amount', 'issue_date', 'expiry_date'];

        foreach ($required as $field) {
            if (!isset($data[$field])) {
                throw new InvalidArgumentException("Missing required field for signature: {$field}");
            }
        }

        // Must have either receiver_id or payee_name
        if (!isset($data['receiver_id']) && !isset($data['payee_name'])) {
            throw new InvalidArgumentException("Signature requires either receiver_id or payee_name");
        }

        // Canonical form: sorted keys, deterministic number formatting
        return json_encode([
            'amount'        => number_format((float) $data['amount'], 2, '.', ''),
            'currency'      => $data['currency'] ?? 'USD',
            'expiry_date'   => (string) $data['expiry_date'],
            'issue_date'    => (string) $data['issue_date'],
            'issuer_id'     => (int) $data['issuer_id'],
            'payee_name'    => $data['payee_name'] ?? null,
            'payee_account' => $data['payee_account'] ?? null,
            'receiver_id'   => isset($data['receiver_id']) ? (int) $data['receiver_id'] : null,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Sign cheque data with the system's RSA private key.
     *
     * @param array $chequeData Cheque fields to sign
     * @return string Base64-encoded RSA signature
     * @throws RuntimeException if key is missing or signing fails
     */
    public function sign(array $chequeData): string
    {
        if (!file_exists($this->privateKeyPath)) {
            throw new RuntimeException(
                'RSA private key not found. Run: php artisan cheque:generate-keys'
            );
        }

        $payload    = $this->buildPayload($chequeData);
        $privateKey = openssl_pkey_get_private(file_get_contents($this->privateKeyPath));

        if (!$privateKey) {
            throw new RuntimeException('Failed to load RSA private key: ' . openssl_error_string());
        }

        $signed = openssl_sign($payload, $signature, $privateKey, OPENSSL_ALGO_SHA256);

        if (!$signed) {
            throw new RuntimeException('RSA signing failed: ' . openssl_error_string());
        }

        return base64_encode($signature);
    }

    /**
     * Verify a cheque's digital signature against its data.
     *
     * @param array  $chequeData The cheque fields that were signed
     * @param string $signature  Base64-encoded RSA signature
     * @return bool True if signature is valid and data has not been tampered with
     */
    public function verify(array $chequeData, string $signature): bool
    {
        if (!file_exists($this->publicKeyPath)) {
            throw new RuntimeException(
                'RSA public key not found. Run: php artisan cheque:generate-keys'
            );
        }

        $payload   = $this->buildPayload($chequeData);
        $publicKey = openssl_pkey_get_public(file_get_contents($this->publicKeyPath));

        if (!$publicKey) {
            throw new RuntimeException('Failed to load RSA public key: ' . openssl_error_string());
        }

        $result = openssl_verify(
            $payload,
            base64_decode($signature),
            $publicKey,
            OPENSSL_ALGO_SHA256
        );

        return $result === 1;
    }

    /**
     * Generate a new RSA key pair.
     * Used by the artisan command for initial setup.
     *
     * @return void
     * @throws RuntimeException if key generation fails
     */
    public function generateKeyPair(): void
    {
        $keysDir = storage_path('app/keys');

        if (!is_dir($keysDir)) {
            mkdir($keysDir, 0700, true);
        }

        $config = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'config'           => $this->findOpenSslConfig(),
        ];

        $keyPair = openssl_pkey_new($config);

        if (!$keyPair) {
            throw new RuntimeException('Failed to generate RSA key pair: ' . openssl_error_string());
        }

        // Export private key (config path needed again on Windows)
        openssl_pkey_export($keyPair, $privateKey, null, $config);
        file_put_contents($this->privateKeyPath, $privateKey);

        // Export public key
        $publicKey = openssl_pkey_get_details($keyPair)['key'];
        file_put_contents($this->publicKeyPath, $publicKey);
    }

    /**
     * Locate the openssl.cnf configuration file.
     * Required on Windows where PHP cannot auto-detect the OpenSSL config.
     *
     * @return string Path to openssl.cnf
     * @throws RuntimeException if config file cannot be found
     */
    private function findOpenSslConfig(): string
    {
        // 1. Check environment variable first
        $envPath = getenv('OPENSSL_CONF');
        if ($envPath && file_exists($envPath)) {
            return $envPath;
        }

        // 2. Common locations on Windows (XAMPP, WAMP, standalone PHP)
        $candidates = [
            // XAMPP
            'C:/xampp/apache/conf/openssl.cnf',
            'C:/xampp/php/extras/openssl/openssl.cnf',
            // WAMP
            'C:/wamp64/bin/apache/apache2.4.54/conf/openssl.cnf',
            // PHP directory (relative to binary)
            dirname(PHP_BINARY) . '/extras/openssl/openssl.cnf',
            dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf',
            // Laragon
            'C:/laragon/bin/apache/httpd-2.4.54-win64-VS17/conf/openssl.cnf',
            // Linux/macOS defaults
            '/etc/ssl/openssl.cnf',
            '/usr/local/etc/openssl/openssl.cnf',
            '/usr/lib/ssl/openssl.cnf',
        ];

        foreach ($candidates as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }

        throw new RuntimeException(
            'Could not locate openssl.cnf. Set the OPENSSL_CONF environment variable '
            . 'to the full path of your openssl.cnf file.'
        );
    }
}
