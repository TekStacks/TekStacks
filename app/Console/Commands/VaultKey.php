<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Support\EnvFile;
use App\Vault\Vault;
use App\Vault\VaultCrypto;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use RuntimeException;

/**
 * Sets VAULT_KEY in .env, the way key:generate sets APP_KEY (config/vault.php), through the core's atomic env writer.
 * With --show it only prints one. A key that is already set is never replaced while a company's vault depends on it:
 * every company using the server's key would lose its secrets. --force replaces it anyway, for a server whose vaults
 * are empty or lost.
 */
class VaultKey extends Command
{
    use ConfirmableTrait;

    protected $signature = 'vault:key
                    {--show : Display the key instead of modifying files}
                    {--force : Replace a key that is set, and run in production}';

    protected $description = 'Set the Vault key (VAULT_KEY) in .env';

    public function handle(): int
    {
        $key = VaultCrypto::newMasterKey();

        if ($this->option('show')) {
            $this->line('<comment>'.$key.'</comment>');

            return self::SUCCESS;
        }

        $current = (string) config('vault.key');
        if ($current !== '') {
            $inUse = Tenant::where('vault_mode', Vault::TEKSTACKS)->count();
            if (! $this->option('force')) {
                $this->components->error($inUse
                    ? "VAULT_KEY is already set and {$inUse} ".str('company')->plural($inUse).' use it. Replacing it would lock their secrets for good.'
                    : 'VAULT_KEY is already set. Use --force to replace it.');

                return self::FAILURE;
            }
            if ($inUse) {
                $this->components->warn("{$inUse} ".str('company')->plural($inUse).' use the current key; their secrets cannot be opened with the new one.');
            }
        }

        if (! $this->confirmToProceed()) {
            return self::FAILURE;
        }

        $path = $this->laravel->environmentFilePath();
        if (! (is_file($path) ? is_writable($path) : is_writable(dirname($path)))) {
            $this->components->error("{$path} cannot be written.");

            return self::FAILURE;
        }
        try {
            (new EnvFile(['VAULT_KEY']))->write(['VAULT_KEY' => $key]);
        } catch (RuntimeException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }
        $this->laravel['config']['vault.key'] = $key;

        $this->components->info('Vault key set. Keep it out of the database backups. If the configuration is cached, run php artisan config:cache.');

        return self::SUCCESS;
    }
}
