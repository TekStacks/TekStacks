<div>
    @if ($version)
        <div class="bg-blue-50 text-blue-800 dark:bg-blue-900/30 dark:text-blue-200" data-release-notice>
            <div class="px-4 sm:px-6 lg:px-8 py-2 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                <p class="grow">
                    TekStacks {{ $version }} is out.
                    <a class="font-medium underline" href="{{ $notes }}" target="_blank" rel="noopener">Release notes</a>
                    <span aria-hidden="true">·</span>
                    <a class="font-medium underline" href="{{ $guide }}" target="_blank" rel="noopener">How to update</a>
                </p>
                <x-filament::button color="gray" size="sm" wire:click="dismiss" wire:loading.attr="disabled">Dismiss</x-filament::button>
            </div>
        </div>
    @endif
</div>
