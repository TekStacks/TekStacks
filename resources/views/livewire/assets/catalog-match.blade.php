@php
    $facts = fn ($d) => implode('. ', $d->facts());
    // An entry outside the library is the company's own; library entries are verified or community.
    $badge = fn ($d) => match (true) {
        ! $d->isListed() => '<span class="rounded-full bg-blue-100 px-2 py-0.5 text-xs font-medium text-blue-800 dark:bg-blue-500/15 dark:text-blue-300">Yours</span>',
        $d->isVerified() => '<span class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800 dark:bg-green-500/15 dark:text-green-300">Verified</span>',
        default => '<span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600 dark:bg-gray-700 dark:text-gray-300">Community</span>',
    };
@endphp
<div class="rounded-lg border border-blue-200 bg-blue-50 p-3 text-sm dark:border-blue-500/30 dark:bg-blue-500/10">
    @if ($chosen)
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="min-w-0">
                <span class="font-medium text-gray-800 dark:text-gray-100">From the device library: {{ $chosen->label() }}</span> {!! $badge($chosen) !!}
                <div class="text-gray-600 dark:text-gray-400">{{ $facts($chosen) }}{{ $chosen->port_runs ? '. Ports are laid out when you save.' : '' }}</div>
            </div>
            <button type="button" wire:click="clearCatalogEntry" class="text-sm text-blue-600 hover:underline dark:text-blue-400">Not this one</button>
        </div>
    @else
        @foreach ($matches as $match)
            <div class="flex flex-wrap items-center justify-between gap-2 @if (! $loop->first) mt-2 border-t border-blue-200 pt-2 dark:border-blue-500/30 @endif">
                <div class="min-w-0">
                    <span class="font-medium text-gray-800 dark:text-gray-100">Is this a {{ $match->label() }}?</span> {!! $badge($match) !!}
                    <div class="text-gray-600 dark:text-gray-400">{{ $facts($match) }}</div>
                </div>
                <div class="flex items-center gap-3">
                    <x-filament::button size="sm" type="button" wire:click="useCatalogEntry('{{ $match->public_id }}')">Use these details</x-filament::button>
                    <button type="button" wire:click="dismissCatalogEntry('{{ $match->public_id }}')" class="text-sm text-gray-600 hover:underline dark:text-gray-400">No</button>
                </div>
            </div>
        @endforeach
    @endif
</div>
