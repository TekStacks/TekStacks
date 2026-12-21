@props(['secret', 'part', 'label', 'version' => null, 'multiline' => false])
<div x-data="vaultSecret($wire, @js($secret), @js($part), @js($version))" class="text-sm">
    <div class="flex flex-wrap items-center gap-2">
        <span class="text-gray-500 dark:text-gray-400">{{ $label }}</span>
        <span x-show="value === null" class="font-mono tracking-widest text-gray-400">••••••••</span>
        <button type="button" class="font-medium text-blue-600 hover:underline dark:text-blue-400" x-on:click="show()" x-bind:disabled="busy" x-text="value === null ? 'Show' : 'Hide'">Show</button>
        <button type="button" class="font-medium text-blue-600 hover:underline dark:text-blue-400" x-on:click="copy()" x-bind:disabled="busy" x-text="copied ? 'Copied' : 'Copy'">Copy</button>
        <span x-show="error" x-text="error" class="text-red-600 dark:text-red-400"></span>
    </div>
    <template x-if="value !== null">
        @if ($multiline)
            <textarea readonly rows="6" spellcheck="false" autocomplete="off" aria-label="{{ $label }}" x-bind:value="value" x-on:focus="$el.select()" class="form-textarea mt-2 w-full font-mono text-xs"></textarea>
        @else
            <input type="text" readonly spellcheck="false" autocomplete="off" aria-label="{{ $label }}" x-bind:value="value" x-on:focus="$el.select()" class="form-input mt-2 w-full font-mono">
        @endif
    </template>
</div>
