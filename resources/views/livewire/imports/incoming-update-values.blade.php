@php
    $update = $getRecord();
    $labels = \App\Imports\RecordTypes::fields($update->record_type);
    $checkboxes = \App\Imports\RecordTypes::checkboxes($update->record_type);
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
                            {{ \App\Imports\RecordTypes::shown($update->record_type, $field, $value['old'], $checkboxes) ?? 'None' }}
                        @elseif ($update->kind === 'changed' && \App\Imports\RecordTypes::adds($update->record_type, $field))
                            {{ implode('. ', array_map(ucfirst(...), \App\Imports\RecordTypes::additions($update->record_type, $field, $value['old'], $value['new']))) }}
                        @else
                            @if (in_array($update->kind, ['changed', 'undo'], true))
                                <span class="text-gray-500 line-through dark:text-gray-400">{{ \App\Imports\RecordTypes::shown($update->record_type, $field, $value['old'], $checkboxes) ?? 'None' }}</span>
                                <span aria-hidden="true">&rarr;</span>
                                <span class="sr-only">becomes</span>
                            @endif
                            {{ \App\Imports\RecordTypes::shown($update->record_type, $field, $value['new'], $checkboxes) ?? ($update->kind === 'undo' ? 'None' : '') }}
                        @endif
                        @if ($update->changedAfterImport($field))
                            <span class="block text-amber-700 dark:text-amber-400">Changed after the import, which set {{ \App\Imports\RecordTypes::shown($update->record_type, $field, $value['applied'], $checkboxes) ?? 'None' }}.</span>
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
