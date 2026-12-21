<?php

namespace App\Navigation;

use App\Models\Tenant;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Collection;

/**
 * The menu items packages add to the company sidebar and the admin sidebar. A package adds them from its service
 * provider's boot(), beside its routes:
 *
 *     $this->app->make(NavigationRegistry::class)->add(Menu::Admin, new NavigationItem(
 *         label: 'Analytics', icon: 'heroicon-o-chart-bar', route: 'admin.analytics', group: 'Platform', position: 115,
 *     ));
 *
 * Both sidebars draw the visible items beside their own.
 *
 * @api
 */
final class NavigationRegistry
{
    /**
     * @var array<string, list<NavigationItem>>
     */
    private array $items = [];

    public function add(Menu $menu, NavigationItem $item): static
    {
        $this->items[$menu->name][] = $item;

        return $this;
    }

    /**
     * The items in a menu this person sees in this company, by group in the order each group was first added, each
     * group sorted by position (items at one position keep the order they were added).
     *
     * @return Collection<string, Collection<int, NavigationItem>>
     */
    public function visible(Menu $menu, ?Tenant $tenant, ?Authorizable $user): Collection
    {
        return collect($this->items[$menu->name] ?? [])
            ->filter(fn (NavigationItem $item) => $item->visibleTo($tenant, $user))
            ->groupBy('group')
            ->map(fn (Collection $items) => $items->sortBy('position')->values());
    }
}
