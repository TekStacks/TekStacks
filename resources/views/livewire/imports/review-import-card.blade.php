@php
    $open = $isOpen($row);
    $values = $effective($row);
    $record = $recordOf($row->record_id);
    $candidates = $candidatesOf($row);
    $matched = ($row->candidates ?? []) !== [];
    $id = \Illuminate\Support\Js::from($row->public_id);
    $tint = match ($standing($row)) { 'conflicts' => 'bg-amber-50/60 dark:bg-amber-500/5', 'fixing' => 'bg-red-50/60 dark:bg-red-500/5', 'skipped' => 'bg-gray-50 text-gray-500 dark:bg-gray-900/20', default => '' };
@endphp
<li wire:key="card-{{ $row->public_id }}" class="space-y-3 px-4 py-4 {{ $tint }}">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <span class="font-medium text-gray-800 dark:text-gray-100">Row {{ $row->row }}</span>
            @include('livewire.imports.review-import-labels')
        </div>
        <div class="flex shrink-0 items-center gap-2">
            @include('livewire.imports.review-import-status')
            @unless ($row->skipped)
                <x-filament::icon-button color="gray" size="sm" :icon="$open ? 'heroicon-o-minus' : ($matched ? 'heroicon-o-plus' : 'heroicon-o-pencil')"
                    :label="($open ? 'Close' : ($matched ? 'Compare' : 'Edit')).' row '.$row->row" aria-expanded="{{ $open ? 'true' : 'false' }}"
                    data-focus="row-{{ $row->public_id }}" wire:click="toggle({{ $id }})" />
            @endunless
        </div>
    </div>
    <dl class="space-y-2 text-sm">
        @foreach ($columns as $field => $label)
            <div>
                <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                <dd class="mt-0.5 break-words text-gray-800 dark:text-gray-100">
                    @if ($open)
                        @include('livewire.imports.review-import-input', ['where' => 'card'])
                        @if ($record !== null && $candidates === [])
                            <div class="mt-1 flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400">
                                <span class="shrink-0">Current:</span>
                                @include('livewire.imports.review-import-current', ['candidate' => $record, 'copyable' => true])
                            </div>
                        @endif
                    @else
                        <span @class(['text-red-700 dark:text-red-400' => isset($row->errors[$field])])>@include('livewire.imports.review-import-value', ['text' => $shown($field, $values[$field] ?? null)])</span>
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>
    @if ($row->skipped)
        <x-filament::button color="gray" size="sm" data-focus="row-{{ $row->public_id }}" wire:click="skip({{ $id }}, false)">Keep this row</x-filament::button>
    @endif
    @if ($open)
        @foreach ($peers($row) as $peer)
            @php($peerValues = $peer['row']->effective())
            <div wire:key="card-peer-{{ $row->public_id }}-{{ $peer['row']->public_id }}" class="space-y-1 rounded-lg border border-amber-200 p-3 text-sm dark:border-amber-500/30">
                <span class="text-xs font-medium text-gray-500 dark:text-gray-400">Row {{ $peer['row']->row }} of the file</span>
                @foreach ($columns as $field => $label)
                    <div class="flex gap-2 text-xs"><span class="shrink-0 text-gray-500 dark:text-gray-400">{{ $label }}:</span><span @class(['break-words', 'font-semibold text-amber-900 underline decoration-amber-500 underline-offset-4 dark:text-amber-200' => in_array($field, $peer['fields'], true)])>@include('livewire.imports.review-import-value', ['text' => $shown($field, $peerValues[$field] ?? null)])</span></div>
                @endforeach
            </div>
        @endforeach
        @foreach ($candidates as $i => $candidate)
            @php($picked = $row->record_id !== null && $candidate->is($record))
            <div wire:key="card-candidate-{{ $row->public_id }}-{{ $i }}" class="space-y-1 rounded-lg border border-gray-200 p-3 text-sm dark:border-gray-700/60">
                <div class="flex items-center justify-between">
                                        <span class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ $matchLabel($row, $candidate, $i) }}</span>
                    <x-filament::button :color="$picked ? 'primary' : 'gray'" size="xs" :aria-pressed="$picked ? 'true' : 'false'" :aria-label="'Pick match '.($i + 1)" wire:click="pick({{ $id }}, {{ $i }})">{{ $picked ? 'Picked' : 'Pick' }}</x-filament::button>
                </div>
                @foreach ($columns as $field => $label)
                    <div class="flex gap-2 text-xs"><span class="shrink-0 text-gray-500 dark:text-gray-400">{{ $label }}:</span>@include('livewire.imports.review-import-current', ['copyable' => $picked])</div>
                @endforeach
            </div>
        @endforeach
        @include('livewire.imports.review-import-decide')
    @endif
</li>
