@php
    $value = $values[$field] ?? null;
    $isSecret = $secret($field);
    $currentValue = $current($record, $field);
    $placeholder = match (true) {
        $isSecret && $value !== null => 'Hidden',
        $currentValue !== null => 'Keeps '.$shown($field, $currentValue),
        default => 'Empty',
    };
    $error = $row->errors[$field] ?? null;
    $errorId = "error-{$where}-{$row->public_id}-{$field}";
    $employeeName = $error === null ? $employeeNamed($field, $value) : null;
    $namesNobody = $error === null && isset($unmatched($row)[$field]);
    $describedBy = $error !== null ? $errorId : ($employeeName !== null || $namesNobody ? "employee-{$where}-{$row->public_id}-{$field}" : null);
    $changed = $record !== null && array_key_exists($field, $row->changes ?? []);
@endphp
<x-filament::input.wrapper :valid="$error === null" @class(['bg-emerald-50! dark:bg-emerald-500/10!' => $changed]) wire:key="input-{{ $where }}-{{ $row->public_id }}-{{ $field }}-{{ md5($isSecret ? '' : (string) $value) }}">
    <x-filament::input type="text" :value="$isSecret ? '' : $value" :placeholder="$placeholder"
        aria-label="{{ $label }} for row {{ $row->row }}"
        :aria-invalid="$error === null ? null : 'true'" :aria-describedby="$describedBy"
        data-focus="field-{{ $row->public_id }}-{{ $field }}"
        x-on:change="window.reviewRefocus = document.activeElement === $el ? $el.dataset.focus : null"
        wire:change="edit({{ \Illuminate\Support\Js::from($row->public_id) }}, {{ \Illuminate\Support\Js::from($field) }}, $event.target.value)" />
</x-filament::input.wrapper>
@if ($employeeName !== null)
    <p id="{{ $describedBy }}" class="mt-1 text-xs text-gray-600 dark:text-gray-300">{{ $employeeName }}</p>
@elseif ($namesNobody)
    <p id="{{ $describedBy }}" class="mt-1 text-xs text-amber-800 dark:text-amber-300">No employee has this email.</p>
@endif
@if ($error !== null)
    <p id="{{ $errorId }}" class="mt-1 text-xs text-red-700 dark:text-red-400">{{ $error }}</p>
@endif
