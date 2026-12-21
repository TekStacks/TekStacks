<?php

namespace App\Auth\Oidc;

use App\Auth\SignIn\LinksAccounts;
use App\Auth\SignIn\SignInProvider;
use App\Models\OidcSettings;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\SingleTenantResolver;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantResolver;
use Illuminate\Contracts\Support\Htmlable;

final class OidcProvider implements LinksAccounts, SignInProvider
{
    public const KEY = 'oidc';

    public static function onThisInstall(): bool
    {
        return app(TenantResolver::class) instanceof SingleTenantResolver;
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        $settings = app(Tenancy::class)->initialized() ? OidcSettings::current() : null;

        return $settings ? OidcFlow::label($settings) : 'OIDC';
    }

    public function offeredTo(Tenant $tenant): bool
    {
        return self::onThisInstall() && app(Tenancy::class)->run($tenant, fn () => OidcSettings::current() !== null);
    }

    public function onlyWayIn(Tenant $tenant): bool
    {
        return self::onThisInstall() && app(Tenancy::class)->run($tenant, fn () => OidcSettings::current()?->only_way_in === true);
    }

    public function button(): Htmlable
    {
        return view('auth.oidc-button', ['label' => $this->label()]);
    }

    public function signInRoute(): string
    {
        return 'login.oidc';
    }

    public function subtitle(): string
    {
        return "With your {$this->label()} account.";
    }

    public function inviteLine(Tenant $tenant, User $invited): ?string
    {
        return null;
    }

    public function recoveryRoute(): ?string
    {
        return null;
    }

    public function countsAsStepUp(): bool
    {
        return false;
    }

    /** Linked under the issuer the company has now: a link under an earlier one no longer signs in. */
    public function isLinked(User $user): bool
    {
        if ($user->identity_provider !== OidcAccounts::PROVIDER || $user->external_id === null || $user->tenant === null) {
            return false;
        }

        return app(Tenancy::class)->run($user->tenant, fn () => OidcSettings::current()?->issuer_url) === $user->identity_issuer;
    }
}
