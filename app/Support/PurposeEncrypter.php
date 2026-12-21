<?php

namespace App\Support;

use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Str;

/**
 * An encrypter whose key is derived from the app key and a purpose, so its ciphertext opens only for that purpose and
 * nothing else encrypted with the app key opens through it.
 *
 * @api
 */
final class PurposeEncrypter
{
    public static function for(string $purpose): Encrypter
    {
        $key = (string) config('app.key');
        if (Str::startsWith($key, 'base64:')) {
            $key = base64_decode(Str::after($key, 'base64:'));
        }

        return new Encrypter(hash_hmac('sha256', $purpose, $key, true), 'aes-256-cbc');
    }
}
