<?php

namespace App\Modules\Contracts;

use App\Modules\Setting;

/**
 * A package's description of itself, registered into a module registry from the package's own service provider.
 *
 * A package implements it once and registers an instance in its provider's boot():
 *
 *     public function boot(): void
 *     {
 *         $this->app->make(\App\Modules\ModuleRegistry::class)->register(new MyModule);
 *     }
 *
 * The provider is found by Composer auto-discovery (`extra.laravel.providers` in the package's composer.json), so
 * installing the package is all it takes. Routes, migrations, views and Livewire components are added from the same
 * provider with ordinary Laravel calls.
 *
 * @api
 */
interface Module
{
    /**
     * The package's unique key: lowercase letters, digits and dashes, such as `analytics`. Keys are compared without
     * regard to case, and a second package claiming a registered key is refused. Never change it once released: stored
     * settings and enablement are keyed by it.
     */
    public function key(): string;

    /**
     * The name a person sees for the package, such as `Analytics`.
     */
    public function label(): string;

    /**
     * What the package adds, as short lowercase names the core and other packages can ask about, such as
     * `['dashboard', 'tracking']`.
     *
     * @return list<string>
     */
    public function capabilities(): array;

    /**
     * The settings the package needs, which the core stores as database rows and encrypts when a setting is sensitive.
     * Return an empty array when it needs none.
     *
     * @return list<Setting>
     */
    public function settings(): array;

    /**
     * The range of TekStacks core versions the package works with, as a Composer constraint such as `^1.10`. A core
     * outside the range refuses to boot with the package installed, naming the package, the range and the core
     * version, so a mismatch fails loudly rather than misbehaving.
     */
    public function coreVersion(): string;
}
