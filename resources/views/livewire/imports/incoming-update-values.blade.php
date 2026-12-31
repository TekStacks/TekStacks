@php
    $update = $getRecord();
    $labels = \App\Imports\RecordTypes::updateFields($update->record_type);
    $checkboxes = \App\Imports\RecordTypes::checkboxes($update->record_type);
    // Until its client is picked, an update names an employee only by the email its source sent.
    $employees = $update->needsClient() ? null : \App\Imports\EmployeeCells::of($update->record_type, auth()->user());
    $shown = fn (string $field, ?string $value) => $employees?->name($field, $value) ?? \App\Imports\RecordTypes::shown($update->record_type, $field, $value, $checkboxes);
@endphp
<div class="max-w-md space-y-1 whitespace-normal px-3 py-2 text-sm">
    @if ($update->kind === \App\Models\IncomingUpdate::STATUS)
        <p class="text-gray-800 dark:text-gray-100">Missing from {{ app(\App\Imports\Sources::class)->get($update->source)->name }} since {{ $update->created_at->local()->format('M j, Y g:i A') }}. {{ match (true) {
            $update->record_type === 'employees' => $update->state === \App\Models\IncomingUpdate::APPLIED ? 'Marked as left.' : 'Applying marks them as left.',
            $update->state === \App\Models\IncomingUpdate::APPLIED => 'Marked as '.$update->endsAs().'.',
            default => 'Applying marks it as '.$update->endsAs().'.',
        } }}</p>
    @elseif ($update->kind === 'undo' && array_keys($update->values) === ['account_enabled'])
        <p class="text-gray-800 dark:text-gray-100">Marked as left by {{ app(\App\Imports\Sources::class)->get($update->source)->name }}. {{ $update->state === \App\Models\IncomingUpdate::APPLIED ? 'Made current again.' : 'Applying makes them current again.' }}</p>
    @else
        <dl class="space-y-1">
            @foreach ($update->values as $field => $value)
                <div class="flex flex-wrap gap-x-2">
                    <dt class="font-medium text-gray-600 dark:text-gray-400">{{ $labels[$field] ?? $field }}</dt>
                    <dd class="break-words text-gray-800 dark:text-gray-100">
                        @if ($update->kind === 'delete')
                            {{ $shown($field, $value['old']) ?? 'None' }}
                        @elseif ($update->kind === 'changed' && \App\Imports\RecordTypes::adds($update->record_type, $field))
                            {{ implode('. ', array_map(ucfirst(...), \App\Imports\RecordTypes::additions($update->record_type, $field, $value['old'], $value['new']))) }}
                        @else
                            @if (in_array($update->kind, ['changed', 'undo'], true))
                                <span class="text-gray-500 line-through dark:text-gray-400">{{ $shown($field, $value['old']) ?? 'None' }}</span>
                                <span aria-hidden="true">&rarr;</span>
                                <span class="sr-only">becomes</span>
                            @endif
                            {{ $shown($field, $value['new']) ?? ($update->kind === 'undo' ? 'None' : '') }}
                        @endif
                        @if ($update->changedAfterImport($field))
                            <span class="block text-amber-700 dark:text-amber-400">Changed after the import, which set {{ $shown($field, $value['applied']) ?? 'None' }}.</span>
                        @endif
                    </dd>
                </div>
            @endforeach
        </dl>
    @endif
    @if ($update->kind === 'delete')
        <p class="text-red-700 dark:text-red-400">Deleted when applied.</p>
    @endif
    @if ($update->reason)
        <p class="text-red-700 dark:text-red-400">Not applied: {{ $update->reason }}</p>
    @endif
</div>
