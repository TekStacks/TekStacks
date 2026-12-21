@props(['link', 'starred' => false])
<span class="inline-flex items-center gap-2">
    @if ($icon = $link->iconUrl())
        <span x-data="{ broken: false }" class="inline-flex h-4 w-4 shrink-0">
            <img src="{{ $icon }}" alt="" class="h-4 w-4" loading="lazy" referrerpolicy="no-referrer" x-show="! broken" x-on:error="broken = true">
            <x-filament::icon icon="heroicon-o-globe-alt" class="h-4 w-4 text-gray-400" x-show="broken" style="display: none" />
        </span>
    @else
        <x-filament::icon icon="heroicon-o-globe-alt" class="h-4 w-4 shrink-0 text-gray-400" />
    @endif
    @if (preg_match('#^https?://#i', $link->url))
        <a href="{{ $link->url }}" target="_blank" rel="noopener noreferrer" class="hover:underline" x-on:click.stop>{{ $link->name }}</a>
    @else
        {{ $link->name }}
    @endif
    @if ($starred)<x-filament::icon icon="heroicon-s-star" class="h-3.5 w-3.5 text-amber-400" />@endif
    @if ($link->isArchived())<x-filament::badge color="gray">Archived</x-filament::badge>@endif
</span>
