<?php

namespace App\Auth;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Actions\DeletePasskey;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Passkey as PackagePasskey;
use Laravel\Passkeys\Passkeys as Package;
use Laravel\Passkeys\Support\WebAuthn;
use Throwable;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialRequestOptions;

/**
 * WebAuthn for company users and platform admins. The relying party is the base domain from config, never the Host
 * header, so one passkey works on every {slug}.tekstacks.com, app. and admin. A company's own domain
 * cannot use it; passkey sign in there sends people to their tekstacks.com address. laravel/passkeys
 * takes one model at a time, so each ceremony sets the models for its guard first.
 */
class Passkeys
{
    public const OPTIONS_LIFETIME_SECONDS = 300;

    public static function boot(): void
    {
        Package::ignoreRoutes();
    }

    public function relyingPartyId(): string
    {
        return (string) config('tenancy.base_domain');
    }

    /** Whether passkeys can run on this host: one under the base domain, over https (or localhost). */
    public function availableOn(string $host): bool
    {
        $base = $this->relyingPartyId();

        return $host === $base || str_ends_with($host, '.'.$base);
    }

    /** @return array<string, mixed> */
    public function registrationOptions(Authenticatable&Model $account, string $guard): array
    {
        $this->configure($guard);
        $options = app(GenerateRegistrationOptions::class)($account);
        $this->remember('registration', $guard, $account->getKey(), WebAuthn::toJson($options));

        return WebAuthn::toBrowserArray($options);
    }

    /** @param  array<string, mixed>  $credential */
    public function register(Authenticatable&Model $account, string $guard, string $name, array $credential): PackagePasskey
    {
        $name = trim($name);
        if ($name === '') {
            throw new PasskeyRejected('Give the passkey a name.');
        }

        $options = $this->pull('registration', $guard, $account->getKey(), PublicKeyCredentialCreationOptions::class);
        $this->configure($guard);

        try {
            return DB::transaction(function () use ($account, $name, $credential, $options) {
                $passkey = app(StorePasskey::class)($account, mb_substr($name, 0, 255), $this->parse($credential), $options);
                $passkey->forceFill(['rp_id' => $options->rp->id ?? $this->relyingPartyId()])->save();

                return $passkey;
            });
        } catch (ValidationException) {
            throw new PasskeyRejected('That passkey could not be added. Please try again.');
        } catch (PasskeyRejected $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
            throw new PasskeyRejected('That passkey could not be added. Please try again.');
        }
    }

    /** @return array<string, mixed> Options for a sign in (no account) or a step up (the account's own passkeys). */
    public function assertionOptions(?Model $account, string $guard): array
    {
        $this->configure($guard);
        $options = app(GenerateVerificationOptions::class)($account);
        $this->remember('assertion', $guard, $account?->getKey(), WebAuthn::toJson($options));

        return WebAuthn::toBrowserArray($options);
    }

    /** @param  array<string, mixed>  $credential */
    public function verify(array $credential, ?Model $account, string $guard): PackagePasskey
    {
        $options = $this->pull('assertion', $guard, $account?->getKey(), PublicKeyCredentialRequestOptions::class);
        $this->configure($guard);

        try {
            return app(VerifyPasskey::class)($this->parse($credential), $options, $account);
        } catch (ValidationException|ModelNotFoundException) {
            throw new PasskeyRejected('That passkey was not recognized. It may have been removed from your account.');
        } catch (PasskeyRejected $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
            throw new PasskeyRejected('That passkey could not be verified. Please try again.');
        }
    }

    public function delete(Authenticatable&Model $account, string $guard, string $publicId): PackagePasskey
    {
        $this->configure($guard);
        $passkey = $account->passkeys()->where('public_id', $publicId)->first()
            ?? throw new PasskeyRejected('That passkey could not be found. It may already be removed.');
        app(DeletePasskey::class)($account, $passkey);

        return $passkey;
    }

    /** Points laravel/passkeys at this guard's models and the configured relying party. */
    private function configure(string $guard): void
    {
        // The guard's account model, from its provider, and the passkey model its passkeys() relation names.
        $user = (string) config('auth.providers.'.config("auth.guards.{$guard}.provider").'.model');
        Package::useUserModel($user);
        Package::usePasskeyModel((new $user)->passkeys()->getRelated()::class);

        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';
        $host = request()->getHost();
        config([
            'passkeys.relying_party_id' => $this->relyingPartyId(),
            'passkeys.allowed_origins' => $this->availableOn($host) ? [$scheme.'://'.$host.(in_array(request()->getPort(), [80, 443], true) ? '' : ':'.request()->getPort())] : [(string) config('app.url')],
        ]);
    }

    private function remember(string $kind, string $guard, mixed $accountId, string $options): void
    {
        session()->put("passkeys.{$guard}.{$kind}", ['account' => $accountId, 'issued_at' => time(), 'options' => $options]);
    }

    private function pull(string $kind, string $guard, mixed $accountId, string $class): object
    {
        $stored = session()->pull("passkeys.{$guard}.{$kind}");
        $expired = new PasskeyRejected('The passkey request expired. Please try again.');

        if (! is_array($stored) || ! is_string($stored['options'] ?? null) || ($stored['account'] ?? null) !== $accountId
            || time() - (int) ($stored['issued_at'] ?? 0) > self::OPTIONS_LIFETIME_SECONDS) {
            throw $expired;
        }

        try {
            return WebAuthn::fromJson($stored['options'], $class);
        } catch (Throwable) {
            throw $expired;
        }
    }

    /** @param  array<string, mixed>  $credential */
    private function parse(array $credential): PublicKeyCredential
    {
        if (! is_string($credential['id'] ?? null) || ! is_string($credential['rawId'] ?? null)
            || ($credential['type'] ?? null) !== 'public-key' || ! is_array($credential['response'] ?? null)) {
            throw new PasskeyRejected('The passkey response was not readable. Please try again.');
        }

        try {
            return WebAuthn::fromJson(json_encode($credential, JSON_THROW_ON_ERROR), PublicKeyCredential::class);
        } catch (Throwable) {
            throw new PasskeyRejected('The passkey response was not readable. Please try again.');
        }
    }
}
