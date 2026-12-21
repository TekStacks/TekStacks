<?php

namespace App\Vault;

use Illuminate\Support\Facades\Artisan;

/**
 * Makes the server's VAULT_KEY when it has none, so the first company's Vault is on from the start. A key that is set,
 * in the configuration or in .env, is never replaced.
 */
class ServerVaultKey
{
    /** The server already had a key, which is left alone. */
    public const PRESENT = 'present';

    /** A new key was written to .env and loaded into the configuration. */
    public const MADE = 'made';

    /** .env sets a key the configuration has not read (it is cached), so nothing was written. */
    public const NOT_LOADED = 'not_loaded';

    /** .env could not be written. */
    public const FAILED = 'failed';

    /**
     * Sets VAULT_KEY through vault:key when the server has none, and says what it found or did. One in .env the
     * configuration has not read is kept, in any form phpdotenv reads; a blank one, or `""`, is not a key.
     */
    public function ensure(): string
    {
        if (app(VaultCrypto::class)->available()) {
            return self::PRESENT;
        }
        $path = app()->environmentFilePath();
        $env = is_file($path) ? (string) file_get_contents($path) : '';
        if (preg_match('/^[ \t]*(export[ \t]+)?VAULT_KEY[ \t]*=[ \t]*(?!""[ \t]*$)\S/m', $env)) {
            return self::NOT_LOADED;
        }

        // Nothing is set, so --force replaces nothing: it only skips the production prompt.
        return Artisan::call('vault:key', ['--force' => true]) === 0 ? self::MADE : self::FAILED;
    }
}
