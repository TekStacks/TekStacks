<?php

namespace App\Modules;

use App\Models\Package;
use App\Models\PackageSetting;
use App\Modules\Contracts\AlwaysOn;
use App\Modules\Contracts\Module;
use Composer\InstalledVersions;
use Illuminate\Support\Facades\Crypt;
use ReflectionClass;

/**
 * The installed packages: every package registers here, whatever else it adds.
 *
 * A package is installed when it registers and enabled when a platform admin turns it on, or always when it declares
 * AlwaysOn; a disabled package's features are unavailable, so the core and packages ask enabled().
 *
 * @api
 *
 * @extends AbstractModuleRegistry<Module>
 */
final class ModuleRegistry extends AbstractModuleRegistry
{
    protected function moduleLabel(): string
    {
        return 'Package';
    }

    /**
     * Whether the package registered under this key is installed and enabled. A package nobody has enabled is not.
     */
    public function enabled(string $key): bool
    {
        return $this->has($key) && ($this->alwaysOn($key) || (bool) Package::where('key', $this->normalize($key))->value('enabled'));
    }

    /**
     * Whether the package registered under this key declares itself always on: listed, never enabled or disabled.
     */
    public function alwaysOn(string $key): bool
    {
        return $this->has($key) && $this->get($key) instanceof AlwaysOn;
    }

    /**
     * A saved setting's value, decrypted when it is sensitive, or null when it was never saved. The package must be
     * registered; the setting is one its manifest names.
     */
    public function setting(string $key, string $setting): ?string
    {
        $row = PackageSetting::where('package', $this->normalize($this->get($key)->key()))->where('key', $setting)->first();

        return $row?->encrypted && $row->value !== null ? Crypt::decryptString($row->value) : $row?->value;
    }

    /**
     * The installed version of the Composer package the module's class ships in, or null when it is not from one (a
     * class in the application itself, for example).
     */
    public function version(string $key): ?string
    {
        $file = realpath((string) (new ReflectionClass($this->get($key)))->getFileName());

        $root = InstalledVersions::getRootPackage()['name'];

        foreach (InstalledVersions::getInstalledPackages() as $name) {
            if ($name === $root) {
                continue;
            }
            $path = InstalledVersions::getInstallPath($name);
            $path = $path === null ? false : realpath($path);
            if ($path !== false && $file !== false && str_starts_with($file, $path.DIRECTORY_SEPARATOR)) {
                return InstalledVersions::getPrettyVersion($name);
            }
        }

        return null;
    }
}
