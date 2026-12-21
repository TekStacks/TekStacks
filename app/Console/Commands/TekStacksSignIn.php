<?php

namespace App\Console\Commands;

use App\Audit\Audit;
use App\Auth\Oidc\OidcFlow;
use App\Auth\Oidc\SaveOidcSettings;
use App\Models\OidcSettings;
use App\Models\Tenant;
use App\Tenancy\Tenancy;
use Illuminate\Console\Command;

class TekStacksSignIn extends Command
{
    protected $signature = 'tekstacks:sign-in {--allow-local : Turn off Only allow sign in with the OIDC provider}';

    protected $description = 'Turn password, passkey and authenticator app sign in back on when the OIDC provider is the only way in';

    public function handle(SaveOidcSettings $writes): int
    {
        if (! $this->option('allow-local')) {
            $this->error('Run tekstacks:sign-in --allow-local to turn local sign in back on.');

            return self::FAILURE;
        }
        if (Tenant::query()->count() !== 1) {
            $this->error('tekstacks:sign-in changes sign in for the one company of a single company install.');

            return self::FAILURE;
        }
        $tenant = Tenant::query()->sole();

        return app(Tenancy::class)->run($tenant, function () use ($tenant, $writes) {
            $settings = OidcSettings::current();
            if (! $settings) {
                $this->info('OIDC is not set up, so local sign in is already on. Nothing changed.');

                return self::SUCCESS;
            }
            if (! Audit::as('system', fn () => $writes->allowLocal())) {
                $this->info('Local sign in is already on. Nothing changed.');

                return self::SUCCESS;
            }

            $this->info('Turned off Only allow sign in with '.OidcFlow::label($settings).'.');
            $this->info('Passwords, passkeys and authenticator apps work again at '.$tenant->route('login'));

            return self::SUCCESS;
        });
    }
}
