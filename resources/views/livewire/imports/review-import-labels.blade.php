@php
    $rowsText = fn (array $lines) => count($lines) === 1 ? 'row '.$lines[0] : 'rows '.\Illuminate\Support\Arr::join($lines, ', ', ' and ');
    $choices = array_unique(array_values($row->choices ?? []));
    $same = $sameName($row);
@endphp
<div class="mt-1 flex flex-wrap gap-1.5 text-xs font-medium">
    @if ($row->status === 'invalid' && ! $row->skipped)
        <span class="whitespace-normal text-red-700 dark:text-red-400">{{ $row->reason }}</span>
    @endif
    @if (! $row->skipped)
        @foreach ($unmatched($row) as $reason)
            <span class="whitespace-normal wrap-anywhere text-amber-800 dark:text-amber-300">{{ $reason }}</span>
        @endforeach
    @endif
    @if ($row->stale && ! $row->skipped)
        <span class="rounded-md bg-amber-100 px-2 py-0.5 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300">Changed on the record since the file was read</span>
    @endif
    @if (($row->flags['repeated'] ?? []) !== [] && ! $row->skipped)
        <span class="rounded-md bg-amber-100 px-2 py-0.5 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300">Duplicate of {{ $rowsText($row->flags['repeated']) }}</span>
    @endif
    @if ($same !== [] && ! $row->skipped)
        <span class="rounded-md bg-gray-100 px-2 py-0.5 text-gray-700 dark:bg-gray-700/60 dark:text-gray-300">Same name as {{ $rowsText($same) }}. Is this OK?</span>
    @endif
    @if ($standing($row) === 'conflicts' && $row->record_id !== null && $undecided($row) !== [])
        <span class="rounded-md bg-amber-100 px-2 py-0.5 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300">Fields to decide: {{ $labelsOf($undecided($row)) }}</span>
    @endif
    @if ($needsPick($row) && ! $row->skipped)
        <span class="rounded-md bg-amber-100 px-2 py-0.5 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300">{{ count($row->candidates) }} matches</span>
    @elseif ($row->as_new)
        <span class="rounded-md bg-emerald-50 px-2 py-0.5 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">Create as new</span>
    @elseif ($row->picked_id !== null)
        <span class="rounded-md bg-blue-50 px-2 py-0.5 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300">Record picked</span>
    @endif
    @if ($choices !== [])
        <span class="rounded-md bg-blue-50 px-2 py-0.5 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300">{{ count($choices) > 1 ? 'Decided' : ($choices[0] === 'existing' ? 'Keep existing' : 'Use imported') }}</span>
    @endif
    @if (($row->edits ?? []) !== [])
        <span class="rounded-md bg-blue-50 px-2 py-0.5 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300">Edited</span>
    @endif
    @if (! $row->skipped)
        @foreach ($row->proposed ?? [] as [$listType, $name])
            <span class="rounded-md bg-violet-50 px-2 py-0.5 text-violet-700 dark:bg-violet-500/15 dark:text-violet-300">Proposed {{ \App\Imports\RecordTypes::noun($listType) }}: {{ $name }}</span>
        @endforeach
    @endif
</div>
