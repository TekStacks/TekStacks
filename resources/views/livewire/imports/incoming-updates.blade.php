<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <x-heading title="Incoming updates" class="mb-0!">
            <p>What connected sources would add or change, waiting for someone to apply or reject it. A new record shows its fields; an update to an existing record shows each field that differs, its current value beside the incoming one. A spreadsheet import is reviewed row by row and written when you complete it.</p>
            <p>Applying writes the record as if you had typed it, with the same checks, and the activity log names you and the source. Rejecting writes nothing.</p>
            <p>A connection with auto-apply on applies its updates as they arrive, logged under the source. Choose Applied in the State filter to see them, along with what people applied. To undo an import or sync, choose Applied in the State filter, pick its batch, then Undo batch.</p>
            <p>While updates are waiting, {{ \App\Mail\MailSwitch::off() ? 'a daily reminder in your Inbox' : 'a daily email' }} says how many {{ app(\App\Tenancy\Tenancy::class)->tenant()->managesClients() ? 'wait for each client' : 'came from each source' }}. @if (auth()->user()->incoming_digest)You get it; {{ \App\Imports\IncomingDigest::label(true) }} turns it off for you alone.@else Yours is off; {{ \App\Imports\IncomingDigest::label(false) }} turns it back on.@endif</p>
        </x-heading>
        {{ $this->digestAction }}
    </div>
    <div>
        {{-- Always on the page, so each import that starts is announced; the counts change at every poll and stay out of it. --}}
        <div role="status" class="sr-only">
            @foreach ($running as $import)
                <p wire:key="status-{{ $import->public_id }}">Importing {{ $records($import) }}</p>
            @endforeach
        </div>
        <div @if ($running->isNotEmpty()) wire:poll.2s @endif>
            @foreach ($running as $import)
                <div wire:key="running-{{ $import->public_id }}" class="mb-6 rounded-lg border border-gray-200 bg-white px-4 py-3 text-sm dark:border-gray-700 dark:bg-gray-800">
                    <div class="mb-2 flex flex-wrap justify-between gap-x-2 gap-y-1">
                        <p class="font-semibold text-gray-800 dark:text-gray-100" aria-hidden="true">Importing {{ $records($import) }}</p>
                        <p class="text-gray-500 dark:text-gray-400">{{ \Illuminate\Support\Number::format($import->progress) }} of {{ \Illuminate\Support\Number::format($import->total ?? 0) }} rows read</p>
                    </div>
                    <div class="relative h-2 w-full rounded-full bg-gray-200 dark:bg-gray-700">
                        <div class="absolute inset-y-0 left-0 rounded-full bg-blue-500" style="width: {{ $import->total ? min(100, round($import->progress / $import->total * 100)) : 0 }}%"></div>
                    </div>
                    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">You can leave this page; the import carries on, and when it finishes, review its rows under Imports to review.</p>
                </div>
            @endforeach
        </div>
        <div role="alert">
            @foreach ($ended as $import)
                @if ($import->state === 'done')
                    @php($leftOut = count($import->refused))
                    <div wire:key="ended-{{ $import->public_id }}" @class([
                        'mb-6 rounded-lg border px-4 py-3 text-sm',
                        'border-amber-300 bg-amber-50 text-amber-950 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-100' => $leftOut > 0,
                        'border-gray-200 bg-white text-gray-800 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100' => $leftOut === 0,
                    ])>
                        <div class="flex flex-wrap items-start justify-between gap-x-2 gap-y-1">
                            <p class="font-semibold">Import finished: {{ \Illuminate\Support\Number::format($import->counts['new']) }} new, {{ \Illuminate\Support\Number::format($import->counts['changed']) }} changed, {{ \Illuminate\Support\Number::format($import->counts['unchanged']) }} unchanged{{ ($import->counts['skipped'] ?? 0) > 0 ? ', '.\Illuminate\Support\Number::format($import->counts['skipped']).' sample '.str('row')->plural($import->counts['skipped']).' skipped' : '' }}</p>
                            {{ ($this->dismissImportAction)(['batch' => $import->public_id]) }}
                        </div>
                        <p class="mt-1 text-xs">Ended {{ $import->updated_at->local()->format('M j, g:i A') }}</p>
                        @if ($leftOut > 0)
                            <p class="mt-2">Rows waiting under Needs fixing in the import</p>
                            <ul class="mt-2 list-disc space-y-1 pl-5">
                                @foreach (array_slice($import->refused, 0, 20) as $row)
                                    <li>Row {{ $row['row'] }}: {{ $row['reason'] }}</li>
                                @endforeach
                            </ul>
                            @if ($leftOut > 20)
                                <p class="mt-2">And {{ \Illuminate\Support\Number::format($leftOut - 20) }} more {{ str('row')->plural($leftOut - 20) }} {{ $leftOut - 20 === 1 ? 'needs' : 'need' }} fixing.</p>
                            @endif
                        @endif
                    </div>
                @else
                    <div wire:key="ended-{{ $import->public_id }}" class="mb-6 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900 dark:border-red-500/40 dark:bg-red-500/10 dark:text-red-200">
                        <div class="flex flex-wrap items-start justify-between gap-x-2 gap-y-1">
                            <p class="font-semibold">The import failed: {{ $import->failure }}</p>
                            {{ ($this->dismissImportAction)(['batch' => $import->public_id]) }}
                        </div>
                        <p class="mt-1 text-xs">Ended {{ $import->updated_at->local()->format('M j, g:i A') }}</p>
                        <p class="mt-1">Nothing from the file was proposed.</p>
                    </div>
                @endif
            @endforeach
        </div>
        @php($notFilled = fn ($import) => count($import->results['unmatched'] ?? []))
        @php($notFilledText = fn ($import) => $notFilled($import) === 0 ? '' : ', '.\Illuminate\Support\Number::format($notFilled($import)).' '.str('cell')->plural($notFilled($import)).' not filled in')
        {{-- Always on the page, so a completion that starts or ends is announced. --}}
        <div role="status" class="sr-only">
            @foreach ($completions as $import)
                <p wire:key="completion-status-{{ $import->public_id }}">@if ($import->failure !== null)Completing the import failed: {{ $import->failure }}@else{{ match ($import->state) { 'completing' => 'Completing the import of '.$records($import), 'completed' => 'Import complete', default => 'Import completed with rows left' } }}{{ $import->state === 'completing' ? '' : ': '.count($import->results['refused']).' refused'.$notFilledText($import) }}@endif</p>
            @endforeach
        </div>
        <div @if ($completions->contains('state', 'completing')) wire:poll.2s @endif>
            @foreach ($completions as $import)
                @php($failed = $import->failure !== null)
                @php($refused = $failed || $import->state === 'completing' ? 0 : count($import->results['refused']))
                @php($toFix = $refused > 0 || (! $failed && $import->state !== 'completing' && $notFilled($import) > 0))
                <div wire:key="completion-{{ $import->public_id }}" @class([
                    'mb-6 rounded-lg border px-4 py-3 text-sm',
                    'border-red-300 bg-red-50 text-red-900 dark:border-red-500/40 dark:bg-red-500/10 dark:text-red-200' => $failed,
                    'border-amber-300 bg-amber-50 text-amber-950 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-100' => $toFix,
                    'border-gray-200 bg-white text-gray-800 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100' => ! $failed && ! $toFix,
                ])>
                    <div class="flex flex-wrap items-start justify-between gap-x-2 gap-y-1">
                        @if ($failed)
                            <p class="font-semibold">Completing the import failed: {{ $import->failure }}</p>
                        @elseif ($import->state === 'completing')
                            <p class="font-semibold">Completing the import of {{ $records($import) }}</p>
                        @else
                            <p class="font-semibold">{{ $import->state === 'completed' ? 'Import complete' : 'Import completed with rows left' }}: {{ \Illuminate\Support\Number::format($import->results['applied']) }} applied, {{ \Illuminate\Support\Number::format($import->results['unchanged']) }} unchanged, {{ \Illuminate\Support\Number::format($import->results['skipped']) }} skipped, {{ \Illuminate\Support\Number::format(count($import->results['refused'])) }} refused{{ $notFilledText($import) }}</p>
                        @endif
                        <div class="flex items-center gap-2">
                            <x-filament::button tag="a" color="gray" size="sm" :href="route('incoming.imports.changes', $import)">Review changes</x-filament::button>
                            @if ($import->state !== 'completing')
                                {{ ($this->dismissImportAction)(['batch' => $import->public_id]) }}
                            @endif
                        </div>
                    </div>
                    <p class="mt-1 text-xs">{{ $import->state === 'completing' ? 'Started' : 'Ended' }} {{ $import->updated_at->local()->format('M j, g:i A') }}</p>
                </div>
            @endforeach
        </div>
        @if ($reviews->isNotEmpty())
            <section class="mb-6">
                <x-heading title="Imports to review" :level="2">
                    <p>Spreadsheet imports whose rows wait for review: edits and decisions on each row, saved as you go. Anyone who may import can open one and sees what the others decided.</p>
                </x-heading>
                <ul class="divide-y divide-gray-100 rounded-xl bg-white shadow-xs dark:divide-gray-700/60 dark:bg-gray-800">
                    @foreach ($reviews as $import)
                        <li wire:key="review-{{ $import->public_id }}" class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
                            <div>
                                <p class="font-medium text-gray-800 dark:text-gray-100">{{ \Illuminate\Support\Str::ucfirst($records($import)) }}, {{ \Illuminate\Support\Number::format($import->rows_count) }} {{ str('row')->plural($import->rows_count) }}{{ $import->startedBy ? ', imported by '.$import->startedBy->name : '' }}</p>
                                <p class="text-xs text-gray-500 dark:text-gray-400">Imported {{ $import->updated_at->local()->format('M j, g:i A') }}</p>
                            </div>
                            <x-filament::button tag="a" color="gray" size="sm" :href="route('incoming.imports.show', $import)">Review rows</x-filament::button>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
        @if ($keptBy)
            <div wire:key="kept-{{ $keptBy->public_id }}" class="mb-6 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-100">
                <p class="font-semibold">Kept by this undo</p>
                <p class="mt-1">These records were added by the import but are not deleted.</p>
                <ul class="mt-2 list-disc space-y-1 pl-5">
                    @foreach ($keptBy->kept as $kept)
                        <li>{{ $kept['record'] }}: {{ $kept['reason'] }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        {{-- Applying or rejecting removes the row holding the focused button, so focus moves to the list. --}}
        <section aria-label="Pending updates" tabindex="-1" class="focus:outline-none" x-data
            x-on:incoming-update-resolved.window="setTimeout(() => $el.focus(), 100)">
            {{ $this->table }}
        </section>
    </div>
    @can('imports.run')
        @livewire(\App\Livewire\Imports\SavedMappings::class, key('saved-mappings'))
    @endcan
    <x-filament-actions::modals />
</div>
