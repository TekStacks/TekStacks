<?php

namespace App\Support;

/**
 * Hosts cannot share a flashed session value, so the message rides in the query string, encrypted so a page only ever
 * shows text TekStacks wrote, never text someone put in a link. Its key is its own, so no other ciphertext made with the
 * app key decrypts here.
 */
final class ServerMessage
{
    public static function wrap(string $text): string
    {
        return PurposeEncrypter::for('server-message')->encryptString($text);
    }

    public static function unwrap(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        try {
            return PurposeEncrypter::for('server-message')->decryptString($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
