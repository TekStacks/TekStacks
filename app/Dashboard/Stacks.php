<?php

namespace App\Dashboard;

use App\Assets\AssetStatus;
use App\Features\Feature;
use App\Models\Asset;
use App\Models\Change;
use App\Models\Checklist;
use App\Models\Circuit;
use App\Models\DocPage;
use App\Models\Employee;
use App\Models\File;
use App\Models\Link;
use App\Models\Organization;
use App\Models\Rack;
use App\Models\Secret;
use App\Models\Service;
use App\Models\Software;
use App\Models\Subnet;
use App\Models\User;
use App\Models\VirtualMachine;
use App\Models\Vlan;
use App\Models\WarrantyContract;
use App\Renewals\Renewals;
use App\Slots\Slot;
use App\Slots\SlotRegistry;
use App\Tenancy\Tenancy;
use App\Vault\Vault;
use Closure;
use Illuminate\Support\Facades\Route;

/**
 * The app's stacks, as its sidebar groups and dashboard cards. A stack shows only the pages the plan includes and the
 * person may open; a stack with none is left out, so nobody sees what they cannot use. A page marked menuOnly shows in
 * the sidebar and has no part in the dashboard cards.
 */
final class Stacks
{
    /** Each stack's name, in the order the sidebar and dashboard show them; the marketing site uses the same names. */
    private const NAMES = [
        'assets' => 'Assets',
        'documentation' => 'Documentation',
        'infrastructure' => 'Infrastructure',
        'software' => 'Software and renewals',
        'people' => 'People and access',
        'msp' => 'For MSPs',
    ];

    private const ICONS = [
        'assets' => 'heroicon-o-computer-desktop',
        'documentation' => 'heroicon-o-book-open',
        'infrastructure' => 'heroicon-o-globe-alt',
        'software' => 'heroicon-o-key',
        'people' => 'heroicon-o-users',
        'msp' => 'heroicon-o-building-office-2',
    ];

    /** @return array<string, string> each stack's name by its key, in order */
    public static function names(): array
    {
        return self::NAMES;
    }

    /**
     * Each stack with the pages this person can open, in order.
     *
     * @return list<array{key: string, name: string, icon: string, links: list<array{label: string, href: string, active: bool}>}>
     */
    public static function forSidebar(User $user): array
    {
        return collect(self::definitions($user))->map(fn (array $stack) => [
            'key' => $stack['key'], 'name' => $stack['name'], 'icon' => $stack['icon'],
            'links' => collect($stack['links'])->map(fn (array $l) => ['label' => $l['label'], 'href' => route($l['route'], $l['params'] ?? []), 'active' => is_bool($l['active']) ? $l['active'] : request()->routeIs(...(array) $l['active'])])->all(),
        ])->all();
    }

    /**
     * Each stack with its numbers, worked out only for the pages this person can open.
     *
     * @return list<array{key: string, name: string, icon: string, href: string, numbers: list<array{label: string, value: string, href: ?string, tone: ?string}>}>
     */
    public static function forDashboard(User $user): array
    {
        return collect(self::definitions($user, withMenuOnly: false))->map(fn (array $stack) => [
            'key' => $stack['key'], 'name' => $stack['name'], 'icon' => $stack['icon'],
            'href' => route($stack['links'][0]['route'], $stack['links'][0]['params'] ?? []),
            'numbers' => collect($stack['numbers'])->map(function (array $n) {
                $value = ($n['value'])();

                return ['label' => $n['label'], 'value' => is_int($value) ? number_format($value) : (string) $value, 'href' => $n['href'] ?? null,
                    'tone' => is_int($value) && $value > 0 ? ($n['tone'] ?? null) : null];
            })->all(),
        ])->all();
    }

    /**
     * @param  bool  $withMenuOnly  whether to include the pages that show in the sidebar alone
     * @return list<array{key: string, name: string, icon: string, links: list<array<string, mixed>>, numbers:
     * list<array<string, mixed>>}>
     */
    private static function definitions(User $user, bool $withMenuOnly = true): array
    {
        $tenant = app(Tenancy::class)->tenant();
        $has = fn (Feature $feature, string $permission) => $tenant->hasFeature($feature) && $user->can($permission);
        $count = fn (string $class, ?Closure $query = null) => fn () => tap($class::query(), fn ($q) => $query && $query($q))->count();
        // Locations and departments share one route, told apart by its list.
        $onList = fn (string $list) => request()->routeIs('configure.list') && request()->route('list') === $list;

        $stacks = [
            'assets' => [
                [$user->can('create', Asset::class), 'Add new', 'assets.create', null, 'assets.create'],
                [$user->can('viewAny', Asset::class), 'Search', 'assets.lookup', null, 'assets.lookup'],
                [$user->can('viewAny', Asset::class), 'View all', 'assets.index', null, ['assets.index', 'assets.show', 'assets.edit'], [
                    ['label' => 'Available', 'value' => $count(Asset::class, fn ($q) => $q->where('status', AssetStatus::InStock->value))],
                    ['label' => 'Labels not printed', 'value' => $count(Asset::class, fn ($q) => $q->active()->whereNull('label_printed_at')), 'tone' => 'text-yellow-500'],
                ]],
                [$user->can('viewAny', Asset::class), 'Unreturned', 'assets.unreturned', null, 'assets.unreturned'],
                [$user->can('viewAny', Asset::class), 'Warranty contracts', 'warranty-contracts.index', null, 'warranty-contracts.*', [
                    ['label' => 'Warranty contracts', 'value' => $count(WarrantyContract::class)],
                ]],
            ],
            'documentation' => [
                [$has(Feature::Documentation, 'docs.view'), 'Documentation', 'docs.index', null, 'docs.*', [
                    ['label' => 'Pages', 'value' => $count(DocPage::class, fn ($q) => $q->ownedHere()->active())],
                    ['label' => 'Changed this week', 'value' => $count(DocPage::class, fn ($q) => $q->ownedHere()->active()->where('updated_at', '>=', now()->subWeek()))],
                ]],
                // Beside Documentation, on every plan and for everyone.
                [true, 'Links', 'links.index', null, 'links.*', [
                    ['label' => 'Links', 'value' => $count(Link::class, fn ($q) => $q->active())],
                ]],
                [$has(Feature::ChangeLog, 'changes.view'), 'Change management', 'changes.index', null, 'changes.*', [
                    ['label' => 'Planned changes', 'value' => $count(Change::class, fn ($q) => $q->where('status', 'planned')), 'tone' => 'text-yellow-500'],
                ]],
                [$has(Feature::Files, 'files.view'), 'Files', 'files.index', null, 'files.*', [
                    ['label' => 'Files and snippets', 'value' => $count(File::class, fn ($q) => $q->active())],
                ]],
                [Vault::on($tenant) && ($user->can('secrets.view') || $user->can('secrets.manage')), 'Vault', 'vault.index', null, 'vault.*', [
                    ['label' => 'Secrets', 'value' => $count(Secret::class)],
                ]],
            ],
            'infrastructure' => [
                // On every plan.
                [$user->can('catalog.manage'), 'Locations', 'configure.list', ['list' => 'locations'], $onList('locations') || request()->routeIs('locations.show'), 'menuOnly' => true],
                [$has(Feature::Network, 'network.view'), 'Rooms', 'network.rooms', null, ['network.rooms', 'network.rooms.*'], 'menuOnly' => true],
                [$has(Feature::Network, 'network.view'), 'Racks', 'network.racks', null, 'network.racks*', [
                    ['label' => 'Racks', 'value' => $count(Rack::class)],
                ]],
                [$has(Feature::Network, 'network.view'), 'Subnets', 'network.subnets', null, 'network.subnets*', [
                    ['label' => 'Subnets', 'value' => $count(Subnet::class)],
                ]],
                [$has(Feature::Network, 'network.view'), 'VLANs', 'network.vlans', null, 'network.vlans', [
                    ['label' => 'VLANs', 'value' => $count(Vlan::class)],
                ]],
                [$has(Feature::Network, 'network.view'), 'Circuits', 'network.circuits', null, 'network.circuits*', [
                    ['label' => 'Circuits', 'value' => $count(Circuit::class)],
                ]],
                [$has(Feature::Network, 'network.view'), 'Private networks', 'network.private-networks', null, 'network.private-networks', 'menuOnly' => true],
                [$has(Feature::Network, 'network.view'), 'Circuit map', 'network.circuit-map', null, 'network.circuit-map', []],
                // On every plan.
                [$user->can('network.view'), 'Clusters', 'network.clusters', null, 'network.clusters*', []],
                [$user->can('network.view'), 'Virtual machines', 'network.vms', null, 'network.vms*', [
                    ['label' => 'Virtual machines', 'value' => $count(VirtualMachine::class, fn ($q) => $q->active())],
                ]],
            ],
            'software' => [
                [$user->can('assets.view'), 'Renewals', 'renewals.index', null, 'renewals.*', [
                    ['label' => 'Renewing in 30 days', 'value' => fn () => app(Renewals::class)->between(today(), today()->addDays(30), $user)->count(), 'tone' => 'text-yellow-500'],
                ]],
                [$has(Feature::Services, 'services.view'), 'Services', 'services.index', null, 'services.*', [
                    ['label' => 'Services', 'value' => $count(Service::class)],
                ]],
                [$has(Feature::Licenses, 'licenses.view'), 'Software', 'software.index', null, 'software.*', [
                    ['label' => 'Software', 'value' => $count(Software::class)],
                ]],
                // On every plan.
                [$user->can('catalog.manage'), 'Vendors', 'configure.vendors', null, ['configure.vendors', 'vendors.show'], 'menuOnly' => true],
            ],
            'people' => [
                [$user->can('viewAny', Employee::class), 'Employees', 'employees.index', null, 'employees.*', [
                    ['label' => 'Employees', 'value' => $count(Employee::class, fn ($q) => $q->current())],
                    // Figures packages add (App\Slots\SlotRegistry).
                    ...app(SlotRegistry::class)->figures(Slot::EmployeesCard, $tenant, $user),
                ]],
                // On every plan.
                [$user->can('catalog.manage'), 'Departments', 'configure.list', ['list' => 'departments'], $onList('departments'), 'menuOnly' => true],
                [$has(Feature::Checklists, 'checklists.view'), 'Checklists', 'checklists.index', null, 'checklists.*', [
                    ['label' => 'Open checklists', 'value' => $count(Checklist::class, fn ($q) => $q->open()), 'tone' => 'text-yellow-500'],
                ]],
            ],
            'msp' => [
                // The Clients pages come from the Clients package.
                [$tenant->managesClients() && $user->can('organizations.manage') && Route::has('clients.index'), 'Clients', 'clients.index', null, 'clients.*', [
                    ['label' => 'Clients', 'value' => fn () => Organization::count() - 1],
                ]],
            ],
        ];

        return collect(self::NAMES)->map(function (string $name, string $key) use ($stacks, $withMenuOnly) {
            $rows = array_values(array_filter($stacks[$key], fn (array $row) => $row[0] && ($withMenuOnly || ! ($row['menuOnly'] ?? false))));

            return [
                'key' => $key, 'name' => $name, 'icon' => self::ICONS[$key],
                'links' => array_map(fn (array $row) => ['label' => $row[1], 'route' => $row[2], 'params' => $row[3] ?? [], 'active' => $row[4]], $rows),
                'numbers' => array_merge(...array_map(fn (array $row) => array_map(fn (array $n) => [...$n, 'href' => route($row[2], $row[3] ?? [])], $row[5] ?? []), $rows)),
            ];
        })->filter(fn (array $stack) => $stack['links'] !== [])->values()->all();
    }
}
