<?php

namespace App\Livewire\Vault\Concerns;

use App\Auth\PasskeyRejected;
use App\Auth\Passkeys;
use App\Auth\SignIn\SignInProviders;
use App\Auth\StepUp;
use App\Models\Secret;
use App\Models\SecretVersion;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Vault\Vault;
use Illuminate\Validation\ValidationException;

/**
 * Showing a secret part (resources/js/vault.js). The value is returned to the browser once and never kept in the
 * component's state. People with a password confirm it, or use a passkey on the TekStacks address, within the Vault's
 * window first; someone with only passkeys confirms with one, on the TekStacks address; someone who signs in only with
 * a sign in provider and has no passkey has that provider's sign in as the check, when it counts as one.
 */
trait RevealsSecrets
{
    /** @return array{value?: string, confirm?: bool, error?: string} */
    public function reveal(string $secret, string $part, string $purpose = 'shown', ?string $version = null): array
    {
        $tenant = app(Tenancy::class)->tenant();
        abort_unless(Vault::on($tenant) && auth()->user()->can('secrets.view'), 403);
        // Any client's secret the person reached from a record's page; the tenant boundary still holds.
        $found = Secret::withoutGlobalScope(OrganizationScope::class)->where('public_id', $secret)->firstOrFail();
        if ($this->mustConfirm()) {
            return ['confirm' => true];
        }
        $ciphertext = $version !== null ? SecretVersion::where('secret_id', $found->getKey())->where('public_id', $version)->firstOrFail()->ciphertext : null;

        try {
            return ['value' => app(Vault::class)->reveal($tenant, $found, $part, auth()->user(), $purpose === 'copied' ? 'copied' : 'shown', $ciphertext)];
        } catch (ValidationException $e) {
            return ['error' => collect($e->errors())->flatten()->first()];
        }
    }

    public function mustConfirm(): bool
    {
        $user = auth()->user();
        if (StepUp::confirmedWithin('web', Vault::CONFIRM_SECONDS)) {
            return false;
        }

        // Someone with no password or passkey signed in with a provider, whose sign in may be the check.
        return $user->password !== null || $user->passkeys()->exists() || ! app(SignInProviders::class)->stepUpWithoutCredentials();
    }

    /** Where a passkey-only person can confirm, when this address cannot use passkeys (a custom domain). */
    public function passkeyAddress(): ?string
    {
        $user = auth()->user();

        return $user->password === null && $user->passkeys()->exists() && ! $this->passkeysHere()
            ? app(Tenancy::class)->tenant()->subdomainHost() : null;
    }

    public function passkeysHere(): bool
    {
        return app(Passkeys::class)->availableOn(request()->getHost()) && auth()->user()->passkeys()->exists();
    }

    /** @return array{ok?: bool, error?: string} */
    public function confirmVaultPassword(string $password): array
    {
        if (auth()->user()->password === null) {
            return ['error' => 'Your account has no password. Use your passkey.'];
        }
        try {
            StepUp::confirmPassword(auth()->user(), 'web', $password);
        } catch (ValidationException $e) {
            return ['error' => collect($e->errors())->flatten()->first()];
        }

        return ['ok' => true];
    }

    /** @return array<string, mixed> */
    public function passkeyStepUpOptions(): array
    {
        return app(Passkeys::class)->assertionOptions(auth()->user(), 'web');
    }

    /**
     * @param  array<string, mixed>  $credential
     * @return array{ok?: bool, error?: string}
     */
    public function confirmVaultPasskey(array $credential): array
    {
        try {
            app(Passkeys::class)->verify($credential, auth()->user(), 'web');
        } catch (PasskeyRejected $e) {
            return ['error' => $e->getMessage()];
        }
        StepUp::stampPasskey('web');

        return ['ok' => true];
    }
}
