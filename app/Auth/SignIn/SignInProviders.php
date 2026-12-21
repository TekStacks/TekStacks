<?php

namespace App\Auth\SignIn;

use App\Models\Tenant;
use App\Modules\DuplicateModule;
use InvalidArgumentException;

/**
 * The sign in providers packages add. A package registers its provider from its service provider's boot():
 *
 *     $this->app->make(SignInProviders::class)->register(new MyProvider);
 *
 * The core asks it, never a provider by name, whether a company offers a provider or has one as its only way in.
 * With none registered, local passwords, passkeys and authenticator apps are the ways in.
 *
 * @api
 */
final class SignInProviders
{
    /** @var array<string, SignInProvider> */
    private array $providers = [];

    /**
     * @throws InvalidArgumentException When the key is not lowercase letters, digits and dashes, or is a core method's.
     * @throws DuplicateModule When another provider is registered under the same key.
     */
    public function register(SignInProvider $provider): static
    {
        $key = $provider->key();
        if (preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $key) !== 1 || SignInMethod::isCore($key)) {
            throw new InvalidArgumentException("'{$key}' cannot be a sign in provider's key.");
        }
        if (isset($this->providers[$key])) {
            throw new DuplicateModule("Sign in provider '{$key}' is already registered by {$this->providers[$key]->label()}; {$provider->label()} cannot register under the same key.");
        }
        $this->providers[$key] = $provider;

        return $this;
    }

    public function find(string $key): ?SignInProvider
    {
        return $this->providers[$key] ?? null;
    }

    /** @return array<string, SignInProvider> in the order they registered */
    public function all(): array
    {
        return $this->providers;
    }

    /** @return list<SignInProvider> the providers this company offers, in the order they registered */
    public function offeredTo(Tenant $tenant): array
    {
        return array_values(array_filter($this->providers, fn (SignInProvider $provider) => $provider->offeredTo($tenant)));
    }

    /** The provider that is this company's only way in, or null when passwords and passkeys are open. */
    public function onlyWayIn(?Tenant $tenant): ?SignInProvider
    {
        if ($tenant === null) {
            return null;
        }
        foreach ($this->providers as $provider) {
            if ($provider->offeredTo($tenant) && $provider->onlyWayIn($tenant)) {
                return $provider;
            }
        }

        return null;
    }

    /**
     * Whether a person with no password or passkey has already confirmed it is them by signing in: someone like that
     * can only have come in through a provider, and a registered provider says its sign in counts.
     */
    public function stepUpWithoutCredentials(): bool
    {
        foreach ($this->providers as $provider) {
            if ($provider->countsAsStepUp()) {
                return true;
            }
        }

        return false;
    }
}
