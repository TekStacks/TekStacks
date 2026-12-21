<?php

namespace App\Console\Commands;

use App\Actions\CreateFirstCompany;
use App\Vault\ServerVaultKey;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * Makes the one company and its first Admin: the only way the first user is made in a single tenant install. Without a
 * VAULT_KEY it makes one once the input is valid, as vault:key does, so the company's Vault is on from the start. A key
 * that is set, in the configuration or in .env, is never replaced.
 */
class CreateCompany extends Command
{
    protected $signature = 'company:create {--company=} {--name=} {--email=} {--timezone=UTC}';

    protected $description = 'Create the one company and its first Admin, who signs in on APP_URL';

    public function handle(CreateFirstCompany $create): int
    {
        if ($refusal = $create->refusal()) {
            $this->error($refusal);

            return self::FAILURE;
        }

        $input = [
            'company' => $this->option('company') ?: $this->ask('Company name'),
            'name' => $this->option('name') ?: $this->ask('Your name'),
            'email' => strtolower(trim((string) ($this->option('email') ?: $this->ask('Email')))),
            'password' => (string) $this->secret('Password'),
            'timezone' => $this->option('timezone'),
        ];

        try {
            $input = $create->validate($input);
            $made = $this->makeVaultKey();
            $admin = $create($input);
        } catch (ValidationException $e) {
            foreach ($e->validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        if ($made && $admin->tenant->vault_mode !== null) {
            $this->info('VAULT_KEY was made in .env and the Vault is on. Keep it apart from your database backups.');
        }
        $this->info("{$admin->email} can sign in at ".$admin->tenant->route('login'));

        return self::SUCCESS;
    }

    /** Makes VAULT_KEY when the server has none, and says whether it did. */
    private function makeVaultKey(): bool
    {
        $outcome = app(ServerVaultKey::class)->ensure();
        if ($outcome === ServerVaultKey::NOT_LOADED) {
            $this->warn('VAULT_KEY is set in .env but not loaded: run php artisan config:clear, then turn the Vault on in Settings.');
        } elseif ($outcome === ServerVaultKey::FAILED) {
            $this->warn('Could not set VAULT_KEY: run php artisan vault:key, then turn the Vault on in Settings.');
        }

        return $outcome === ServerVaultKey::MADE;
    }
}
