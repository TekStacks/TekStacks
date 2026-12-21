@props(['label', 'active' => false])

@if (trim($slot) !== '')
    <div x-data="{ open: false }" class="relative" @keydown.escape.window="open = false" @click.outside="open = false">
        <button type="button" @click="open = ! open" :aria-expanded="open" aria-haspopup="true"
                @class(['inline-flex items-center gap-1 hover:text-gray-900 dark:hover:text-white', 'font-medium text-gray-900 dark:text-white' => $active])>
            {{ $label }}
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.06l3.71-3.83a.75.75 0 111.08 1.04l-4.25 4.39a.75.75 0 01-1.08 0L5.21 8.27a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
        </button>
        <div x-show="open" x-cloak x-transition.opacity
             class="absolute left-0 z-30 mt-2 w-52 rounded-md bg-white py-1 shadow-lg ring-1 ring-black/5 dark:bg-gray-800 dark:ring-white/10">
            {{ $slot }}
        </div>
    </div>
@endif
