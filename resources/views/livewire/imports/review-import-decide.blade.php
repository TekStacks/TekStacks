@php
    $id = \Illuminate\Support\Js::from($row->public_id);
    $both = \App\Imports\ReviewImportRow::bothHeld($row);
    $fills = $record === null ? [] : array_keys(array_filter($row->changes ?? [], fn (array $change) => $change['old'] === null));
    $chosen = array_intersect_key($row->choices ?? [], array_flip($both));
    $full = count(array_unique($chosen)) === 1 && count($chosen) === count($both) ? reset($chosen) : null;
    $matchedBy = $record !== null && ! $needsPick($row) ? $matchedOn($row, $record) : [];
    // A field that takes several values adds to the record's rather than replacing them.
    $adding = array_values(array_filter($both, fn (string $field) => \App\Imports\RecordTypes::adds($batch->record_type, $field)));
@endphp
<div class="space-y-3">
    @foreach ($peers($row) as $peer)
        <div class="flex flex-col gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs lg:flex-row lg:items-center lg:justify-between dark:border-amber-500/30 dark:bg-amber-500/10">
            <p class="font-medium text-amber-900 dark:text-amber-200">Same {{ $peer['fields'] === [] ? 'record' : \App\Imports\RecordTypes::midSentence($labelsOf($peer['fields'])) }} as row {{ $peer['row']->row }}. Correct either row to keep both, or skip one.</p>
            <div class="flex flex-wrap gap-2">
                <x-filament::button color="gray" size="xs" wire:click="editRow({{ $peer['row']->row }})">Edit row {{ $peer['row']->row }}</x-filament::button>
                <x-filament::button color="gray" size="xs" wire:click="skip({{ $id }}, true)">Skip row {{ $row->row }}</x-filament::button>
                <x-filament::button color="gray" size="xs" wire:click="skip({{ \Illuminate\Support\Js::from($peer['row']->public_id) }}, true)">Skip row {{ $peer['row']->row }}</x-filament::button>
            </div>
        </div>
    @endforeach
    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <div class="space-y-1 text-xs text-gray-600 dark:text-gray-300">
            @if ($needsPick($row))
                <p class="font-medium text-amber-800 dark:text-amber-300">Pick the record this row changes, or create it as new.</p>
            @elseif ($row->status === 'invalid')
                <p class="font-medium text-red-700 dark:text-red-400">{{ $refusedAsIs($row) ? 'Press Reset row to try it again, or skip it.' : (($row->errors ?? []) === [] ? 'Change the values that match it, or skip the row.' : 'Correct the '.str('field')->plural(count($row->errors)).' marked, or skip the row.') }}</p>
            @elseif ($row->as_new)
                <p>This row will be created as new. Pick a match to change that record instead.</p>
            @elseif ($record === null)
                <p>Nothing matches, so this row is proposed as new.</p>
            @else
                @if ($matchedBy !== [])
                    <p>Matched on {{ \App\Imports\RecordTypes::midSentence($labelsOf($matchedBy)) }}.</p>
                @endif
                @if (\App\Imports\ReviewImportRow::undecided($row) !== [])
                    <p class="font-medium text-amber-800 dark:text-amber-300">Choose Keep existing or Use imported for {{ $labelsOf(\App\Imports\ReviewImportRow::undecided($row)) }}.</p>
                @endif
                @foreach ($adding as $field)
                    <p>{{ $labelsOf([$field]) }}: Use imported {{ implode(' and ', \App\Imports\RecordTypes::additions($batch->record_type, $field, $row->changes[$field]['old'], $row->changes[$field]['new'])) }}. The addresses on the record stay.</p>
                @endforeach
                @if ($fills !== [])
                    <p>Blank on the record, so filled either way: {{ $labelsOf($fills) }}.</p>
                @endif
                <p>A blank in the file keeps the record's value.</p>
            @endif
        </div>
        @if ($record !== null)
            @php($changedFields = array_keys($row->changes ?? []))
            @php($replaced = array_filter($changedFields, fn (string $field) => ! \App\Imports\RecordTypes::adds($batch->record_type, $field)))
            <div class="flex flex-wrap items-center gap-3 text-xs">
                <strong class="font-semibold text-gray-800 dark:text-gray-100" title="{{ $labelsOf($changedFields) }}">{{ $changedFields === [] ? 'No changes' : count($changedFields).' '.str('change')->plural(count($changedFields)) }}</strong>
                @if ($replaced !== [])
                    <span class="flex items-center gap-1 text-gray-500 dark:text-gray-400">
                        <span class="rounded bg-red-50 px-2 py-0.5 text-red-900 dark:bg-red-500/15 dark:text-red-200">Current</span>
                        <span aria-hidden="true">&rarr;</span><span class="sr-only">becomes</span>
                        <span class="rounded bg-emerald-50 px-2 py-0.5 text-emerald-900 dark:bg-emerald-500/15 dark:text-emerald-200">New</span>
                    </span>
                @endif
            </div>
        @endif
        <div class="flex flex-wrap gap-2">
            <x-filament::button color="gray" size="sm" wire:click="resetRow({{ $id }})">Reset row</x-filament::button>
            <x-filament::button color="gray" size="sm" wire:click="skip({{ $id }}, true)">Skip this row</x-filament::button>
            @if (($row->candidates ?? []) !== [] && ! $row->as_new)
                <x-filament::button color="gray" size="sm" wire:click="pick({{ $id }}, null)">Create as new</x-filament::button>
            @endif
            @if ($record !== null && $both !== [])
                <x-filament::button :color="$full === 'existing' ? 'primary' : 'gray'" size="sm" :aria-pressed="$full === 'existing' ? 'true' : 'false'" wire:click="choose({{ $id }}, 'existing')">Keep existing</x-filament::button>
                <x-filament::button :color="$full === 'imported' ? 'primary' : 'gray'" size="sm" :aria-pressed="$full === 'imported' ? 'true' : 'false'" wire:click="choose({{ $id }}, 'imported')">Use imported</x-filament::button>
            @endif
        </div>
    </div>
</div>
