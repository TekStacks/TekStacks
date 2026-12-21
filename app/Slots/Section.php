<?php

namespace App\Slots;

use App\Features\FeatureKey;
use App\Models\Tenant;
use Illuminate\Contracts\Auth\Access\Authorizable;

/**
 * One section a package adds to a page through the SlotRegistry: a Livewire component, drawn as a card among the
 * page's own. It brings its own actions and its own `<x-filament-actions::modals />`.
 *
 * On the Security pages sections are drawn after the passkeys and before Signed in sessions; on the Users table, below
 * the table. Sections sort by position, lowest first, and sections at one position keep the order they were added.
 *
 * A section only hides what a person may not use: the package's routes and actions check their own permission and
 * feature.
 *
 * @api
 */
final readonly class Section
{
    /**
     * @param  string  $component  The Livewire component's name, as the package registered it, such as `widgets.section`.
     * @param  int  $position  Its place among the slot's sections, lowest first.
     * @param  string|null  $permission  The permission the signed in person must hold, such as `reports.view`.
     * @param  FeatureKey|null  $feature  The feature the company must have; a section with one never shows outside a company.
     */
    public function __construct(
        public string $component,
        public int $position = 0,
        public ?string $permission = null,
        public ?FeatureKey $feature = null,
    ) {}

    public function visibleTo(?Authorizable $user, ?Tenant $tenant = null): bool
    {
        if ($this->feature !== null && ! $tenant?->hasFeature($this->feature)) {
            return false;
        }

        return $this->permission === null || (bool) $user?->can($this->permission);
    }
}
