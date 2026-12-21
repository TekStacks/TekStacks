@php
    $vm = $virtualMachine;
    $canSeeEquipment = auth()->user()->can('assets.view');
    $details = array_filter([
        ['Kind', $vm->kindLabel()],
        ['Cluster', $vm->cluster ? new \Illuminate\Support\HtmlString('<a class="underline" href="'.e(route('network.clusters.show', $vm->cluster)).'">'.e($vm->cluster->name).'</a>') : 'None, a standalone host'],
        [$vm->cluster ? 'Runs on' : 'Host', $vm->host ? ($canSeeEquipment ? new \Illuminate\Support\HtmlString('<a class="underline" href="'.e(route('assets.show', $vm->host)).'">'.e($vm->host->networkName()).'</a>') : $vm->host->networkName()) : 'Not recorded'],
        ['Hostname', $vm->hostname],
        [$vm->kind === 'appliance' ? 'Product' : 'Operating system', $vm->osLine()],
        ['Vendor', $vm->kind === 'appliance' ? $vm->vendor?->name : null],
        ['vCPUs', $vm->vcpus],
        ['Memory', $vm->memoryLine()],
        ['Disks', $vm->disks],
        ['Decommissioned', $vm->decommissioned_at?->local()->toFormattedDateString()],
        ...array_map(fn (array $row) => [$row['label'], $row['value']], $custom),
    ], fn (array $row) => filled($row[1]));
@endphp
<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <a href="{{ route('network.vms') }}" class="text-sm text-gray-600 hover:underline dark:text-gray-400">Virtual machines</a>
            <h1 class="mt-1 text-2xl md:text-3xl text-gray-800 dark:text-gray-100 font-bold">{{ $vm->name }}</h1>
            <p class="mt-2 flex flex-wrap items-center gap-2 text-sm text-gray-600 dark:text-gray-400">
                <x-filament::badge :color="$vm->statusColor()">{{ $vm->statusLabel() }}</x-filament::badge>
                <span>{{ $vm->kindLabel() }}</span>
                <span>· {{ $vm->placeLine() }}</span>
                @if ($vm->sizeLine())<span>· {{ $vm->sizeLine() }}</span>@endif
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            {{ $this->editAction }}
            {{ $this->decommissionAction }}
        </div>
    </div>

    <x-docs.mentioned-in :names="[$vm->name]" />
    <x-changes.touching :subject="$vm" />

    <div class="grid gap-6 lg:grid-cols-3 [&>*]:min-w-0">
        <div class="space-y-6 lg:col-span-2">
            <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
                <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Details</h2>
                <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
                    @foreach ($details as [$label, $value])
                        <div>
                            <dt class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                            <dd class="text-sm">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
                @if (filled($vm->notes))
                    <p class="mt-4 whitespace-pre-line border-t border-gray-100 pt-4 text-sm dark:border-gray-700/60">{{ $vm->notes }}</p>
                @endif
            </section>

            <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Addresses</h2>
                    {{ $this->addAddressAction }}
                </div>
                @if ($vm->addresses->isEmpty())
                    <p class="mt-3 text-sm text-gray-500">No addresses recorded on it.</p>
                @else
                    <ul class="mt-3 divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
                        @foreach ($vm->addresses->sortBy('packed') as $ip)
                            <li class="flex flex-wrap items-center justify-between gap-2 py-2" wire:key="ip-{{ $ip->public_id }}">
                                <span><span class="font-mono font-medium text-gray-800 dark:text-gray-100">{{ $ip->address }}</span> <span class="text-gray-500">{{ $ip->kindLabel() }}</span></span>
                                <span class="flex items-center gap-2 text-gray-600 dark:text-gray-400">
                                    @if ($subnetLinks)<a href="{{ route('network.subnets.show', $ip->subnet) }}" class="hover:underline">{{ $ip->subnet->label() }}</a>@else{{ $ip->subnet->label() }}@endif
                                    {{ ($this->releaseAddressAction)(['address' => $ip->public_id]) }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <livewire:vault.subject-secrets :subject="$vm" :key="'secrets-'.$vm->public_id" />

            @if ($seats)
                <livewire:licenses.subject-seats :subject="$vm" :key="'seats-'.$vm->public_id" />
            @endif
        </div>

        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
            <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">History</h2>
            <ol class="mt-4 space-y-4">
                @foreach ($history as $event)
                    <li class="border-l-2 border-gray-200 pl-3 dark:border-gray-700">
                        <p class="text-sm">{{ $event['title'] }}</p>
                        @foreach ($event['lines'] as $line)
                            <p class="text-sm text-gray-600 dark:text-gray-400">{{ $line }}</p>
                        @endforeach
                        <p class="text-xs text-gray-500">{{ $event['at']->local()->toDayDateTimeString() }}@if ($event['by']) · {{ $event['by'] }}@endif</p>
                    </li>
                @endforeach
            </ol>
        </section>
    </div>

    <x-filament-actions::modals />
</div>
