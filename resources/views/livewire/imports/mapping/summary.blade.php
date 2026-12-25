{{-- What the mapping comes to: what stops the import, else what is mapped and what rows are matched on, then the fields every row and each new record needs, and the column each comes from. --}}
<div role="status" class="space-y-2 border-t border-gray-200 bg-white px-3 py-3 text-sm md:px-4 dark:border-gray-700/60 dark:bg-gray-800">
    @if ($problem !== null)
        <p class="flex items-start gap-2 font-medium text-red-700 dark:text-red-400">
            <x-filament::icon icon="heroicon-m-exclamation-circle" class="mt-0.5 size-4 shrink-0" />
            <span>{{ $problem }}</span>
        </p>
    @else
        <div class="space-y-1">
            <p class="flex items-start gap-2 font-medium text-gray-800 dark:text-gray-100">
                <x-filament::icon icon="heroicon-m-check-circle" class="mt-0.5 size-4 shrink-0 text-green-600 dark:text-green-500" />
                <span>{{ $mapped }} {{ $matched }}</span>
            </p>
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $leftOut ? 'Unmapped and skipped columns are left out.' : 'Every column is imported.' }}</p>
        </div>
    @endif
    @foreach (['Required' => $required, 'Required for new' => $requiredForNew] as $heading => $group)
        @if ($group !== [])
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-semibold text-gray-500 uppercase dark:text-gray-400">{{ $heading }}</span>
                @foreach ($group as $field)
                    <span @class([
                        'inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium',
                        'bg-green-500/20 text-green-700 dark:text-green-400' => $field['columns'] !== null,
                        'bg-amber-500/20 text-amber-800 dark:text-amber-300' => $field['columns'] === null,
                    ])>
                        <x-filament::icon :icon="$field['columns'] === null ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-check-circle'" class="size-4" />
                        {{ $field['label'] }}: {{ $field['columns'] ?? 'no column' }}
                    </span>
                @endforeach
            </div>
        @endif
    @endforeach
    @if ($needs !== null)
        <p class="flex items-start gap-2 text-amber-800 dark:text-amber-300">
            <x-filament::icon icon="heroicon-m-exclamation-triangle" class="mt-0.5 size-4 shrink-0" />
            <span>{{ $needs }}</span>
        </p>
    @endif
</div>
