@if ($section['exit'])
    <x-filament::badge color="warning" class="w-fit">A Tor exit</x-filament::badge>
@else
    <x-filament::badge color="success" class="w-fit">Not a Tor exit</x-filament::badge>
@endif
