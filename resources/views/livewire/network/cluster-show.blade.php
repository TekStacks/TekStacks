@php($canSeeEquipment = auth()->user()->can('assets.view'))
<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('network.clusters') }}" class="text-sm text-gray-600 hover:underline dark:text-gray-400">Clusters</a>
            <h1 class="mt-1 text-2xl md:text-3xl text-gray-800 dark:text-gray-100 font-bold">{{ $cluster->name }}</h1>
            <p class="mt-2 flex flex-wrap items-center gap-2 text-sm text-gray-600 dark:text-gray-400">
                <span>{{ $cluster->platformLabel() }}</span>
                @if ($cluster->location)<span>· <a href="{{ route('locations.show', $cluster->location) }}" class="hover:underline">{{ $cluster->location->name }}</a></span>@endif
                @if ($cluster->isArchived())<x-filament::badge color="gray">Archived</x-filament::badge>@endif
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            {{ $this->addHostAction }}
            {{ $this->editAction }}
            {{ $this->archiveAction }}
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800 lg:col-span-2">
            <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Capacity</h2>
            <dl class="mt-3 grid gap-4 sm:grid-cols-2">
                <div>
                    <dt class="text-xs text-gray-500">vCPUs given to virtual machines</dt>
                    <dd class="text-2xl font-semibold text-gray-800 dark:text-gray-100">{{ number_format($totals['vcpus']) }}</dd>
                    <dd class="text-sm text-gray-600 dark:text-gray-400">
                        @if ($totals['coresKnown'])
                            on {{ number_format($totals['cores']) }} host cores{{ $totals['coresKnown'] < $hosts->count() ? ' ('.$totals['coresKnown'].' of '.$hosts->count().' hosts have their cores recorded)' : '' }}
                            @if ($totals['cores'] > 0) · {{ rtrim(rtrim(number_format($totals['vcpus'] / $totals['cores'], 1), '0'), '.') }} to 1 @endif
                        @else
                            No host has its CPU cores recorded.
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500">Memory given to virtual machines</dt>
                    <dd class="text-2xl font-semibold text-gray-800 dark:text-gray-100">{{ \App\Models\VirtualMachine::gigabytes($totals['memory']) }}</dd>
                    <dd class="text-sm text-gray-600 dark:text-gray-400">
                        @if ($totals['memoryKnown'])
                            of {{ \App\Models\VirtualMachine::gigabytes($totals['hostMemory']) }} in the hosts{{ $totals['memoryKnown'] < $hosts->count() ? ' ('.$totals['memoryKnown'].' of '.$hosts->count().' hosts have their RAM recorded)' : '' }}
                            @if ($totals['hostMemory'] > 0) · {{ (int) round($totals['memory'] / $totals['hostMemory'] * 100) }}% @endif
                        @else
                            No host has its RAM recorded.
                        @endif
                    </dd>
                </div>
            </dl>
            @if (filled($cluster->notes))
                <p class="mt-5 whitespace-pre-line text-sm">{{ $cluster->notes }}</p>
            @endif
        </section>

        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
            <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Management</h2>
            <p class="mt-3 text-sm">
                @if (filled($cluster->management_url) && preg_match('#^https?://#i', $cluster->management_url))
                    <a href="{{ $cluster->management_url }}" target="_blank" rel="noopener noreferrer" class="break-all font-medium hover:underline">{{ $cluster->management_url }}</a>
                @else
                    <span class="text-gray-500">Not recorded</span>
                @endif
            </p>
        </section>
    </div>

    <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
        <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Hosts</h2>
        @if ($hosts->isEmpty())
            <p class="mt-3 text-sm text-gray-500">No hosts yet. Set a hypervisor on a server or storage, then add it here.</p>
        @else
            <ul class="mt-3 divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
                @foreach ($hosts as $host)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2" wire:key="host-{{ $host->public_id }}">
                        <span>
                            @if ($canSeeEquipment)<a href="{{ route('assets.show', $host) }}" class="font-medium hover:underline">{{ $host->networkName() }}</a>@else<span class="font-medium">{{ $host->networkName() }}</span>@endif
                            <span class="text-gray-600 dark:text-gray-400"> · {{ \App\Assets\TypeSpecs::display('hypervisor', $host->hypervisor()) ?? 'No hypervisor' }}</span>
                            @if ($host->isDisposed())<x-filament::badge color="gray" class="ml-1 inline-flex">Disposed</x-filament::badge>@endif
                        </span>
                        <span class="flex items-center gap-3 text-gray-600 dark:text-gray-400">
                            <span>{{ implode(' · ', array_filter([filled($host->specs['cpu_cores'] ?? null) ? $host->specs['cpu_cores'].' cores' : null, $host->specs['ram'] ?? null])) ?: 'Size not recorded' }}</span>
                            <span>{{ $host->virtual_machines_count }} {{ $host->virtual_machines_count === 1 ? 'VM' : 'VMs' }}</span>
                            {{ ($this->removeHostAction)(['host' => $host->public_id]) }}
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Virtual machines</h2>
            <a href="{{ route('network.vms', ['filters' => ['cluster' => ['value' => $cluster->public_id]]]) }}" class="text-sm text-gray-600 hover:underline dark:text-gray-400">In the list</a>
        </div>
        @include('livewire.network.partials.machine-list', ['machines' => $machines, 'empty' => 'No virtual machines in this cluster yet.', 'showHost' => true])
    </section>

    <x-filament-actions::modals />
</div>
