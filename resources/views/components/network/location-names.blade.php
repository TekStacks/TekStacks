{{-- Other locations on a location's page: each linked, with a badge on one reached only through planned circuits. --}}
@props(['locations'])
<ul class="mt-1 space-y-1 text-sm">
    @foreach ($locations as $other)
        <li class="flex flex-wrap items-center gap-x-2" wire:key="location-{{ $other['location']->public_id }}">
            <a href="{{ route('locations.show', $other['location']) }}" class="min-w-0 break-words font-medium text-gray-800 hover:underline dark:text-gray-100">{{ $other['location']->name }}</a>
            @if ($other['planned'])<x-filament::badge size="sm" color="info">Planned</x-filament::badge>@endif
        </li>
    @endforeach
</ul>
