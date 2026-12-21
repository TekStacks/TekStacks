@php
    $label = fn (string $table) => ucfirst(str_replace('_', ' ', $table));
@endphp
<div class="mt-6 space-y-5 text-sm">
    @if ($report['former_left_out'] ?? false)
        <p>The export left out former records: people who left, disposed equipment, and canceled, decommissioned and archived records. Links to them are empty.</p>
    @endif

    @if (($report['imported'] ?? []) !== [])
        <div>
            <h3 class="font-semibold text-gray-800 dark:text-gray-100">Imported</h3>
            <ul class="mt-2 space-y-1">
                @foreach ($report['imported'] as $table => $count)
                    <li class="flex justify-between gap-3"><span class="min-w-0 break-words">{{ $label($table) }}</span><span class="tabular-nums">{{ \Illuminate\Support\Number::format($count) }}</span></li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (($report['refused'] ?? []) !== [])
        <div>
            <h3 class="font-semibold text-gray-800 dark:text-gray-100">Rows refused</h3>
            <ul class="mt-2 space-y-1">
                @foreach ($report['refused'] as $refused)
                    <li class="break-words">{{ $label($refused['table']) }}, row {{ $refused['row'] }}: {{ $refused['reason'] }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (($report['left_out'] ?? []) !== [])
        <div>
            <h3 class="font-semibold text-gray-800 dark:text-gray-100">Rows left out</h3>
            <ul class="mt-2 space-y-1">
                @foreach ($report['left_out'] as $table => $reasons)
                    @foreach ($reasons as $reason => $count)
                        <li class="break-words">{{ $label($table) }}, {{ trans_choice(':count row|:count rows', $count, ['count' => \Illuminate\Support\Number::format($count)]) }}: {{ $reason }}</li>
                    @endforeach
                @endforeach
            </ul>
        </div>
    @endif

    @if (($report['emptied'] ?? []) !== [])
        <div>
            <h3 class="font-semibold text-gray-800 dark:text-gray-100">Links left empty</h3>
            <p class="mt-1 text-gray-500 dark:text-gray-400">These named a record that is not in the export.</p>
            <ul class="mt-2 space-y-1">
                @foreach ($report['emptied'] as $table => $columns)
                    @foreach ($columns as $column => $count)
                        <li class="break-words">{{ $label($table) }}, {{ str_replace('_', ' ', $column) }}: {{ trans_choice(':count row|:count rows', $count, ['count' => \Illuminate\Support\Number::format($count)]) }}</li>
                    @endforeach
                @endforeach
            </ul>
        </div>
    @endif

    @if (($report['skipped'] ?? []) !== [])
        <div>
            <h3 class="font-semibold text-gray-800 dark:text-gray-100">Not imported</h3>
            <ul class="mt-2 space-y-1">
                @foreach ($report['skipped'] as $table => $reason)
                    <li class="break-words">{{ $label($table) }}: {{ $reason }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (($report['ignored_columns'] ?? []) !== [])
        <div>
            <h3 class="font-semibold text-gray-800 dark:text-gray-100">Fields this version of TekStacks doesn't use</h3>
            <ul class="mt-2 space-y-1">
                @foreach ($report['ignored_columns'] as $table => $columns)
                    <li class="break-words">{{ $label($table) }}: {{ implode(', ', $columns) }}</li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
