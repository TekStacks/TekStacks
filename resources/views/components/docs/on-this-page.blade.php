@props(['headings'])
@php($top = min(array_column($headings, 'level')))
{{-- Folded above the text below lg, and up to xl while the app sidebar is expanded; beside it otherwise. --}}
<nav x-data="onThisPage" class="mb-4 lg:sticky lg:top-20 lg:order-last lg:mb-0 lg:w-44 lg:shrink-0 xl:w-56 lg:max-xl:sidebar-expanded:static lg:max-xl:sidebar-expanded:mb-4 lg:max-xl:sidebar-expanded:w-auto" aria-label="On this page">
    <x-filament::button color="gray" class="xl:hidden lg:sidebar-collapsed:hidden" x-bind:class="{ '[&_.fi-icon]:rotate-180': open }" icon="heroicon-m-chevron-down" icon-position="after" x-on:click="open = ! open"
                        aria-controls="on-this-page" x-bind:aria-expanded="open.toString()" aria-expanded="false">On this page</x-filament::button>
    <div id="on-this-page" x-ref="list" x-bind:class="{ 'max-lg:hidden lg:max-xl:sidebar-expanded:hidden': ! open }"
         class="max-lg:hidden lg:max-xl:sidebar-expanded:hidden rounded-xl bg-white p-3 text-sm shadow-xs dark:bg-gray-800 max-lg:mt-2 lg:relative lg:max-h-[calc(100dvh-7rem)] lg:overflow-y-auto lg:max-xl:sidebar-expanded:mt-2 lg:max-xl:sidebar-expanded:max-h-none">
        <p class="mb-2 px-2 font-semibold text-gray-800 dark:text-gray-100 max-lg:hidden lg:max-xl:sidebar-expanded:hidden">On this page</p>
        <ul class="space-y-0.5">
            @foreach ($headings as $heading)
                <li @class(['pl-3' => $heading['level'] - $top === 1, 'pl-6' => $heading['level'] - $top > 1])>
                    <a href="#{{ $heading['id'] }}" data-heading="{{ $heading['id'] }}" x-bind:aria-current="$el.dataset.heading === current ? 'location' : false"
                       class="block rounded-lg px-2 py-1 wrap-anywhere text-gray-600 hover:bg-gray-100 aria-[current=location]:bg-blue-50 aria-[current=location]:font-medium aria-[current=location]:text-blue-700 dark:text-gray-400 dark:hover:bg-gray-700/50 dark:aria-[current=location]:bg-blue-500/15 dark:aria-[current=location]:text-blue-300">{{ $heading['text'] }}</a>
                </li>
            @endforeach
        </ul>
    </div>
</nav>
