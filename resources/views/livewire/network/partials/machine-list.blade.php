@if ($machines->isEmpty())
    <p class="mt-3 text-sm text-gray-500">{{ $empty }}</p>
@else
    <ul class="mt-3 divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
        @foreach ($machines as $vm)
            <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-2" wire:key="vm-{{ $vm->public_id }}">
                <span class="min-w-0">
                    <a href="{{ route('network.vms.show', $vm) }}" class="font-medium hover:underline">{{ $vm->name }}</a>
                    @if ($vm->kind === 'appliance')<span class="text-gray-500"> appliance</span>@endif
                    <span class="text-gray-600 dark:text-gray-400">{{ $vm->osLine() ? ' · '.$vm->osLine() : '' }}{{ $vm->sizeLine() ? ' · '.$vm->sizeLine() : '' }}</span>
                </span>
                <span class="flex flex-wrap items-center gap-2 text-gray-600 dark:text-gray-400">
                    @if ($vm->addresses->isNotEmpty())<span class="font-mono">{{ $vm->addresses->sortBy('packed')->pluck('address')->join(', ') }}</span>@endif
                    @if ($showHost && $vm->host)<span>on {{ $vm->host->networkName() }}</span>@endif
                    <x-filament::badge :color="$vm->statusColor()">{{ $vm->statusLabel() }}</x-filament::badge>
                </span>
            </li>
        @endforeach
    </ul>
@endif
