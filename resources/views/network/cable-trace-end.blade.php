<div class="flex items-center gap-3 rounded-lg border border-gray-200 px-3 py-2 dark:border-gray-700">
    <x-filament::icon :icon="$icon" class="h-5 w-5 shrink-0 text-gray-400" />
    <div class="min-w-0">
        @if ($e['asset'])
            <p class="text-[11px] font-medium uppercase tracking-wide text-gray-500">{{ $e['asset']->type?->name ?? 'Equipment' }}</p>
            <a href="{{ route('assets.show', $e['asset']) }}" class="font-medium text-gray-800 hover:underline dark:text-gray-100">{{ $e['asset']->networkName() }}</a>
            <p class="text-xs text-gray-600 dark:text-gray-400">
                @if ($e['port'])Port {{ $e['port'] }}@endif
                @if ($through) · in the {{ $e['side'] }}, out the {{ $e['side'] === 'front' ? 'rear' : 'front' }}@elseif ($e['panel']) · {{ $e['side'] }}@endif
            </p>
        @elseif ($e['circuit'])
            <p class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Circuit</p>
            <a href="{{ route('network.circuits.show', $e['circuit']) }}" class="font-medium text-gray-800 hover:underline dark:text-gray-100">{{ $e['circuit']->label() }}</a>
        @else
            <span class="text-gray-500">Not recorded</span>
        @endif
    </div>
</div>
