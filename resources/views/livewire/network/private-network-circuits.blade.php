@if ($network->circuits->isEmpty())
    <p class="text-sm text-gray-500">No circuit names this network yet. Pick it on an MPLS or VPLS circuit of its type.</p>
@else
    <ul class="divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
        @foreach ($network->circuits->sortBy(fn ($circuit) => $circuit->endName('a'), SORT_NATURAL | SORT_FLAG_CASE) as $circuit)
            <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                <div class="min-w-0">
                    <a href="{{ route('network.circuits.show', $circuit) }}" class="break-words font-medium hover:underline">{{ $circuit->label() }}</a>
                    <p class="text-gray-600 dark:text-gray-400">{{ $circuit->endName('a') }}</p>
                </div>
                <x-filament::badge :color="$circuit->statusColor()">{{ $circuit->statusLabel() }}</x-filament::badge>
            </li>
        @endforeach
    </ul>
@endif
