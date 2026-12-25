{{-- What the domain lookup or certificate read found or why it failed, announced as it changes. --}}
<div role="status" aria-live="polite" class="text-sm">
    <span wire:loading.flex wire:target="{{ $targets }}" class="hidden items-center gap-2 text-gray-500 dark:text-gray-400">
        <x-filament::loading-indicator class="h-4 w-4" />
        {{ $looking }}
    </span>
    @if (filled($message))
        <span wire:loading.remove wire:target="{{ $targets }}" @class(['flex items-start gap-2', 'text-amber-600 dark:text-amber-400' => $failed, 'text-gray-600 dark:text-gray-400' => ! $failed])>
            <x-filament::icon :icon="$failed ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-check-circle'" class="mt-0.5 h-4 w-4 shrink-0" />
            <span>{{ $message }}</span>
        </span>
    @endif
</div>
