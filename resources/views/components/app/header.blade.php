@props(['phoneScan' => null])

@php
    $tenancy = app(\App\Tenancy\Tenancy::class);
    $organizations = $tenancy->tenant()->managesClients() ? \App\Models\Organization::orderBy('name')->get(['id', 'public_id', 'name']) : collect();
    $recent = $organizations->count() > 5
        ? collect(auth()->user()->recent_organization_ids ?? [])->map(fn ($id) => $organizations->firstWhere('id', $id))->filter()->values()
        : collect();
    $home = $organizations->isNotEmpty() ? $tenancy->tenant()->defaultOrganization() : null;
    $label = fn ($organization) => $organization->name.($home?->is($organization) ? ' (your company)' : '');
@endphp

<header class="sticky top-0 before:absolute before:inset-0 before:backdrop-blur-md max-lg:before:bg-white/90 dark:max-lg:before:bg-gray-800/90 before:-z-10 z-30 max-lg:shadow-sm lg:before:bg-gray-100/90 dark:lg:before:bg-gray-900/90">
    <div class="px-4 sm:px-6 lg:px-8">
        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 py-3.5 sm:h-16 sm:flex-nowrap sm:py-0 lg:border-b border-gray-200 dark:border-gray-700/60" data-header-row>

            <div class="flex items-center gap-3 min-w-0">
                <x-app.menu-toggle />

                @if ($organizations->count() <= 1)
                    <span class="truncate font-semibold text-gray-800 dark:text-gray-100 lg:hidden" data-short-name>{{ $tenancy->tenant()->shortName() }}</span>
                @endif
                @if ($organizations->count() > 1)
                    @php($current = $tenancy->viewingAllOrganizations() ? 'All clients' : $label($tenancy->organization()))
                    <form method="POST" action="{{ route('organization.switch') }}" class="relative min-w-0"
                          x-data="{
                              open: false, query: '', active: 0, count: 1,
                              matches(name) { return name.toLowerCase().includes(this.query.trim().toLowerCase()) },
                              options() { return [...this.$refs.list.querySelectorAll('[data-option]')].filter(el => el.offsetParent !== null) },
                              show() { this.open = true; this.query = ''; this.active = 0; this.$nextTick(() => { this.count = this.options().length; this.$refs.search.focus() }) },
                              move(step) { const n = this.options().length; if (n) { this.active = (this.active + step + n) % n; this.options()[this.active].scrollIntoView({ block: 'nearest' }) } },
                              choose(el) { if (el) { this.$refs.choice.value = el.dataset.option; this.$root.submit() } },
                          }"
                          x-effect="query; active = 0; $nextTick(() => count = options().length)"
                          @keydown.escape.window="open = false" @click.outside="open = false">
                        @csrf
                        <input type="hidden" name="organization" x-ref="choice">
                        <button type="button" id="organization-switcher" @click="open ? open = false : show()" aria-haspopup="listbox" :aria-expanded="open"
                                class="flex h-9 min-w-0 max-w-full items-center gap-2 rounded-lg border border-gray-200 bg-white pl-2.5 pr-2 text-sm shadow-xs dark:border-gray-700/60 dark:bg-gray-800">
                            <x-filament::icon icon="heroicon-o-building-office-2" class="h-4 w-4 shrink-0 text-gray-400" />
                            <span class="whitespace-nowrap text-gray-500 max-sm:sr-only dark:text-gray-400">Working in</span>
                            <span class="min-w-0 truncate font-medium text-gray-800 max-sm:sr-only sm:max-w-56 dark:text-gray-100">{{ $current }}</span>
                            <x-filament::icon icon="heroicon-m-chevron-up-down" class="h-4 w-4 shrink-0 text-gray-400" />
                        </button>
                        <div x-cloak x-show="open" x-transition.opacity
                             class="absolute left-0 top-full z-40 mt-1 w-72 max-w-[calc(100vw-2rem)] overflow-hidden rounded-lg border border-gray-200 bg-white shadow-lg dark:border-gray-700/60 dark:bg-gray-800">
                            <div class="border-b border-gray-200 p-2 dark:border-gray-700/60">
                                <label for="organization-search" class="sr-only">Find a client</label>
                                <input id="organization-search" x-ref="search" x-model="query" type="search" placeholder="Find a client" autocomplete="off"
                                       @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)" @keydown.enter.prevent="choose(options()[active])"
                                       class="form-input w-full py-1.5 text-sm">
                            </div>
                            @php($option = fn ($value, $text, $selected) => ['value' => $value, 'text' => $text, 'selected' => $selected])
                            <ul x-ref="list" role="listbox" class="max-h-80 overflow-y-auto py-1 text-sm">
                                @php($groups = array_filter([
                                    '' => [$option('all', 'All clients', $tenancy->viewingAllOrganizations())],
                                    'Recent' => $recent->map(fn ($o) => $option($o->public_id, $label($o), false))->all(),
                                    'Every client' => $organizations->map(fn ($o) => $option($o->public_id, $label($o), ! $tenancy->viewingAllOrganizations() && $tenancy->organization()->is($o)))->all(),
                                ]))
                                @foreach ($groups as $heading => $items)
                                    @if ($heading !== '')
                                        <li role="presentation" data-group="{{ $heading }}" class="px-3 pb-1 pt-2 text-xs font-semibold uppercase text-gray-400" @if ($heading === 'Recent') x-show="query === ''" @endif>{{ $heading }}</li>
                                    @endif
                                    @foreach ($items as $item)
                                        <li role="option" data-option="{{ $item['value'] }}" aria-selected="{{ $item['selected'] ? 'true' : 'false' }}"
                                            x-show="{{ $heading === 'Recent' ? "query === '' && " : '' }}matches(@js($item['text']))"
                                            @click="choose($el)" @mousemove="active = options().indexOf($el)"
                                            :class="options()[active] === $el && 'bg-gray-100 dark:bg-gray-700/60'"
                                            class="flex cursor-pointer items-center justify-between gap-2 px-3 py-1.5 text-gray-700 dark:text-gray-200">
                                            <span class="truncate">{{ $item['text'] }}</span>
                                            @if ($item['selected'])<x-filament::icon icon="heroicon-m-check" class="h-4 w-4 shrink-0 text-blue-500" />@endif
                                        </li>
                                    @endforeach
                                @endforeach
                                <li x-show="count === 0" class="px-3 py-2 text-gray-500">No client matches.</li>
                            </ul>
                        </div>
                    </form>
                @endif
            </div>

            {{-- On a phone the search takes its own full width row under the menu and icons. --}}
            <div class="flex w-full min-w-0 items-center gap-1 max-sm:order-last sm:ml-auto sm:w-auto sm:shrink-0" data-header-search>
                <form method="GET" action="{{ route('assets.lookup') }}" role="search" class="relative flex min-w-0 flex-1 items-center gap-2 sm:flex-none" x-data
                      data-app-host="{{ config('tenancy.app_domain') }}">
                    <label for="scan" class="sr-only">Search, or scan a tag</label>
                    <input id="scan" x-ref="code" name="code" type="search" placeholder="Search or scan a tag" autocomplete="off" class="form-input w-full min-w-0 sm:w-64 pl-9 py-1.5">
                    <x-filament::icon icon="heroicon-o-magnifying-glass" class="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
                    <button type="button" id="scan-camera" class="hidden camera:inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-gray-200 bg-white text-gray-500 dark:border-gray-700/60 dark:bg-gray-800"
                            @click="if (! window.tekScanStart) { alert('The scanner has not loaded. Close this tab and open the site again.'); return } tekScanStart({ title: 'Scan a tag, serial or label' }).then(v => { if (! v) return; const go = tekScanDestination(v, $root.dataset.appHost); if (go) { location.href = go } else { $refs.code.value = v; $root.submit() } })">
                        <span class="sr-only">Scan with the camera</span>
                        <x-filament::icon icon="heroicon-o-camera" class="h-5 w-5" />
                    </button>
                </form>
                @if ($phoneScan?->isVisible())<div class="flex camera:hidden">{{ $phoneScan }}</div>@endif
            </div>

            <div class="flex shrink-0 items-center gap-3">
                <x-app.bookmarks />

                <livewire:shell.inbox-icon key="inbox-icon" />
                <livewire:shell.notification-bell key="notification-bell" />

                <div class="max-sm:hidden"><x-theme-toggle /></div>

                <hr class="w-px h-6 bg-gray-200 dark:bg-gray-700/60 border-none max-sm:hidden">

                <x-app.profile-menu />
            </div>
        </div>
    </div>
</header>
