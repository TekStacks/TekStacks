<?php

namespace App\Auth\Oidc;

use App\Audit\Audit;
use App\Auth\Permissions;
use App\Auth\SignIn\LinkedAdmins;
use App\Auth\SignIn\SignInGate;
use App\Auth\SignIn\SignInProviders;
use App\Models\OidcSettings;
use App\Models\Role;
use App\Models\User;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class SaveOidcSettings
{
    private const DOMAIN = '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/';

    private const CONNECTION = ['issuer_url', 'client_id', 'client_secret'];

    public function __construct(private readonly OidcDiscovery $discovery) {}

    /**
     * @param  array<string, mixed>  $data  display_name (blank names the provider by its issuer's host), issuer_url,
     *                                      client_id and client_secret (blank keeps the saved one, since the form never
     *                                      shows it back); allowed_domains and default_role_id are left as saved when
     *                                      the key is missing
     * @return list<string> the settings that changed
     *
     * @throws Conflict
     */
    public function save(User $actor, array $data): array
    {
        self::ensureOffered();
        Authorize::to($actor, 'settings.manage');

        $settings = OidcSettings::current() ?? new OidcSettings;
        $domains = array_key_exists('allowed_domains', $data) ? self::domains($data['allowed_domains']) : ($settings->allowed_domains ?? []);
        $keepsRole = ! array_key_exists('default_role_id', $data) && $settings->default_role_id !== null;
        $roles = Role::where('tenant_id', app(Tenancy::class)->tenant()->getKey())->where('name', '!=', Permissions::ADMIN)->pluck('id')->all();
        $valid = Validator::make([...$data, 'allowed_domains' => $domains], [
            'display_name' => ['nullable', 'string', 'max:60', 'not_regex:/[\r\n]/'],
            'issuer_url' => ['required', 'string', 'max:255', 'url:https'],
            'client_id' => ['required', 'string', 'max:255', 'not_regex:/[\r\n]/'],
            'client_secret' => [$settings->exists ? 'nullable' : 'required', 'string', 'max:1000'],
            'allowed_domains' => ['array', 'max:50', function (string $attribute, array $value, Closure $fail) {
                foreach ($value as $domain) {
                    if (strlen($domain) > 253 || ! preg_match(self::DOMAIN, $domain)) {
                        $fail("\"{$domain}\" is not a domain name. Enter only the part after the @, such as example.com.");
                    }
                }
            }],
            'default_role_id' => [Rule::requiredIf($domains !== [] && ! $keepsRole), 'nullable', 'integer', Rule::in($roles)],
        ], [
            'issuer_url.url' => 'The issuer must be an https address.',
            'client_secret.required' => 'Enter the client secret from your provider.',
            'default_role_id.required' => 'Choose the role new people get.',
            'default_role_id.in' => 'Choose one of your roles other than Admin.',
        ])->validate();

        $label = $settings->exists ? OidcFlow::label($settings) : null;
        $name = trim((string) ($valid['display_name'] ?? ''));
        $settings->fill([
            ...$name !== '' || $settings->display_name !== null ? ['display_name' => $name !== '' ? $name : null] : [],
            'issuer_url' => trim($valid['issuer_url']),
            'client_id' => trim($valid['client_id']),
            ...filled($valid['client_secret'] ?? null) ? ['client_secret' => $valid['client_secret']] : [],
            ...array_key_exists('allowed_domains', $data) ? ['allowed_domains' => $domains ?: null] : [],
            ...array_key_exists('default_role_id', $data) ? ['default_role_id' => $valid['default_role_id'] ?? null] : [],
        ]);
        if ($settings->exists && array_intersect(self::CONNECTION, array_keys($settings->getDirty())) !== []) {
            if ($settings->only_way_in) {
                throw new Conflict("Turn off Only allow sign in with {$label} before changing the provider.");
            }
            $settings->tested_at = null;
        }
        $changed = array_keys($settings->getDirty());
        if ($changed === []) {
            return [];
        }

        $old = $settings->exists ? array_intersect_key($settings->getOriginal(), array_flip($changed)) : [];
        $settings->save();

        $attributes = [];
        foreach ($changed as $key) {
            $attributes[$key] = $key === 'client_secret' ? '(changed)' : $settings->getAttribute($key);
        }
        unset($old['client_secret']);
        Audit::record('oidc_settings', 'updated', null, array_filter(['attributes' => self::readable($attributes), 'old' => self::readable($old)]));

        return $changed;
    }

    public function test(User $actor, string $issuer): DiscoveryResult
    {
        self::ensureOffered();
        Authorize::to($actor, 'settings.manage');

        $result = $this->discovery->check($issuer);
        $settings = OidcSettings::current();
        if ($result->found && $settings && trim($issuer) === $settings->issuer_url) {
            $settings->forceFill(['tested_at' => now()])->save();
            Audit::record('oidc_settings', 'tested', null, ['attributes' => ['issuer_url' => $settings->issuer_url]]);
        }

        return $result;
    }

    /** @throws Conflict */
    public function onlyWayIn(User $actor, bool $on): void
    {
        self::ensureOffered();
        Authorize::to($actor, 'settings.manage');

        $settings = OidcSettings::current() ?? throw new Conflict('Set up the provider first.');
        if ($settings->only_way_in === $on) {
            return;
        }
        if ($on) {
            $other = app(SignInProviders::class)->onlyWayIn(app(Tenancy::class)->tenant());
            if ($other && $other->key() !== OidcProvider::KEY) {
                throw new Conflict("This company already signs in with {$other->label()} only.");
            }
            if ($settings->tested_at === null) {
                throw new Conflict('Test the provider first, then sign in with it yourself.');
            }
            $label = OidcFlow::label($settings);
            if (! self::signedInAfterTest($actor, $settings)) {
                throw new Conflict("Sign in with {$label} yourself first, after the Test, so you know it lets you in.");
            }
            if (LinkedAdmins::of(app(Tenancy::class)->tenant(), new OidcProvider)->isEmpty()) {
                throw new Conflict("No Admin is linked to {$label} yet, so no one could manage the company once it is the only way in. An Admin signs in with {$label} once to link it.");
            }
        }

        $settings->forceFill(['only_way_in' => $on])->save();
        Audit::record('oidc_settings', $on ? 'only_way_in_on' : 'only_way_in_off');
    }

    /**
     * Turns debug on or off. While it is on, the next OIDC sign in is recorded for the Sign in page; turning it on
     * forgets the last one.
     *
     * @throws Conflict when no provider is saved
     */
    public function debug(User $actor, bool $on): void
    {
        self::ensureOffered();
        Authorize::to($actor, 'settings.manage');

        $settings = OidcSettings::current() ?? throw new Conflict('Set up the provider first.');
        if ($settings->debug === $on) {
            return;
        }

        if ($on) {
            app(OidcDebug::class)->forget();
        }
        $settings->forceFill(['debug' => $on])->save();
        Audit::record('oidc_settings', $on ? 'debug_on' : 'debug_off');
    }

    /**
     * For a server command only: it checks no permission, because the person running it may be locked out of every
     * account.
     *
     * @return bool false when OIDC was not the only way in
     */
    public function allowLocal(): bool
    {
        $settings = OidcSettings::current();
        if (! $settings?->only_way_in) {
            return false;
        }

        $settings->forceFill(['only_way_in' => false])->save();
        Audit::record('oidc_settings', 'only_way_in_off');

        return true;
    }

    private static function ensureOffered(): void
    {
        if (! OidcProvider::onThisInstall()) {
            throw new AuthorizationException('Signing in with an OIDC provider is not offered here.');
        }
    }

    public static function signedInAfterTest(User $actor, OidcSettings $settings): bool
    {
        return $settings->tested_at !== null && auth()->id() === $actor->getKey()
            && $actor->identity_provider === OidcAccounts::PROVIDER && $actor->external_id !== null
            && session(SignInGate::METHOD_SESSION_KEY) === OidcProvider::KEY
            && (int) session(SignInGate::SIGNED_IN_AT_SESSION_KEY) >= $settings->tested_at->getTimestamp();
    }

    /** @return list<string> */
    private static function domains(mixed $domains): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($domain) => Str::lower(ltrim(trim((string) $domain), '@')),
            is_array($domains) ? $domains : [],
        ), fn (string $domain) => $domain !== '')));
    }

    /**
     * The role by its name and the domains as one line, so the activity log carries no integer key.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function readable(array $values): array
    {
        if (array_key_exists('allowed_domains', $values)) {
            $values['allowed_domains'] = implode(', ', $values['allowed_domains'] ?? []);
        }
        if (array_key_exists('default_role_id', $values)) {
            $values['default_role'] = $values['default_role_id'] === null ? null : Role::whereKey($values['default_role_id'])->value('name');
            unset($values['default_role_id']);
        }

        return $values;
    }
}
