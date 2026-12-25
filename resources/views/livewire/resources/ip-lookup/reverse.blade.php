@forelse ($section['names'] as $name)
    <div class="flex flex-wrap items-center gap-2 {{ $loop->first ? '' : 'mt-2' }}">
        <span class="font-mono break-all text-gray-800 dark:text-gray-100">{{ $name['name'] }}</span>
        @if ($name['confirmed'])
            <x-filament::badge color="success">Points back to this address</x-filament::badge>
        @else
            <x-filament::badge color="warning">Does not point back to this address</x-filament::badge>
        @endif
    </div>
@empty
    <p class="text-gray-600 dark:text-gray-400">This address has no reverse name.</p>
@endforelse
