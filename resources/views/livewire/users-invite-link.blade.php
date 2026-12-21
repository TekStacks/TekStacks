<div x-data="{ copied: false }" class="flex flex-wrap items-center gap-3">
    <code class="break-all rounded-lg bg-gray-100 px-3 py-2 font-mono text-sm text-gray-800 dark:bg-gray-900 dark:text-gray-100" x-ref="link">{{ $link }}</code>
    <x-filament::button type="button" color="gray" x-on:click="navigator.clipboard.writeText($refs.link.textContent.trim()); copied = true">
        <span x-show="! copied">Copy</span><span x-show="copied" x-cloak>Copied</span>
    </x-filament::button>
</div>
