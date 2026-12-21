<?php

namespace App\Modules;

use App\Modules\Contracts\Module;
use Illuminate\Container\Container;
use InvalidArgumentException;

/**
 * Base for the core's per-type module registries.
 *
 * Each extension point is a concrete registry bound once in the container. Packages register into it from their service
 * provider's boot(); the core reads it with has(), get(), all() and labels(). Keys are compared without regard to case.
 *
 * @api
 *
 * @template T of Module
 */
abstract class AbstractModuleRegistry
{
    /**
     * @var array<string, T>
     */
    protected array $modules = [];

    /**
     * The noun used in error messages, such as `Package`.
     */
    abstract protected function moduleLabel(): string;

    /**
     * @param  T  $module
     *
     * @throws IncompatibleModule When the running core is outside the module's core range.
     * @throws DuplicateModule When another module is already registered under the same key.
     */
    public function register(Module $module): static
    {
        $core = Container::getInstance()->make(CoreVersion::class);

        if (! $core->satisfies($module->coreVersion())) {
            throw IncompatibleModule::for($module, $core);
        }

        $key = $this->normalize($module->key());

        if (array_key_exists($key, $this->modules)) {
            throw new DuplicateModule(sprintf(
                "%s '%s' is already registered by %s; %s cannot register under the same key.",
                $this->moduleLabel(),
                $key,
                $this->modules[$key]->label(),
                $module->label(),
            ));
        }

        $this->modules[$key] = $module;

        return $this;
    }

    public function has(string $key): bool
    {
        return array_key_exists($this->normalize($key), $this->modules);
    }

    /**
     * @return T
     *
     * @throws InvalidArgumentException When nothing is registered under the key.
     */
    public function get(string $key): Module
    {
        return $this->modules[$this->normalize($key)]
            ?? throw new InvalidArgumentException("{$this->moduleLabel()} '{$key}' is not registered.");
    }

    /**
     * Every registered module, by key, in the order they registered.
     *
     * @return array<string, T>
     */
    public function all(): array
    {
        return $this->modules;
    }

    /**
     * Every registered module's label, by key.
     *
     * @return array<string, string>
     */
    public function labels(): array
    {
        return array_map(fn (Module $module) => $module->label(), $this->modules);
    }

    protected function normalize(string $key): string
    {
        return strtolower(trim($key));
    }
}
