{{-- One field no column goes to: its name, its default value with why it does not fit, and its status. --}}
@php
    [$text, $icon, $badge] = match ($status) {
        'set' => ['Default set', 'heroicon-m-check-circle', 'bg-green-500/20 text-green-700 dark:text-green-400'],
        'invalid' => ['Check the value', 'heroicon-m-exclamation-circle', 'bg-red-500/20 text-red-700 dark:text-red-400'],
        'value' => ['Needs a value', 'heroicon-m-exclamation-triangle', 'bg-amber-500/20 text-amber-800 dark:text-amber-300'],
        'column' => ['Needs a column', 'heroicon-m-exclamation-triangle', 'bg-amber-500/20 text-amber-800 dark:text-amber-300'],
        'refused' => ['Cannot be set', 'heroicon-m-exclamation-triangle', 'bg-amber-500/20 text-amber-800 dark:text-amber-300'],
        'blank' => ['No value', 'heroicon-m-minus-circle', 'bg-gray-400/20 text-gray-600 dark:text-gray-300'],
    };
@endphp
<div @class([
    'grid grid-cols-[minmax(0,1fr)_auto] items-center gap-2 border-t border-gray-200 px-3 py-3 md:grid-cols-[3fr_7fr_2fr] md:gap-4 md:px-4 dark:border-gray-700/60',
    'bg-amber-50 dark:bg-amber-500/10' => in_array($status, ['value', 'column', 'refused'], true),
    'bg-red-50 dark:bg-red-500/10' => $status === 'invalid',
])>
    <p class="min-w-0 text-sm font-semibold break-words text-gray-800 dark:text-gray-100">{{ $label }}@if ($need !== null) <span class="font-normal text-gray-500 dark:text-gray-400">({{ $need }})</span>@endif</p>
    <div class="col-span-2 min-w-0 md:col-span-1">
        @if ($status === 'column')
            <p class="text-sm text-gray-600 dark:text-gray-300">Each record has its own, so map a column to it below.</p>
        @elseif ($status === 'refused')
            <p class="text-sm text-gray-600 dark:text-gray-300">{{ $refused }}</p>
        @else
            {{ $getChildSchema() }}
            @if ($error !== null)
                <p id="mapping-default-{{ $index }}-error" class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $error }}</p>
            @endif
        @endif
    </div>
    <p class="col-start-2 row-start-1 justify-self-end md:col-start-auto md:row-start-auto md:justify-self-start">
        <span id="mapping-default-{{ $index }}-status" class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium whitespace-nowrap {{ $badge }}">
            <x-filament::icon :icon="$icon" class="size-4" />
            {{ $text }}
        </span>
    </p>
</div>
