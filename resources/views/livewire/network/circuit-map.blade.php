<div x-data="circuitMap(@js([...$config, 'view' => $view]))" class="space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <x-heading title="Circuit map" class="mb-0">
            <p>Every location with a circuit, and each circuit as a line between them, drawn from the circuit records so it never falls out of date. Internet circuits reach the Internet cloud. Lines are colored by kind; planned circuits are dashed and disconnected ones red with a cross, so recording a proposal as planned and disconnected circuits draws it.</p>
            <p>Hover a line for its provider, speed and circuit ID, and click it to open the circuit. Drag locations to lay the map out the way you picture the network; the layout is kept for everyone in this client until someone resets it.@if ($config['map']) The street map places locations by their address.@endif</p>
        </x-heading>
        <div class="flex flex-wrap items-center gap-2">
            <x-filament::button tag="a" color="gray" href="{{ route('network.circuits') }}">Circuits</x-filament::button>
            @if ($view === 'schematic' && ! $allClients)
                <x-filament::button color="gray" x-on:click="exportPng()" x-bind:disabled="!cy">Export PNG</x-filament::button>
                <x-filament::button color="gray" x-on:click="exportSvg()" x-bind:disabled="!cy">Export SVG</x-filament::button>
            @endif
            {{ $this->resetAction }}
        </div>
    </div>

    @if ($allClients)
        <div class="rounded-xl bg-white p-6 text-sm text-gray-600 shadow-xs dark:bg-gray-800 dark:text-gray-400">
            Each client has its own circuit map. Choose a client at the top of the page to see theirs.
        </div>
    @else
        @if ($config['map'])
            <x-filament::tabs>
                <x-filament::tabs.item tag="a" :href="route('network.circuit-map')" :active="$view === 'schematic'">Schematic</x-filament::tabs.item>
                <x-filament::tabs.item tag="a" :href="route('network.circuit-map', ['view' => 'street'])" :active="$view === 'street'">Street map</x-filament::tabs.item>
            </x-filament::tabs>
        @endif

        <div class="flex flex-wrap items-center gap-3" x-show="data && data.edges.length" x-cloak>
            <label class="sr-only" for="circuit-map-provider">Provider</label>
            <select id="circuit-map-provider" x-model="filters.provider" class="form-select w-auto">
                <option value="">Every provider</option>
                <template x-for="provider in providers" :key="provider"><option :value="provider" x-text="provider"></option></template>
            </select>
            <label class="sr-only" for="circuit-map-kind">Kind</label>
            <select id="circuit-map-kind" x-model="filters.kind" class="form-select w-auto">
                <option value="">Every kind</option>
                @foreach (\App\Models\Circuit::KINDS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
            </select>
        </div>

        <div class="grid gap-4 lg:grid-cols-4">
            <section class="relative min-w-0 overflow-hidden rounded-xl bg-white shadow-xs dark:bg-gray-800 lg:col-span-3">
                <div wire:ignore class="h-[70vh] min-h-[28rem] w-full">
                    @if ($view === 'street')
                        <div x-ref="street" class="ts-map h-full w-full"></div>
                    @else
                        <div x-ref="canvas" class="h-full w-full"></div>
                    @endif
                </div>

                <div x-show="tip" x-cloak class="pointer-events-none absolute z-10 w-64 -translate-x-1/2 rounded-lg bg-gray-900/95 px-3 py-2 text-xs text-gray-100 shadow-lg"
                     x-bind:style="tip && `left: ${tip.x}px; top: ${tip.y + 16}px`">
                    <template x-if="tip">
                        <div class="space-y-0.5">
                            <div class="font-semibold" x-text="tip.provider"></div>
                            <div x-text="[tip.kindLabel, tip.speed].filter(Boolean).join(', ')"></div>
                            <div x-show="tip.circuitId" x-text="'Circuit ID ' + tip.circuitId"></div>
                            <div class="text-gray-400" x-text="tip.ends"></div>
                            <div x-text="tip.statusLabel" x-bind:class="tip.status === 'disconnected' ? 'text-red-400' : (tip.status === 'planned' ? 'text-sky-300' : 'text-green-400')"></div>
                        </div>
                    </template>
                </div>

                <div x-show="!data && !failed" class="absolute inset-0 flex items-center justify-center text-sm text-gray-500">Drawing the map...</div>
                <div x-show="failed" x-cloak class="absolute inset-0 flex items-center justify-center text-sm text-red-600">The map could not be loaded. Reload the page to try again.</div>
                <div x-show="data && data.nodes.length === 0" x-cloak class="absolute inset-0 flex items-center justify-center p-6 text-center text-sm text-gray-500">
                    No circuits reach a location yet. Add circuits with their locations and they appear here.
                </div>
            </section>

            <aside class="space-y-4">
                <section class="rounded-xl bg-white p-4 shadow-xs dark:bg-gray-800">
                    <x-heading :level="2" title="Legend">
                        <p>Switch a status off to hide its circuits.</p>
                    </x-heading>
                    <ul class="space-y-2 text-sm text-gray-700 dark:text-gray-300">
                        <template x-for="item in legend" :key="item.label">
                            <li class="flex min-h-6 items-center gap-3">
                                <svg width="32" height="14" aria-hidden="true" class="shrink-0" x-bind:class="item.on === false ? 'opacity-40' : ''">
                                    <line x1="2" y1="7" x2="30" y2="7" stroke-width="3" x-bind:stroke="item.color" x-bind:stroke-dasharray="item.dash ? '7 5' : null" />
                                    <text x-show="item.cross" x="16" y="12" text-anchor="middle" font-size="16" font-weight="700" fill="#dc2626">&times;</text>
                                </svg>
                                <label class="grow" x-bind:for="item.status ? 'circuit-map-status-' + item.status : null" x-bind:class="item.status ? 'cursor-pointer' : ''" x-text="item.label"></label>
                                <template x-if="item.status">
                                    <div class="form-switch shrink-0">
                                        <input type="checkbox" role="switch" class="peer sr-only" x-bind:id="'circuit-map-status-' + item.status"
                                               x-bind:checked="item.on" x-on:change="toggleStatus(item.status)" />
                                        <label x-bind:for="'circuit-map-status-' + item.status" class="peer-focus-visible:ring-2 peer-focus-visible:ring-blue-500/50 dark:peer-not-checked:bg-gray-600">
                                            <span class="bg-white shadow-sm" aria-hidden="true"></span>
                                        </label>
                                    </div>
                                </template>
                            </li>
                        </template>
                    </ul>
                    @if ($view === 'schematic' && $config['canPlace'])
                        <p class="mt-3 text-xs text-gray-500">Drag a location to move it. Its place is kept.</p>
                    @elseif ($view === 'street')
                        <p class="mt-3 text-xs text-gray-500">Internet circuits have no far end on a street map: click a location to see them.</p>
                    @endif
                </section>

                @if ($view === 'street')
                    <section class="rounded-xl bg-white p-4 shadow-xs dark:bg-gray-800" x-show="unplaced.length" x-cloak>
                        <x-heading :level="2" title="Not placed">
                            <p>Locations whose address is missing or could not be found on the map. Add or correct the address on the location's page and it is looked up again, or enter its latitude and longitude there.</p>
                        </x-heading>
                        <ul class="space-y-2 text-sm">
                            <template x-for="node in unplaced" :key="node.id">
                                <li>
                                    <a x-bind:href="node.url" class="font-medium text-gray-800 hover:underline dark:text-gray-100" x-text="node.name"></a>
                                    <div class="text-xs text-gray-500" x-text="node.unplaced"></div>
                                </li>
                            </template>
                        </ul>
                    </section>
                @endif

                <section class="rounded-xl bg-white p-4 shadow-xs dark:bg-gray-800" x-show="data && data.loose.length" x-cloak>
                    <x-heading :level="2" title="Not drawn">
                        <p>Circuits without a location at both ends (an internet circuit needs one). Edit the circuit to record where it lands.</p>
                    </x-heading>
                    <ul class="space-y-2 text-sm">
                        <template x-for="circuit in (data ? data.loose : [])" :key="circuit.id">
                            <li>
                                <a x-bind:href="circuit.url" class="font-medium text-gray-800 hover:underline dark:text-gray-100" x-text="circuit.label"></a>
                                <div class="text-xs text-gray-500" x-text="circuit.reason"></div>
                            </li>
                        </template>
                    </ul>
                </section>
            </aside>
        </div>
    @endif

    <div x-on:circuit-map-reset.window="relayout()"></div>
    <x-filament-actions::modals />
</div>
