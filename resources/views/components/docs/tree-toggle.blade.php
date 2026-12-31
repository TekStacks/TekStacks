@props(['branch', 'name'])
<button type="button" x-on:click="toggle('{{ $branch }}')" x-bind:aria-expanded="isOpen('{{ $branch }}').toString()" aria-expanded="false"
        class="shrink-0 rounded p-1 text-gray-400 hover:bg-gray-100 hover:text-gray-600 dark:hover:bg-gray-700/50 dark:hover:text-gray-200">
    <x-filament::icon icon="heroicon-m-chevron-right" class="h-4 w-4 transition-transform" x-bind:class="isOpen('{{ $branch }}') && 'rotate-90'" />
    <span class="sr-only">Show or hide {{ $name }}</span>
</button>
