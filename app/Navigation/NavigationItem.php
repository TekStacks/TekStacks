<?php

namespace App\Navigation;

use App\Features\FeatureKey;
use App\Models\Tenant;
use Illuminate\Contracts\Auth\Access\Authorizable;

/**
 * One menu item a package adds through the NavigationRegistry.
 *
 * The item joins a group the sidebar already draws when its group names one (the company sidebar's `Main`, the first
 * group, headed by the company's name, its `Resources`, where Help guides sits at 20, its `Configure` and
 * `Administration`, and the admin sidebar's `Platform`), or a group of its own, drawn after the core's groups. Inside a
 * group items sort by position; the core's own items take positions 10, 20, 30 and so on, in the order they are drawn,
 * so 15 sits between the first and the second. In `Configure` 40, 50 and 70 hold no core item.
 *
 * A live item names a Livewire component the company sidebar draws in place of the link, in `Main`, `Resources` or a
 * group of the package's own, given `active`: the item's active state, since a redraw is not on the page's route. The
 * component draws its own `<x-app.sidebar-link>`, and checks the feature and permission again on every redraw.
 *
 * An item only hides what a person may not use: the package's routes and actions check their own permission and
 * feature.
 *
 * @api
 */
final readonly class NavigationItem
{
    /**
     * @param  string  $label  What a person sees, such as `Analytics`.
     * @param  string  $icon  A Blade icon name, such as `heroicon-o-chart-bar`. Items inside a core collapsible group
     *                        (Configure, Administration) are drawn without it.
     * @param  string  $route  The route name the item links to.
     * @param  string  $group  The group the item is drawn in.
     * @param  int  $position  Its place within the group, lowest first.
     * @param  FeatureKey|null  $feature  The feature the company must have; an item with one never shows outside a company.
     * @param  string|null  $permission  The permission the signed in person must hold, such as `reports.view`.
     * @param  array<string, mixed>  $parameters  The route's parameters.
     * @param  string|list<string>|null  $activeWhen  The route name patterns that mark the item current, such as
     *                                                `admin.analytics*`; the route itself when null.
     * @param  string|null  $component  The Livewire component a live item draws in place of the link.
     */
    public function __construct(
        public string $label,
        public string $icon,
        public string $route,
        public string $group,
        public int $position = 0,
        public ?FeatureKey $feature = null,
        public ?string $permission = null,
        public array $parameters = [],
        public string|array|null $activeWhen = null,
        public ?string $component = null,
    ) {}

    /**
     * Whether the item shows to this person in this company: its feature on for the company, its permission held.
     */
    public function visibleTo(?Tenant $tenant, ?Authorizable $user): bool
    {
        if ($this->feature !== null && ! $tenant?->hasFeature($this->feature)) {
            return false;
        }

        return $this->permission === null || (bool) $user?->can($this->permission);
    }

    public function href(): string
    {
        return route($this->route, $this->parameters);
    }

    public function isActive(): bool
    {
        return request()->routeIs(...(array) ($this->activeWhen ?? $this->route));
    }
}
