<?php

namespace App\Vault;

use App\Models\Tenant;
use RuntimeException;

/**
 * Each company has its own random data key, stored only wrapped by VAULT_KEY (never APP_KEY, never in a backup), so a
 * database dump alone decrypts nothing. Values are sealed with AES-256-GCM under the data key, a fresh nonce each time,
 * the secret's public id bound in, so a ciphertext copied onto another secret does not open.
 */
final class VaultCrypto
{
    private const CIPHER = 'aes-256-gcm';

    /** @var array<int, string> data keys unwrapped in this request, by tenant id */
    private array $dataKeys = [];

    public static function newMasterKey(): string
    {
        return 'base64:'.base64_encode(random_bytes(32));
    }

    /** Whether VAULT_KEY is set, so the server's key can be turned on. */
    public function available(): bool
    {
        return filled(config('vault.key'));
    }

    public function newWrappedDataKey(Tenant $tenant): string
    {
        return self::seal($this->masterKey(), random_bytes(32), 'tenant:'.$tenant->getKey());
    }

    public function encrypt(Tenant $tenant, string $plaintext, string $context): string
    {
        return self::seal($this->dataKey($tenant), $plaintext, $context);
    }

    public function decrypt(Tenant $tenant, string $payload, string $context): string
    {
        return self::open($this->dataKey($tenant), $payload, $context);
    }

    private function dataKey(Tenant $tenant): string
    {
        if (blank($tenant->vault_key)) {
            throw new RuntimeException('The vault is not turned on for this company.');
        }

        return $this->dataKeys[$tenant->getKey()] ??= self::open($this->masterKey(), (string) $tenant->vault_key, 'tenant:'.$tenant->getKey());
    }

    private function masterKey(): string
    {
        $key = (string) config('vault.key');
        if ($key === '') {
            throw new RuntimeException('VAULT_KEY is not set.');
        }
        $raw = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
        if ($raw === false || strlen($raw) !== 32) {
            throw new RuntimeException('VAULT_KEY must be 32 bytes; make one with php artisan vault:key.');
        }

        return $raw;
    }

    private static function seal(string $key, string $plaintext, string $aad): string
    {
        $nonce = random_bytes(12);
        $ciphertext = openssl_encrypt($plaintext, self::CIPHER, $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad, 16);
        if ($ciphertext === false) {
            throw new RuntimeException('Encryption failed.');
        }

        return 'v1:'.base64_encode($nonce.$tag.$ciphertext);
    }

    private static function open(string $key, string $payload, string $aad): string
    {
        $raw = str_starts_with($payload, 'v1:') ? base64_decode(substr($payload, 3), true) : false;
        if ($raw === false || strlen($raw) < 28) {
            throw new RuntimeException('Not a vault ciphertext.');
        }
        $plaintext = openssl_decrypt(substr($raw, 28), self::CIPHER, $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), $aad);
        if ($plaintext === false) {
            throw new RuntimeException('The secret could not be decrypted.');
        }

        return $plaintext;
    }
}
