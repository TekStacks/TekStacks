@php
    $tenancy = app(\App\Tenancy\Tenancy::class);
    $user = auth()->user();
    // Core items take positions 10, 20, 30... in the order listed, whoever can see them, so a package item's position
    // always lands in the same place.
    $positioned = fn (array $items) => collect($items)->values()->map(fn ($item, $i) => $item + ['position' => ($i + 1) * 10]);
    $registered = app(\App\Navigation\NavigationRegistry::class)->visible(\App\Navigation\Menu::Company, $tenancy->tenant(), $user);
    $withPackages = fn ($core, string $group) => $core->concat(($registered[$group] ?? collect())->map(fn ($item) => [
        'label' => $item->label, 'href' => $item->href(), 'active' => $item->isActive(), 'position' => $item->position,
    ]))->sortBy('position')->values();
    $main = $positioned([
        ['route' => 'tenant.home', 'icon' => 'heroicon-o-home', 'label' => 'Home'],
        ['can' => 'tasks.manage', 'route' => 'tasks.index', 'icon' => 'heroicon-o-check-circle', 'label' => 'Tasks'],
        ['route' => 'inbox', 'icon' => 'heroicon-o-envelope', 'label' => 'Inbox', 'when' => app(\App\Inbox\InboxMessages::class)->shownTo($user)],
        ['can' => 'incoming.review', 'route' => 'incoming.index', 'icon' => 'heroicon-o-inbox-arrow-down', 'label' => 'Incoming updates', 'component' => \App\Livewire\Imports\IncomingUpdatesLink::class],
    ])->filter(fn ($item) => ($item['when'] ?? true) && (! isset($item['can']) || $user->can($item['can'])))
        ->map(fn ($item) => $item + ['href' => route($item['route']), 'active' => request()->routeIs($item['route'])])
        ->concat(($registered['Main'] ?? collect())->map(fn ($item) => [
            'label' => $item->label, 'icon' => $item->icon, 'href' => $item->href(), 'active' => $item->isActive(),
            'position' => $item->position, 'component' => $item->component,
        ]))->sortBy('position')->values();
    $configure = $positioned([
        ['can' => 'catalog.manage', 'route' => 'configure.statuses', 'label' => 'Statuses'],
        ['can' => 'catalog.manage', 'route' => 'configure.catalog', 'params' => 'types', 'label' => 'Types'],
        ['can' => 'catalog.manage', 'route' => 'configure.catalog', 'params' => 'makes', 'label' => 'Makes'],
        ['can' => 'catalog.manage', 'route' => 'configure.list', 'params' => 'locations', 'label' => 'Locations'],
        ['can' => 'catalog.manage', 'route' => 'configure.list', 'params' => 'departments', 'label' => 'Departments'],
        ['can' => 'catalog.manage', 'route' => 'configure.list', 'params' => 'accessories', 'label' => 'Accessories'],
        ['can' => 'catalog.manage', 'route' => 'configure.vendors', 'label' => 'Vendors'],
        ['can' => 'assets.create', 'route' => 'configure.device-models', 'label' => 'Device models'],
        ['can' => 'catalog.manage', 'route' => 'custom-fields.index', 'label' => 'Custom fields'],
        ['can' => 'checklists.templates', 'route' => 'configure.checklists', 'label' => 'Checklist templates', 'when' => $tenancy->tenant()->hasFeature(\App\Features\Feature::Checklists)],
        ['can' => 'tags.manage', 'route' => 'tag-series.index', 'label' => 'Tag series'],
        ['can' => 'tags.manage', 'route' => 'configure.labels', 'label' => 'Label templates', 'when' => $tenancy->tenant()->hasFeature(\App\Features\Feature::LabelTemplates)],
    ])->filter(fn ($item) => ($item['when'] ?? true) && $user->can($item['can']));
    $configure = $withPackages($configure, 'Configure');
    $administration = $positioned([
        ['can' => 'users.manage', 'route' => 'users.index', 'label' => 'Users'],
        ['can' => 'users.manage', 'route' => 'roles.index', 'label' => 'Roles'],
        ['can' => 'settings.manage', 'route' => 'settings', 'label' => 'Settings'],
        ['can' => 'settings.manage', 'route' => 'settings.data-export', 'label' => 'Data export'],
        ['can' => 'settings.manage', 'route' => 'settings.vault', 'label' => 'Vault settings', 'when' => $tenancy->tenant()->hasFeature(\App\Features\Feature::Vault)],
        ['can' => 'settings.manage', 'route' => 'settings.api-tokens', 'label' => 'API tokens'],
        ['can' => 'settings.manage', 'route' => 'settings.packages', 'label' => 'Packages', 'when' => app(\App\Admin\Packages::class)->inCompanySettings()],
        ['can' => 'settings.manage', 'route' => 'settings.sign-in', 'label' => 'Sign in', 'when' => \App\Auth\Oidc\OidcProvider::onThisInstall(), 'position' => 73],
        // Mail takes 75 and Storage keeps 80; 90 is Billing's, from the billing package.
        ['can' => 'settings.manage', 'route' => 'settings.mail', 'label' => 'Mail', 'when' => app(\App\Mail\MailSettingsVisibility::class)->shown(), 'position' => 75],
        // Backups, the install's nightly backup (#544): only where the install serves one company.
        ['can' => 'settings.manage', 'route' => 'settings.backups', 'label' => 'Backups', 'when' => app(\App\Backup\NightlyBackup::class)->offered(), 'position' => 77],
        ['can' => 'settings.manage', 'route' => 'settings.updates', 'label' => 'Updates', 'when' => app(\App\Install\ReleaseCheck::class)->offered(), 'position' => 78],
        ['can' => 'settings.manage', 'route' => 'settings.ip-location', 'label' => 'IP location', 'position' => 79],
        ['can' => 'settings.manage', 'route' => 'storage.settings', 'label' => 'Storage', 'when' => $tenancy->tenant()->hasFeature(\App\Features\Feature::OwnStorage), 'position' => 80],
        ['can' => 'sources.manage', 'route' => 'settings.sources', 'label' => 'Sources', 'position' => 65],
        ['can' => 'audit.view', 'route' => 'activity.index', 'label' => 'Activity', 'position' => 100],
    ])->filter(fn ($item) => ($item['when'] ?? true) && $user->can($item['can']));
    $administration = $withPackages($administration, 'Administration');
    $resources = collect([
        ['label' => 'Help guides', 'icon' => 'heroicon-o-book-open', 'href' => app(\App\Support\SiteLinks::class)->help(), 'active' => false, 'newTab' => true, 'position' => 20],
        ['label' => 'DNS report', 'icon' => 'heroicon-o-globe-alt', 'href' => route('resources.dns'), 'active' => request()->routeIs('resources.dns'), 'position' => 25],
        ['label' => 'Whois', 'icon' => 'heroicon-o-identification', 'href' => route('resources.whois'), 'active' => request()->routeIs('resources.whois'), 'position' => 30],
        ['label' => 'Mail check', 'icon' => 'heroicon-o-envelope', 'href' => route('resources.mail-check'), 'active' => request()->routeIs('resources.mail-check'), 'position' => 40],
        ['label' => 'IP lookup', 'icon' => 'heroicon-o-map-pin', 'href' => route('resources.ip-lookup'), 'active' => request()->routeIs('resources.ip-lookup'), 'position' => 50],
        ['label' => 'Lookup history', 'icon' => 'heroicon-o-clock', 'href' => route('resources.history'), 'active' => request()->routeIs('resources.history'), 'position' => 55],
    ])
        ->concat(($registered['Resources'] ?? collect())->map(fn ($item) => [
            'label' => $item->label, 'icon' => $item->icon, 'href' => $item->href(), 'active' => $item->isActive(),
            'position' => $item->position, 'component' => $item->component,
        ]))->sortBy('position')->values();
    $packageGroups = $registered->except(['Main', 'Configure', 'Administration', 'Resources']);
    $stacks = \App\Dashboard\Stacks::forSidebar($user);
    $logos = \App\Branding\CompanyLogo::urls($tenancy->tenant());
    $groups = array_filter([
        ['title' => 'Configure', 'icon' => 'heroicon-o-cog-6-tooth', 'items' => $configure],
        ['title' => 'Administration', 'icon' => 'heroicon-o-shield-check', 'items' => $administration],
    ], fn ($group) => $group['items']->isNotEmpty());
    $isCurrent = fn (array $item) => $item['active'] ?? request()->routeIs($item['route']) && (! isset($item['params']) || in_array($item['params'], [request()->route('list'), request()->route('kind')], true));
@endphp

<div class="min-w-fit">
    <div class="fixed inset-0 bg-gray-900/30 z-40 lg:hidden lg:z-auto transition-opacity duration-200"
         :class="sidebarOpen ? 'opacity-100' : 'opacity-0 pointer-events-none'" aria-hidden="true" x-cloak></div>

    <nav id="sidebar" aria-label="Main"
         class="flex lg:flex! flex-col absolute z-40 left-0 top-0 lg:static lg:left-auto lg:top-auto max-lg:-translate-x-64 lg:translate-x-0 h-[100dvh] overflow-y-scroll lg:overflow-y-auto no-scrollbar w-64 lg:w-20 lg:sidebar-expanded:!w-64 shrink-0 bg-white dark:bg-gray-800 p-4 transition-all duration-200 ease-in-out rounded-r-2xl shadow-sm"
         :class="sidebarOpen ? 'max-lg:translate-x-0!' : ''"
         @click.outside="sidebarOpen = false" @keydown.escape.window="sidebarOpen = false">

        <div class="flex items-center gap-3 mb-8 pr-3 sm:px-2 lg:px-0 lg:sidebar-expanded:px-2">
            <button class="lg:hidden text-gray-500 hover:text-gray-400" @click.stop="sidebarOpen = ! sidebarOpen" aria-controls="sidebar" :aria-expanded="sidebarOpen">
                <span class="sr-only">Close menu</span>
                <svg class="w-6 h-6 fill-current" viewBox="0 0 24 24" aria-hidden="true"><path d="M10.7 18.7l1.4-1.4L7.8 13H20v-2H7.8l4.3-4.3-1.4-1.4L4 12z" /></svg>
            </button>
            <a class="flex min-w-0 flex-1 items-center gap-2" href="{{ route('tenant.home') }}" title="{{ $tenancy->tenant()->shortName() }}"
               x-data="{ logos: @js($logos) }" x-on:logo-changed.window="logos = $event.detail.logos">
                <span x-show="logos.wide_light" @unless ($logos['wide_light']) style="display: none" @endunless class="w-full lg:hidden lg:sidebar-expanded:block">
                    <img x-bind:src="logos.wide_light" @if ($logos['wide_light']) src="{{ $logos['wide_light'] }}" @endif alt="{{ $tenancy->tenant()->name }}" class="block h-auto max-h-14 w-auto max-w-full object-contain object-left dark:hidden" data-logo="wide_light">
                    <img x-bind:src="logos.wide_dark" @if ($logos['wide_dark']) src="{{ $logos['wide_dark'] }}" @endif alt="{{ $tenancy->tenant()->name }}" class="hidden h-auto max-h-14 w-auto max-w-full object-contain object-left dark:block" data-logo="wide_dark">
                </span>
                <span x-show="logos.wide_light" @unless ($logos['wide_light']) style="display: none" @endunless class="hidden w-full justify-center lg:flex lg:sidebar-expanded:hidden">
                    <img x-bind:src="logos.square_light" @if ($logos['square_light']) src="{{ $logos['square_light'] }}" @endif alt="{{ $tenancy->tenant()->name }}" class="h-10 w-10 shrink-0 object-contain dark:hidden" data-logo="square_light">
                    <img x-bind:src="logos.square_dark" @if ($logos['square_dark']) src="{{ $logos['square_dark'] }}" @endif alt="{{ $tenancy->tenant()->name }}" class="hidden h-10 w-10 shrink-0 object-contain dark:block" data-logo="square_dark">
                </span>
                <span x-show="! logos.wide_light" @if ($logos['wide_light']) style="display: none" @endif class="contents">
                    <x-logo :wordmark="false" class="lg:ml-2.5 lg:sidebar-expanded:ml-0.5" data-logo="default" />
                    <span class="text-xl font-bold text-gray-800 dark:text-gray-100 lg:hidden lg:sidebar-expanded:block">TekStacks</span>
                </span>
            </a>
        </div>

        @php $accountBanner = app(\App\Accounts\AccountStatus::class)->banner($tenancy->tenant(), $user); @endphp
        @if ($accountBanner?->sidebar)
            <div class="mb-8 rounded-lg bg-blue-50 dark:bg-blue-900/30 p-3 lg:hidden lg:sidebar-expanded:block">
                <p class="text-sm font-semibold text-blue-800 dark:text-blue-200">{{ $accountBanner->title }}</p>
                <p class="text-sm text-blue-700 dark:text-blue-300">{{ $accountBanner->message }}</p>
                <a class="mt-2 block rounded-md bg-blue-600 px-3 py-1.5 text-center text-sm font-medium text-white hover:bg-blue-700" href="{{ $accountBanner->url }}">{{ $accountBanner->link }}</a>
            </div>
        @endif

        <div class="space-y-8">
            <div>
                <h3 class="text-xs uppercase text-gray-400 dark:text-gray-500 font-semibold pl-3">
                    <span class="hidden lg:block lg:sidebar-expanded:hidden text-center w-6" aria-hidden="true">&bull;&bull;&bull;</span>
                    <span class="lg:hidden lg:sidebar-expanded:block">{{ $tenancy->tenant()->managesClients() ? ($tenancy->viewingAllOrganizations() ? 'All clients' : $tenancy->organization()->name) : $tenancy->tenant()->name }}</span>
                </h3>
                <ul class="mt-3">
                    @foreach ($main as $item)
                        @if ($item['component'] ?? null)
                            @livewire($item['component'], ['active' => $item['active']], key('nav-'.$item['component']))
                        @else
                            <x-app.sidebar-link :href="$item['href']" :icon="$item['icon']" :active="$item['active']">{{ $item['label'] }}</x-app.sidebar-link>
                        @endif
                    @endforeach
                </ul>
            </div>

            @if ($stacks)
                <div>
                    <div class="flex items-center justify-between pr-1">
                        <h3 class="text-xs uppercase text-gray-400 dark:text-gray-500 font-semibold pl-3">
                            <span class="hidden lg:block lg:sidebar-expanded:hidden text-center w-6" aria-hidden="true">&bull;&bull;&bull;</span>
                            <span class="lg:hidden lg:sidebar-expanded:block">My Stacks</span>
                        </h3>
                        <span class="flex items-center gap-0.5 lg:hidden lg:sidebar-expanded:flex">
                            <button type="button" class="rounded p-1 text-gray-400 hover:bg-gray-100 hover:text-gray-600 dark:text-gray-500 dark:hover:bg-gray-700/50 dark:hover:text-gray-300"
                                    x-on:click="$dispatch('sidebar-groups', { open: true })" aria-label="Expand all groups" title="Expand all">
                                <x-filament::icon icon="heroicon-m-chevron-double-down" class="h-4 w-4" />
                            </button>
                            <button type="button" class="rounded p-1 text-gray-400 hover:bg-gray-100 hover:text-gray-600 dark:text-gray-500 dark:hover:bg-gray-700/50 dark:hover:text-gray-300"
                                    x-on:click="$dispatch('sidebar-groups', { open: false })" aria-label="Collapse all groups" title="Collapse all">
                                <x-filament::icon icon="heroicon-m-chevron-double-up" class="h-4 w-4" />
                            </button>
                        </span>
                    </div>
                    <ul class="mt-3">
                        @foreach ($stacks as $stack)
                            <x-app.sidebar-group :label="$stack['name']" :icon="$stack['icon']" :active="collect($stack['links'])->contains('active', true)">
                                @foreach ($stack['links'] as $link)
                                    <x-app.sidebar-sublink :href="$link['href']" :active="$link['active']">{{ $link['label'] }}</x-app.sidebar-sublink>
                                @endforeach
                            </x-app.sidebar-group>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div>
                <h3 class="text-xs uppercase text-gray-400 dark:text-gray-500 font-semibold pl-3">
                    <span class="hidden lg:block lg:sidebar-expanded:hidden text-center w-6" aria-hidden="true">&bull;&bull;&bull;</span>
                    <span class="lg:hidden lg:sidebar-expanded:block">Resources</span>
                </h3>
                <ul class="mt-3">
                    @foreach ($resources as $item)
                        @if ($item['component'] ?? null)
                            @livewire($item['component'], ['active' => $item['active']], key('nav-'.$item['component']))
                        @else
                            <x-app.sidebar-link :href="$item['href']" :icon="$item['icon']" :active="$item['active']" :new-tab="$item['newTab'] ?? false">{{ $item['label'] }}</x-app.sidebar-link>
                        @endif
                    @endforeach
                </ul>
            </div>

            @foreach ($packageGroups as $title => $items)
                <div>
                    <h3 class="text-xs uppercase text-gray-400 dark:text-gray-500 font-semibold pl-3">
                        <span class="hidden lg:block lg:sidebar-expanded:hidden text-center w-6" aria-hidden="true">&bull;&bull;&bull;</span>
                        <span class="lg:hidden lg:sidebar-expanded:block">{{ $title }}</span>
                    </h3>
                    <ul class="mt-3">
                        @foreach ($items as $item)
                            @if ($item->component)
                                @livewire($item->component, ['active' => $item->isActive()], key('nav-'.$item->component))
                            @else
                                <x-app.sidebar-link :href="$item->href()" :icon="$item->icon" :active="$item->isActive()">{{ $item->label }}</x-app.sidebar-link>
                            @endif
                        @endforeach
                    </ul>
                </div>
            @endforeach

            @foreach ($groups as $group)
                <div>
                    <h3 class="text-xs uppercase text-gray-400 dark:text-gray-500 font-semibold pl-3">
                        <span class="hidden lg:block lg:sidebar-expanded:hidden text-center w-6" aria-hidden="true">&bull;&bull;&bull;</span>
                        <span class="lg:hidden lg:sidebar-expanded:block">{{ $group['title'] }}</span>
                    </h3>
                    <ul class="mt-3">
                        <x-app.sidebar-group :label="$group['title']" :icon="$group['icon']" :active="$group['items']->contains($isCurrent)">
                            @foreach ($group['items'] as $item)
                                <x-app.sidebar-sublink :href="$item['href'] ?? route($item['route'], $item['params'] ?? [])" :active="$isCurrent($item)">{{ $item['label'] }}</x-app.sidebar-sublink>
                            @endforeach
                        </x-app.sidebar-group>
                    </ul>
                </div>
            @endforeach
        </div>

        {{-- Groups the person left open, open before first paint; Alpine keeps them so from here. --}}
        <script>
            (() => {
                let open = {};
                try { open = JSON.parse(localStorage.getItem('sidebar-groups') || '{}') } catch (e) {}
                document.querySelectorAll('#sidebar [data-sidebar-group]').forEach(li => {
                    if (open[li.dataset.sidebarGroup] === true) li.querySelector('[data-sidebar-group-list]')?.classList.remove('hidden');
                });
            })();
        </script>
    </nav>
</div>
