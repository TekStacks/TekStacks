@php
    $open = $isOpen($row);
    $values = $effective($row);
    $record = $recordOf($row->record_id);
    $candidates = $candidatesOf($row);
    $matched = ($row->candidates ?? []) !== [];
    $id = \Illuminate\Support\Js::from($row->public_id);
    // A tint is drawn over each cell's own background, so the cells that stay in place while the columns scroll hide what passes under them.
    $tint = match ($standing($row)) {
        'conflicts' => 'bg-linear-to-r from-amber-50 to-amber-50 dark:from-amber-500/10 dark:to-amber-500/10',
        'fixing' => 'bg-linear-to-r from-red-50 to-red-50 dark:from-red-500/10 dark:to-red-500/10',
        'skipped' => 'bg-linear-to-r from-gray-50 to-gray-50 text-gray-500 dark:from-gray-900/40 dark:to-gray-900/40',
        default => '',
    };
    $cell = "bg-white dark:bg-gray-800 {$tint}";
    $drawer = 'bg-gray-50 dark:bg-gray-900';
@endphp
<tr wire:key="row-{{ $row->public_id }}">
    <td class="sticky left-0 z-10 w-12 min-w-12 px-2 py-3 pl-4 align-top {{ $cell }}">
        @unless ($row->skipped)
            <x-filament::icon-button color="gray" size="sm" :icon="$open ? 'heroicon-o-minus' : ($matched ? 'heroicon-o-plus' : 'heroicon-o-pencil')"
                :label="($open ? 'Close' : ($matched ? 'Compare' : 'Edit')).' row '.$row->row" aria-expanded="{{ $open ? 'true' : 'false' }}"
                data-focus="row-{{ $row->public_id }}" wire:click="toggle({{ $id }})" />
        @endunless
    </td>
    <td class="sticky left-12 z-10 w-44 min-w-44 border-r border-gray-100 px-2 py-3 align-top dark:border-gray-700/60 {{ $cell }}">
        <span class="font-medium whitespace-nowrap text-gray-800 dark:text-gray-100">Row {{ $row->row }}</span>
        @include('livewire.imports.review-import-labels')
    </td>
    @foreach ($columns as $field => $label)
        <td class="max-w-64 min-w-36 px-2 py-3 align-top {{ $cell }}">
            @if ($open)
                @include('livewire.imports.review-import-input', ['where' => 'table'])
            @else
                <span @class(['block truncate', 'text-red-700 dark:text-red-400' => isset($row->errors[$field])]) title="{{ $shown($field, $values[$field] ?? null) }}">@include('livewire.imports.review-import-value', ['text' => $shown($field, $values[$field] ?? null)])</span>
            @endif
        </td>
    @endforeach
    <td class="sticky right-0 z-10 min-w-36 border-l border-gray-100 px-2 py-3 pr-4 align-top whitespace-nowrap dark:border-gray-700/60 {{ $cell }}">
        @include('livewire.imports.review-import-status')
        @if ($row->skipped)
            <div class="mt-2"><x-filament::button color="gray" size="sm" data-focus="row-{{ $row->public_id }}" wire:click="skip({{ $id }}, false)">Keep this row</x-filament::button></div>
        @endif
    </td>
</tr>
@if ($open)
    @foreach ($peers($row) as $peer)
        @php($peerValues = $peer['row']->effective())
        <tr wire:key="peer-{{ $row->public_id }}-{{ $peer['row']->public_id }}">
            <td class="sticky left-0 z-10 w-12 min-w-12 px-2 py-2 pl-4 text-right align-top text-gray-400 {{ $drawer }}" aria-hidden="true">&#8627;</td>
            <td class="sticky left-12 z-10 w-44 min-w-44 border-r border-gray-100 px-2 py-2 align-top text-xs font-medium text-gray-500 dark:border-gray-700/60 dark:text-gray-400 {{ $drawer }}">Row {{ $peer['row']->row }} of the file</td>
            @foreach ($columns as $field => $label)
                <td class="max-w-64 min-w-36 px-2 py-2 align-top {{ $drawer }}">
                    <span @class(['block truncate', 'font-semibold text-amber-900 underline decoration-amber-500 underline-offset-4 dark:text-amber-200' => in_array($field, $peer['fields'], true)])>@include('livewire.imports.review-import-value', ['text' => $shown($field, $peerValues[$field] ?? null)])</span>
                </td>
            @endforeach
            <td class="sticky right-0 z-10 min-w-36 border-l border-gray-100 px-2 py-2 pr-4 dark:border-gray-700/60 {{ $drawer }}"></td>
        </tr>
    @endforeach
    @if ($candidates !== [])
        @foreach ($candidates as $i => $candidate)
            @php($picked = $row->record_id !== null && $candidate->is($record))
            <tr wire:key="candidate-{{ $row->public_id }}-{{ $i }}">
                <td class="sticky left-0 z-10 w-12 min-w-12 px-2 py-2 pl-4 align-top {{ $drawer }}"></td>
                <td class="sticky left-12 z-10 w-44 min-w-44 border-r border-gray-100 px-2 py-2 align-top dark:border-gray-700/60 {{ $drawer }}">
                    <x-filament::button :color="$picked ? 'primary' : 'gray'" size="xs" :aria-pressed="$picked ? 'true' : 'false'" :aria-label="'Pick match '.($i + 1)" wire:click="pick({{ $id }}, {{ $i }})">{{ $picked ? 'Picked' : 'Pick' }}</x-filament::button>
                                        <span class="ml-2 text-xs text-gray-500 dark:text-gray-400">{{ $matchLabel($row, $candidate, $i) }}</span>
                </td>
                @foreach ($columns as $field => $label)
                    <td class="max-w-64 min-w-36 px-2 py-2 align-top {{ $drawer }}">@include('livewire.imports.review-import-current', ['copyable' => $picked])</td>
                @endforeach
                <td class="sticky right-0 z-10 min-w-36 border-l border-gray-100 px-2 py-2 pr-4 dark:border-gray-700/60 {{ $drawer }}"></td>
            </tr>
        @endforeach
    @elseif ($record !== null)
        <tr wire:key="record-{{ $row->public_id }}">
            <td class="sticky left-0 z-10 w-12 min-w-12 px-2 py-2 pl-4 text-right align-top text-gray-400 {{ $drawer }}" aria-hidden="true">&#8627;</td>
            <td class="sticky left-12 z-10 w-44 min-w-44 border-r border-gray-100 px-2 py-2 align-top text-xs font-medium whitespace-nowrap text-gray-500 dark:border-gray-700/60 dark:text-gray-400 {{ $drawer }}">Current record</td>
            @foreach ($columns as $field => $label)
                <td class="max-w-64 min-w-36 px-2 py-2 align-top {{ $drawer }}">@include('livewire.imports.review-import-current', ['candidate' => $record, 'copyable' => true])</td>
            @endforeach
            <td class="sticky right-0 z-10 min-w-36 border-l border-gray-100 px-2 py-2 pr-4 dark:border-gray-700/60 {{ $drawer }}"></td>
        </tr>
    @endif
    <tr wire:key="decide-{{ $row->public_id }}">
        <td colspan="{{ count($columns) + 3 }}" class="p-0 {{ $drawer }}">
            {{-- Kept to the visible width of the scrolling table, so every decision shows without scrolling sideways. --}}
            <div class="sticky left-0 px-4 py-3 pl-16" x-data="{ width: null }"
                x-init="const scroller = $el.closest('[data-scroll]'); const measure = () => { width = scroller.clientWidth }; measure(); new ResizeObserver(measure).observe(scroller)"
                x-bind:style="width ? 'width: ' + width + 'px' : ''">
                @include('livewire.imports.review-import-decide')
            </div>
        </td>
    </tr>
@endif
