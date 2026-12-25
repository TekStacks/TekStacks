{{-- One column of the file: its header, a sample of its values, the field it goes to and its status. --}}
@php
    [$label, $icon, $badge] = match ($status) {
        'auto' => ['Auto mapped', 'heroicon-m-sparkles', 'bg-green-500/20 text-green-700 dark:text-green-400'],
        'mapped' => ['Mapped', 'heroicon-m-check-circle', 'bg-green-500/20 text-green-700 dark:text-green-400'],
        'unmapped' => ['Unmapped', 'heroicon-m-question-mark-circle', 'bg-amber-500/20 text-amber-800 dark:text-amber-300'],
        'skipped' => ['Skipped', 'heroicon-m-minus-circle', 'bg-gray-400/20 text-gray-600 dark:text-gray-300'],
        'duplicated' => ['Duplicated', 'heroicon-m-document-duplicate', 'bg-red-500/20 text-red-700 dark:text-red-400'],
    };
@endphp
<div @class([
    'grid grid-cols-[minmax(0,1fr)_auto] items-center gap-2 border-t border-gray-200 px-3 py-3 md:grid-cols-[3fr_3fr_4fr_2fr] md:gap-4 md:px-4 dark:border-gray-700/60',
    'bg-amber-50 dark:bg-amber-500/10' => $status === 'unmapped',
    'bg-red-50 dark:bg-red-500/10' => $status === 'duplicated',
    'bg-gray-50 dark:bg-gray-900/20' => $status === 'skipped',
])>
    <div class="flex min-w-0 items-center gap-3 text-sm font-semibold text-gray-800 dark:text-gray-100">
        <span aria-hidden="true" class="grid size-7 shrink-0 place-items-center rounded-md bg-gray-100 font-mono text-xs text-gray-500 dark:bg-gray-700 dark:text-gray-400">{{ $letter }}</span>
        <span class="break-words">{{ $header }}</span>
    </div>
    <p id="mapping-column-{{ $index }}-sample" class="col-span-2 min-w-0 truncate text-sm text-gray-500 md:col-span-1 dark:text-gray-400">
        <span class="md:sr-only">Sample: </span>{{ $sample === '' ? 'Blank' : $sample }}
    </p>
    <div class="col-span-2 min-w-0 md:col-span-1">
        {{ $getChildSchema() }}
    </div>
    <p class="col-start-2 row-start-1 justify-self-end md:col-start-auto md:row-start-auto md:justify-self-start">
        <span id="mapping-column-{{ $index }}-status" class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium whitespace-nowrap {{ $badge }}">
            <x-filament::icon :icon="$icon" class="size-4" />
            {{ $label }}
        </span>
    </p>
</div>
