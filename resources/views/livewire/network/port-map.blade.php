@php($ports = $panel['ports'])
<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('assets.show', $asset) }}" class="text-sm text-gray-600 hover:underline dark:text-gray-400">{{ $asset->networkName() }}</a>
            <h1 class="mt-1 text-2xl md:text-3xl text-gray-800 dark:text-gray-100 font-bold">Ports</h1>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                @if ($makeModel = trim(($asset->manufacturer?->name ?? '').' '.($asset->model ?? '')))<span class="font-medium text-gray-800 dark:text-gray-100">{{ $makeModel }}</span> · @endif
                {{ collect($ports)->whereNotNull('connection')->count() }} of {{ count($ports) }} connected
                @if ($asset->rack) · <a href="{{ route('network.racks.show', $asset->rack) }}" class="underline">{{ $asset->rack->name }}</a>, {{ $asset->rackPosition() }}@endif
            </p>
        </div>
        {{ $this->setUpAction }}
    </div>

    @if ($ports === [])
        <section class="rounded-xl bg-white p-6 text-sm shadow-xs dark:bg-gray-800">
            No ports yet. Set up ports as runs of the same type, for example 24 RJ45 with PoE+, then 2 SFP+. For a server or storage array, enter its NICs.
        </section>
    @else
        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
            <div class="overflow-x-auto">
                <x-network.port-faceplate :layout="$layout" :can-manage="$canManage" />
            </div>
            <p class="mt-3 flex flex-wrap gap-4 text-xs text-gray-500">
                <span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-sm bg-green-500 align-middle"></span>Connected</span>
                <span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-sm bg-gray-500 align-middle"></span>Free</span>
                <span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-sm ring-2 ring-sky-400 align-middle"></span>Uplink</span>
                <span><span class="mr-1 inline-block h-2.5 w-2.5 border-2 border-gray-500 align-middle"></span>SFP or fiber</span>
                <span><span class="mr-1 inline-block h-1.5 w-1.5 rounded-full bg-yellow-400 align-middle"></span>PoE</span>
                <span><span class="mr-1 inline-block h-0.5 w-3 rounded-full bg-sky-400 align-middle"></span>Link aggregation</span>
                <span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-sm ring-2 ring-red-500 align-middle"></span>Ends disagree</span>
                @if ($canManage)<span>Click a port to describe or connect it.</span>@endif
            </p>
        </section>

        @if ($lags->isNotEmpty() || $canManage)
            <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Link aggregation</h2>
                    {{ $this->addLagAction }}
                </div>
                @if ($lags->isEmpty())
                    <p class="mt-2 text-sm text-gray-500">No groups. Bundle ports into an LACP port channel or a static bond, such as two uplinks or a server's NICs.</p>
                @else
                    <ul class="mt-2 divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
                        @foreach ($lags as $lag)
                            <li class="flex flex-wrap items-center justify-between gap-2 py-2" wire:key="lag-{{ $lag->public_id }}">
                                <span><span class="font-medium">{{ $lag->name }}</span> <span class="text-gray-500">{{ \App\Models\Lag::PROTOCOLS[$lag->protocol] ?? $lag->protocol }}, ports {{ $lag->ports->pluck('number')->join(', ') ?: 'none yet' }}{{ $lag->note ? ', '.$lag->note : '' }}</span></span>
                                <span class="flex gap-3">{{ ($this->editLagAction)(['lag' => $lag->public_id]) }} {{ ($this->deleteLagAction)(['lag' => $lag->public_id]) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
            <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Every port</h2>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs text-gray-500"><tr><th class="py-1 pr-3">Port</th><th class="pr-3">Type</th><th class="pr-3">VLANs</th><th class="pr-3">LAG</th><th class="pr-3">{{ $asset->network_role === 'patch_panel' ? 'Front' : 'Connected to' }}</th><th class="pr-3">Cable</th>@if ($asset->network_role === 'patch_panel')<th class="pr-3">Rear</th><th class="pr-3">Cable</th>@endif<th></th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                        @foreach ($ports as $p)
                            @continue(! $p['connection'] && ! $p['rear'] && ! $p['port'])
                            <tr>
                                <td class="py-1.5 pr-3 font-medium">{{ $p['number'] }}{{ $p['port']?->name ? ' · '.$p['port']->name : '' }}@if ($p['port']?->is_uplink) <span class="text-xs text-sky-600">uplink</span>@endif
                                    @foreach ($macs->get($p['number'], []) as $mac)
                                        <div class="text-xs font-normal text-gray-500 dark:text-gray-400">{{ $mac->formatted() }}{{ $mac->label ? ' '.$mac->label : '' }}</div>
                                    @endforeach
                                </td>
                                <td class="pr-3 text-gray-600 dark:text-gray-400">{{ collect([\App\Models\Port::KINDS[$p['port']?->kind ?? 'rj45'] ?? null, $p['port']?->effectiveSpeed(), \App\Models\Port::POE[$p['port']?->poe] ?? null, \App\Models\Port::TECHNOLOGIES[$p['port']?->technology] ?? null])->filter()->join(' · ') }}</td>
                                <td class="pr-3 text-gray-600 dark:text-gray-400">{{ $p['port']?->vlanSummary() }}@if ($p['mismatch'])<div class="text-xs font-medium text-red-600 dark:text-red-400">{{ $p['mismatch'] }}</div>@endif</td>
                                <td class="pr-3 text-gray-600 dark:text-gray-400">{{ $p['port']?->lag?->name }}</td>
                                <td class="pr-3">
                                    @if ($p['far'])
                                        <a href="{{ route('network.ports', $p['far']) }}" class="hover:underline">{{ $p['label'] }}</a>
                                    @else
                                        {{ $p['label'] ?? 'Free' }}
                                    @endif
                                </td>
                                <td class="pr-3 text-gray-600 dark:text-gray-400">{{ $p['connection']?->cableSummary() }}</td>
                                @if ($asset->network_role === 'patch_panel')
                                    <td class="pr-3">
                                        @if ($p['rear_far'])
                                            <a href="{{ route('network.ports', $p['rear_far']) }}" class="hover:underline">{{ $p['rear_label'] }}</a>
                                        @else
                                            {{ $p['rear_label'] ?? 'Free' }}
                                        @endif
                                    </td>
                                    <td class="pr-3 text-gray-600 dark:text-gray-400">{{ $p['rear']?->cableSummary() }}</td>
                                @endif
                                <td>@if ($p['connection'] || $p['rear']){{ ($this->traceAction)(['connection' => ($p['connection'] ?? $p['rear'])->public_id]) }}@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($panel['other'] !== [])
                <p class="mt-3 text-xs text-gray-500">Not matched to a port: {{ collect($panel['other'])->map(fn ($o) => ($o['port'] ?: 'no port').' to '.$o['label'])->join('; ') }}</p>
            @endif
        </section>
    @endif
    <x-filament-actions::modals />
</div>
