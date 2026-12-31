{{-- A list of circuits on a location's page: each linked, with its speed and, unless it is disconnected, its status; planned ones carry a badge. --}}
@props(['circuits'])
<ul {{ $attributes->class('mt-1 space-y-1 text-sm') }}>
    @foreach ($circuits as $circuit)
        <li class="flex flex-wrap items-baseline justify-between gap-x-2" wire:key="circuit-{{ $circuit->public_id }}">
            <a href="{{ route('network.circuits.show', $circuit) }}" class="min-w-0 break-words hover:underline">{{ $circuit->label() }}</a>
            @if ($circuit->status === 'planned')
                <span class="flex flex-wrap items-center gap-2 text-gray-500 dark:text-gray-400">{{ $circuit->speed }} <x-filament::badge size="sm" :color="$circuit->statusColor()">{{ $circuit->statusLabel() }}</x-filament::badge></span>
            @else
                <span class="text-gray-500 dark:text-gray-400">{{ collect([$circuit->speed, $circuit->status === 'disconnected' ? null : $circuit->statusLabel()])->filter()->join(' · ') }}</span>
            @endif
        </li>
    @endforeach
</ul>
