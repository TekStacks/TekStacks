@php
    $currentValue = $current($candidate, $field);
    // A blank in the file keeps the record's value, so only a value both hold differently is a change to copy over. A
    // field that takes several values adds to the record's, which are kept, so they never differ.
    $differs = $currentValue !== null && ($values[$field] ?? null) !== null && ! $same($field, $currentValue, $values[$field])
        && ! \App\Imports\RecordTypes::adds($batch->record_type, $field);
@endphp
@if ($copyable && $differs && ! $secret($field) && $canCopy($field, $currentValue))
    {{-- The differing current value is itself the button that copies it over the imported one. --}}
    <x-filament::button color="danger" outlined size="xs" icon="heroicon-o-arrow-up" icon-position="after" class="max-w-full"
        :aria-label="'Copy '.$shown($field, $currentValue).' to the imported '.\App\Imports\RecordTypes::midSentence($label)"
        x-on:click="window.reviewRefocus = {{ \Illuminate\Support\Js::from('field-'.$row->public_id.'-'.$field) }}"
        wire:click="copy({{ \Illuminate\Support\Js::from($row->public_id) }}, {{ \Illuminate\Support\Js::from($field) }})">
        <span class="truncate">{{ $shown($field, $currentValue) }}</span>
    </x-filament::button>
@else
    <span class="flex min-w-0 items-center gap-1">
        <span @class(['truncate', 'rounded bg-red-50 px-1 text-red-900 dark:bg-red-500/15 dark:text-red-200' => $differs])>@include('livewire.imports.review-import-value', ['text' => $shown($field, $currentValue)])</span>
    </span>
@endif
