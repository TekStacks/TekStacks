<?php

namespace App\Auth\TwoFactor;

use Laravel\Fortify\RecoveryCode;

/**
 * Eight single use codes, stored only as HMACs, shown once. There
 * is no way to see the current ones again; regenerating replaces them.
 */
final class RecoveryCodes
{
    public const COUNT = 8;

    /** @return list<string> */
    public static function generate(): array
    {
        return array_map(fn () => RecoveryCode::generate(), range(1, self::COUNT));
    }

    /** @param  list<string>  $codes */
    public static function encode(array $codes): string
    {
        return json_encode(array_map(self::hash(...), $codes));
    }

    /** @return list<string> */
    public static function decode(?string $stored): array
    {
        return $stored ? (json_decode($stored, true) ?: []) : [];
    }

    public static function hash(string $code): string
    {
        return hash_hmac('sha256', trim($code), self::key());
    }

    /** @param  list<string>  $hashes */
    public static function find(array $hashes, string $code): ?int
    {
        $candidate = self::hash($code);

        foreach ($hashes as $index => $hash) {
            if (hash_equals($hash, $candidate)) {
                return $index;
            }
        }

        return null;
    }

    private static function key(): string
    {
        return hash_hmac('sha256', 'tekstacks.two-factor.recovery-codes', (string) config('app.key'), true);
    }
}
