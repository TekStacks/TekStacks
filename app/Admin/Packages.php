<?php

namespace App\Admin;

use App\Auth\PlatformStaff;
use App\Models\Package;
use App\Models\PackageSetting;
use App\Models\User;
use App\Modules\ModuleRegistry;
use App\Modules\Setting;
use App\Tenancy\SingleTenantResolver;
use App\Tenancy\TenantResolver;
use App\Writes\Authorize;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

/**
 * Installed packages turned on and off and configured, for the whole installation. On tekstacks.com staff do it on the
 * admin site, where being a platform admin is the permission. Self-hosted, the one company's Admin does it in Settings
 * with `settings.manage`. Enabling and disabling are audited by Package, and each changed setting by PackageSetting,
 * naming whoever is signed in.
 */
final class Packages
{
    public function __construct(private ModuleRegistry $registry) {}

    /**
     * Whether a company manages packages in its own Settings: only under the core's single tenant default, where the
     * installation is the one company. Any other resolver (tekstacks.com's subdomain chain, a decorator, a package's
     * own) keeps them the platform admin's, so a company Admin never writes them for every company.
     */
    public function inCompanySettings(): bool
    {
        return app(TenantResolver::class) instanceof SingleTenantResolver;
    }

    public function enable(PlatformStaff|User $actor, string $key): Package
    {
        $this->authorize($actor);

        return $this->turn($key, true);
    }

    /** The package's features become unavailable; its settings are kept for when it is enabled again. */
    public function disable(PlatformStaff|User $actor, string $key): Package
    {
        $this->authorize($actor);

        return $this->turn($key, false);
    }

    /**
     * Saves the package's settings, one row each, keyed as its manifest names them; keys the manifest does not name are
     * ignored. A sensitive value is encrypted, and left blank it keeps what is saved, since the form never shows it
     * back. Each changed setting is audited by its model, a sensitive one without its value.
     *
     * @param  array<string, mixed>  $data  values keyed by setting key
     * @return list<string> the keys of the settings that changed
     */
    public function saveSettings(PlatformStaff|User $actor, string $key, array $data): array
    {
        $this->authorize($actor);
        $module = $this->registry->get($key);
        $key = strtolower(trim($module->key()));
        $manifest = collect($module->settings())->keyBy(fn (Setting $setting) => $setting->key);

        Validator::make($data, $manifest->mapWithKeys(fn (Setting $setting) => [$setting->key => ['nullable', 'string', 'max:2000']])->all())->validate();

        return DB::transaction(function () use ($key, $manifest, $data) {
            $changed = [];
            foreach ($manifest as $setting) {
                $value = filled($data[$setting->key] ?? null) ? trim((string) $data[$setting->key]) : null;
                if ($setting->sensitive && $value === null) {
                    continue;
                }

                $row = PackageSetting::firstOrNew(['package' => $key, 'key' => $setting->key]);
                if ($row->exists && $this->registry->setting($key, $setting->key) === $value) {
                    continue;
                }

                $row->fill([
                    'value' => $setting->sensitive ? Crypt::encryptString($value) : $value,
                    'encrypted' => $setting->sensitive,
                ])->save();
                $changed[] = $setting->key;
            }

            return $changed;
        });
    }

    /**
     * A company user needs `settings.manage`, and only where packages are the company's; a platform admin may always.
     */
    private function authorize(PlatformStaff|User $actor): void
    {
        if ($actor instanceof PlatformStaff) {
            return;
        }

        if (! $this->inCompanySettings()) {
            throw new AuthorizationException('Packages are managed by TekStacks for every company.');
        }

        Authorize::to($actor, 'settings.manage');
    }

    /** @throws InvalidArgumentException When the package is not installed, or is always on. */
    private function turn(string $key, bool $enabled): Package
    {
        $module = $this->registry->get($key);
        if ($this->registry->alwaysOn($key)) {
            throw new InvalidArgumentException("{$module->label()} is always on.");
        }
        $key = strtolower(trim($module->key()));

        return Package::updateOrCreate(['key' => $key], ['enabled' => $enabled]);
    }
}
