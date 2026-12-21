<?php

namespace App\Vault;

use App\Audit\Activity;
use App\Audit\Audit;
use App\Auth\Actor;
use App\Features\Feature;
use App\Models\Asset;
use App\Models\Change;
use App\Models\DeviceConfig;
use App\Models\Secret;
use App\Models\SecretLink;
use App\Models\SecretVersion;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\Vault\ManySecretsShown;
use App\Support\PublicId;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use App\Vault\Contracts\VaultMode;
use App\Writes\Authorize;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class Vault
{
    public const TEKSTACKS = 'tekstacks';

    /** Seconds a password or passkey confirmation lets a person show, copy or export secrets (15 minutes). */
    public const CONFIRM_SECONDS = 900;

    public function __construct(private readonly VaultCrypto $crypto, private readonly VaultModes $modes) {}

    public static function on(Tenant $tenant): bool
    {
        return $tenant->vault_mode !== null && $tenant->hasFeature(Feature::Vault) && app(VaultModes::class)->for($tenant) !== null;
    }

    /** The mode is fixed once the first secret or config copy is saved. */
    public static function locked(Tenant $tenant): bool
    {
        return Secret::withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->where('tenant_id', $tenant->getKey())->exists()
            || DeviceConfig::withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->where('tenant_id', $tenant->getKey())->exists();
    }

    public function turnOn(?Actor $actor, Tenant $tenant, User $by, string $mode): void
    {
        Authorize::to($actor, 'settings.manage', Feature::Vault);
        if ($mode !== self::TEKSTACKS) {
            throw new RuntimeException('Unknown vault mode.');
        }
        if ($tenant->vault_mode !== null && $tenant->vault_mode !== $mode && self::locked($tenant)) {
            throw ValidationException::withMessages(['mode' => 'The vault holds secrets, so its key can no longer be changed.']);
        }
        if (! $this->crypto->available()) {
            throw ValidationException::withMessages(['mode' => app(VaultWording::class)->missingKey()]);
        }

        DB::transaction(function () use ($tenant, $by, $mode) {
            if ($tenant->vault_mode !== $mode) {
                $this->modes->for($tenant)?->left($tenant);
            }
            $tenant->forceFill([
                'vault_mode' => $mode,
                'vault_key' => $tenant->vault_mode === self::TEKSTACKS && $tenant->vault_key ? $tenant->vault_key : $this->crypto->newWrappedDataKey($tenant),
                'vault_enabled_at' => $tenant->vault_enabled_at ?? now(),
                'vault_enabled_by_user_id' => $tenant->vault_enabled_by_user_id ?? $by->getKey(),
            ])->save();
        });
        Audit::record('vault', 'vault_turned_on', $tenant, ['mode' => $mode]);
    }

    /** Deletes every secret, its earlier values, where it was used and every config copy, then forgets the key. */
    public function turnOff(?Actor $actor, Tenant $tenant): void
    {
        Authorize::to($actor, 'settings.manage');
        DB::transaction(function () use ($tenant) {
            Secret::withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->where('tenant_id', $tenant->getKey())->get()->each->delete();
            DeviceConfig::withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->where('tenant_id', $tenant->getKey())->delete();
            $this->modes->for($tenant)?->left($tenant);
            $tenant->forceFill(['vault_mode' => null, 'vault_key' => null, 'vault_enabled_at' => null, 'vault_enabled_by_user_id' => null])->save();
        });
        Audit::record('vault', 'vault_turned_off', $tenant);
    }

    public function keepCopies(?Actor $actor, int $copies): void
    {
        Authorize::to($actor, 'settings.manage', Feature::Vault);
        validator(['copies' => $copies], ['copies' => ['required', 'integer', 'min:1', 'max:100']])->validate();

        $tenant = app(Tenancy::class)->tenant();
        $tenant->forceFill(['settings' => [...($tenant->settings ?? []), 'config_copies' => $copies]])->save();
    }

    /**
     * $parts are the secret's parts (part => value), or null to keep what it holds; in a mode that seals in the browser
     * $ciphertext is what the browser encrypted instead. The value it replaces is kept as an earlier version.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, string>|null  $parts
     */
    public function save(?Actor $actor, Tenant $tenant, Secret $secret, array $attributes, ?array $parts, User $by, ?string $ciphertext = null): Secret
    {
        self::authorize($actor);

        return DB::transaction(function () use ($tenant, $secret, $attributes, $parts, $by, $ciphertext) {
            $secret->fill($attributes);
            $secret->public_id ??= PublicId::generateUnique(Secret::class, Secret::PUBLIC_ID_PREFIX);
            $new = $this->mode($tenant)->seal($tenant, $secret, $parts, $ciphertext);
            if (! $secret->exists && $new === null) {
                throw ValidationException::withMessages(['value' => 'Enter the secret.']);
            }

            if ($secret->exists && $new !== null && $new !== $secret->ciphertext) {
                SecretVersion::create(['secret_id' => $secret->getKey(), 'ciphertext' => $secret->ciphertext, 'created_by_user_id' => $secret->updated_by_user_id]);
                $keep = (int) config('vault.versions', 10);
                $secret->versions()->skip($keep)->take(PHP_INT_MAX)->get()->each->delete();
            }
            if ($new !== null) {
                $secret->ciphertext = $new;
            }
            $secret->created_by_user_id ??= $by->getKey();
            $secret->updated_by_user_id = $by->getKey();
            $changed = $secret->exists && ($new !== null || $secret->isDirty());
            $secret->save();
            if ($changed) {
                self::records($secret)->each(fn (Model $record) => self::onRecord($record, 'secret_changed', $secret));
            }

            return $secret;
        });
    }

    /** Puts an earlier value back; the current one becomes an earlier version in turn. */
    public function restore(?Actor $actor, Tenant $tenant, Secret $secret, SecretVersion $version, User $by): void
    {
        self::authorize($actor);
        abort_unless($version->secret_id === $secret->getKey(), 404);
        DB::transaction(function () use ($secret, $version, $by) {
            SecretVersion::create(['secret_id' => $secret->getKey(), 'ciphertext' => $secret->ciphertext, 'created_by_user_id' => $by->getKey()]);
            $secret->forceFill(['ciphertext' => $version->ciphertext, 'updated_by_user_id' => $by->getKey()])->save();
            $version->delete();
            self::records($secret)->each(fn (Model $record) => self::onRecord($record, 'secret_restored', $secret));
        });
        Audit::record('vault', 'secret_restored', $secret);
    }

    public function link(?Actor $actor, Secret $secret, Model $record): void
    {
        self::authorize($actor);
        if ((int) $record->getAttribute('organization_id') !== (int) $secret->organization_id && $record->getAttribute('organization_id') !== null) {
            throw ValidationException::withMessages(['secret' => 'That secret belongs to another client.']);
        }
        $link = SecretLink::firstOrCreate(['secret_id' => $secret->getKey(), 'linkable_type' => $record->getMorphClass(), 'linkable_id' => $record->getKey()]);
        if ($link->wasRecentlyCreated) {
            Audit::record('vault', 'secret_linked', $secret, ['on' => Holders::name($record)]);
            self::onRecord($record, 'secret_added', $secret);
        }
    }

    public function unlink(?Actor $actor, Secret $secret, Model $record): void
    {
        self::authorize($actor);
        if (SecretLink::where('secret_id', $secret->getKey())->where('linkable_type', $record->getMorphClass())->where('linkable_id', $record->getKey())->delete()) {
            Audit::record('vault', 'secret_unlinked', $secret, ['on' => Holders::name($record)]);
            self::onRecord($record, 'secret_removed', $secret);
        }
    }

    public function markRotated(?Actor $actor, Secret $secret): void
    {
        self::authorize($actor);

        $secret->forceFill(['rotated_at' => now()])->save();
    }

    /** Deletes a secret with its earlier values, from every record it is on. The activity log keeps that it existed. */
    public function delete(?Actor $actor, Secret $secret): void
    {
        self::authorize($actor);

        $secret->delete();
    }

    private static function authorize(?Actor $actor): void
    {
        Authorize::to($actor, 'secrets.manage', Feature::Vault);
    }

    /**
     * What happened to a secret, written to the history of a record it is on: its kind and label. Never writes a value.
     */
    public static function onRecord(Model $record, string $event, Secret $secret): void
    {
        Audit::record('vault', $event, $record, ['secret' => $secret->label, 'kind' => $secret->kindLabel(), 'secret_id' => $secret->public_id]);
    }

    /** @return Collection<int, Model> */
    public static function records(Secret $secret): Collection
    {
        return $secret->links()->with(['linkable' => fn ($query) => $query->withoutGlobalScope(OrganizationScope::class)])->get()->pluck('linkable')->filter()->values();
    }

    /**
     * One secret part as handed to the browser: the value itself with the server's key, what the browser opens itself
     * in a mode that seals there. Counted, rate limited and recorded either way; the caller has checked the person may.
     */
    public function reveal(Tenant $tenant, Secret $secret, string $part, User $by, string $purpose = 'shown', ?string $ciphertext = null): string
    {
        abort_unless(array_key_exists($part, $secret->parts()), 404);
        $this->count($tenant, $by);
        Audit::record('vault', 'secret_'.($purpose === 'copied' ? 'copied' : 'shown'), $secret, ['part' => $part]);

        return $this->mode($tenant)->open($tenant, $secret, $part, (string) ($ciphertext ?? $secret->ciphertext));
    }

    public function filledParts(Tenant $tenant, Secret $secret): array
    {
        return $this->mode($tenant)->filledParts($tenant, $secret);
    }

    private function count(Tenant $tenant, User $by): void
    {
        $key = 'vault-shown|'.$by->getKey();
        if (RateLimiter::tooManyAttempts($key, (int) config('vault.hourly_cap', 60))) {
            throw ValidationException::withMessages(['secret' => 'You have shown a lot of secrets in the last hour. Try again later.']);
        }
        $count = RateLimiter::hit($key, 3600);
        if ($count >= (int) config('vault.notify_after', 25) && Cache::add('vault-shown-told|'.$by->getKey(), true, 3600)) {
            Notification::send($tenant->admins()->get(), new ManySecretsShown($tenant, $by, $count));
        }
    }

    /** Secrets this person showed or copied since a date, for changing them after they leave. @return list<int> */
    public static function shownBy(User $user, \DateTimeInterface $since): array
    {
        return Activity::withoutGlobalScope(TenantScope::class)->where('tenant_id', $user->tenant_id)
            ->where('causer_type', $user->getMorphClass())->where('causer_id', $user->getKey())
            ->whereIn('event', ['secret_shown', 'secret_copied'])->where('created_at', '>=', $since)
            ->where('subject_type', (new Secret)->getMorphClass())->distinct()->pluck('subject_id')->all();
    }

    /** Saves a copy of a device's config. Copies past the company's number are deleted, oldest first. */
    public function saveConfig(?Actor $actor, Tenant $tenant, Asset $asset, ?string $text, ?string $ciphertext, ?string $note, ?Change $change, ?string $role, User $by, ?string $publicId = null): DeviceConfig
    {
        self::authorize($actor);
        $config = new DeviceConfig;
        $config->public_id = $publicId ?? PublicId::generateUnique(DeviceConfig::class, DeviceConfig::PUBLIC_ID_PREFIX);
        $config->organization_id = $asset->organization_id;
        $config->asset_id = $asset->getKey();
        $this->mode($tenant)->sealConfig($tenant, $config, $text, $ciphertext);
        $config->note = $note;
        $config->change_id = $change?->getKey();
        $config->change_role = $change ? ($role === 'after' ? 'after' : 'before') : null;
        $config->created_by_user_id = $by->getKey();
        $config->save();
        Audit::record('vault', 'config_saved', $asset, ['copy' => $config->public_id]);

        DeviceConfig::withoutGlobalScope(OrganizationScope::class)->where('asset_id', $asset->getKey())->orderByDesc('id')
            ->skip(DeviceConfig::keptFor($tenant))->take(PHP_INT_MAX)->get()->each->delete();

        return $config;
    }

    /** One copy's text (or what the browser sealed), counted and recorded like showing a secret. */
    public function readConfig(Tenant $tenant, DeviceConfig $config, User $by): string
    {
        $this->count($tenant, $by);
        Audit::record('vault', 'config_shown', $config->asset, ['copy' => $config->public_id]);

        return $this->mode($tenant)->openConfig($tenant, $config);
    }

    private function mode(Tenant $tenant): VaultMode
    {
        return $this->modes->for($tenant) ?? throw new RuntimeException('The Vault is off, or its mode is not installed.');
    }
}
