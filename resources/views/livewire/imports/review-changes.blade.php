@php($count = fn (int $n, string $word) => \Illuminate\Support\Number::format($n).' '.str($word)->plural($n))
<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <x-heading title="Review changes" class="mb-0!">
            <p>What completing this import writes: the records it adds, the fields it changes on existing records, old beside new, and the list values it adds first. Rows left unchanged or skipped write nothing.</p>
            <p>Completing writes each record as if you had typed it, with the same checks, and the activity log names you and the spreadsheet. A row that is refused stays in the import with why, and the rest still apply. A record someone changed after the file was read goes back to Conflicts.</p>
            <p>Nothing is written until you complete the import.</p>
        </x-heading>
        <x-filament::button tag="a" color="gray" :href="route('incoming.imports.show', $batch)">Back to the import</x-filament::button>
    </div>
    <p class="text-sm text-gray-500 dark:text-gray-400">
        {{ \Illuminate\Support\Str::ucfirst($records) }} from a spreadsheet{{ $batch->startedBy ? ', imported by '.$batch->startedBy->name : '' }} on {{ $batch->created_at->local()->format('M j, g:i A') }}
    </p>

    {{-- Completing removes the button that had focus, so focus moves here. --}}
    <div role="status" tabindex="-1" class="focus:outline-none" x-data x-on:import-focus.window="setTimeout(() => $el.focus(), 100)" @if ($batch->state === 'completing') wire:poll.2s @endif>
        @if ($batch->state === 'completing')
            <x-filament::callout color="info" heading="Completing the import">
                <x-slot name="description">Each row is being written. You can leave this page; the import carries on, and what it did shows here when it ends.</x-slot>
            </x-filament::callout>
        @elseif (in_array($batch->state, ['discarded', 'expired'], true))
            <x-filament::callout color="gray" :heading="$batch->state === 'discarded' ? 'This import was discarded' : 'This import expired'">
                <x-slot name="description">{{ $batch->state === 'expired' ? 'No one changed it for '.\App\Models\ImportBatch::EXPIRES_DAYS.' days. ' : '' }}{{ ! $batch->wroteRecords() ? 'Nothing from it was written to records.' : 'The rows already applied stay; the rows left were deleted.' }}</x-slot>
            </x-filament::callout>
        @elseif ($batch->results !== null)
            @php($refused = $batch->results['refused'])
            @php($notFilled = $batch->results['unmatched'] ?? [])
            <x-filament::callout :color="$refused === [] && $notFilled === [] && $batch->results['stale'] === 0 ? 'success' : 'warning'" :heading="$batch->state === 'completed' ? 'Import complete' : 'Some rows are left to review'">
                <x-slot name="description">
                    <p>{{ \Illuminate\Support\Number::format($batch->results['applied']) }} applied, {{ \Illuminate\Support\Number::format($batch->results['unchanged']) }} unchanged, {{ \Illuminate\Support\Number::format($batch->results['skipped']) }} skipped, {{ \Illuminate\Support\Number::format(count($refused)) }} refused.</p>
                    @if ($batch->results['stale'] > 0)
                        <p class="mt-1">{{ $count($batch->results['stale'], 'row') }} changed on the record since the file was read. Check {{ $batch->results['stale'] === 1 ? 'it' : 'them' }}, then complete again.</p>
                    @endif
                    @if ($refused !== [])
                        <ul class="mt-2 list-disc space-y-1 pl-5">
                            @foreach (array_slice($refused, 0, 20) as $line)
                                <li>Row {{ $line['row'] }}: {{ $line['reason'] }}</li>
                            @endforeach
                        </ul>
                        @if (count($refused) > 20)
                            <p class="mt-1">And {{ $count(count($refused) - 20, 'more row') }} refused, under Needs fixing in the import.</p>
                        @endif
                    @endif
                    @if ($notFilled !== [])
                        {{-- Every one is listed: the rows they were on are gone from the import. --}}
                        <p class="mt-2">{{ $count(count($notFilled), 'cell') }} not filled in. Pick someone on the record, or correct the email and import the file again.</p>
                        <ul class="mt-2 list-disc space-y-1 pl-5 wrap-anywhere">
                            @foreach ($notFilled as $line)
                                <li>Row {{ $line['row'] }}: {{ $line['reason'] }}</li>
                            @endforeach
                        </ul>
                    @endif
                </x-slot>
            </x-filament::callout>
            @if ($batch->state === 'completed')
                <div class="mt-4">
                    <x-filament::button tag="a" color="gray" :href="route('incoming.index')">Back to Incoming updates</x-filament::button>
                </div>
            @endif
        @endif
        @if ($batch->state === 'done' && $batch->failure)
            <x-filament::callout color="danger" :heading="$batch->failure" class="mt-4" />
        @endif
    </div>

    @if (in_array($batch->state, ['done', 'completing'], true))
        {{-- Rows on the left, the summary and Complete beside them. --}}
        <div class="flex flex-col gap-6 lg:flex-row lg:items-start">
            <div class="min-w-0 flex-1 space-y-6">
                @if ($proposed !== [])
                    <section class="rounded-xl border border-violet-200 bg-violet-50 px-5 py-4 text-sm text-violet-900 dark:border-violet-500/30 dark:bg-violet-500/10 dark:text-violet-200">
                        <x-heading :level="2" title="Proposed list values" flush />
                        <p class="mt-1">Added before the records that use them.</p>
                        <ul class="mt-2 flex flex-wrap gap-1.5">
                            @foreach ($proposed as $value)
                                <li class="rounded-md bg-white px-2 py-0.5 font-medium dark:bg-gray-800">{{ $value }}</li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                @forelse ($sections as $section => $plans)
                    <section class="rounded-xl bg-white shadow-xs dark:bg-gray-800" wire:key="section-{{ \Illuminate\Support\Str::slug($section) }}">
                        <x-heading :level="2" :title="$section" flush class="border-b border-gray-100 px-5 py-4 dark:border-gray-700/60">
                            <x-slot:after><span class="text-base font-normal text-gray-500 dark:text-gray-400">{{ \Illuminate\Support\Number::format(count($plans)) }}</span></x-slot:after>
                        </x-heading>
                        <ul class="divide-y divide-gray-100 dark:divide-gray-700/60">
                            @foreach (array_slice($plans, 0, \App\Livewire\Imports\ReviewChanges::SHOWN) as $plan)
                                @php($row = $plan['row'])
                                <li wire:key="plan-{{ $row->public_id }}" class="grid gap-2 px-5 py-4 text-sm sm:grid-cols-[minmax(0,12rem)_7rem_minmax(0,1fr)] sm:items-start sm:gap-4">
                                    <div class="min-w-0">
                                        <p class="truncate font-medium text-gray-800 dark:text-gray-100">{{ $title($row) }}</p>
                                        <p class="text-xs text-gray-500 dark:text-gray-400">Row {{ $row->row }}</p>
                                    </div>
                                    <div>
                                        <x-filament::badge :color="match ($plan['action']) { 'new' => 'success', 'update' => 'info', 'review' => 'warning', default => 'gray' }">
                                            {{ match ($plan['action']) { 'new' => 'New', 'update' => 'Update', 'review' => 'To review', 'skipped' => 'Skipped', default => 'Unchanged' } }}
                                        </x-filament::badge>
                                    </div>
                                    <div class="min-w-0 break-words text-gray-600 dark:text-gray-300">
                                        @if ($plan['action'] === 'review')
                                            {{ $waitsFor($row) }}
                                        @elseif ($plan['action'] === 'skipped')
                                            Nothing is written.
                                        @elseif ($plan['action'] === 'new')
                                            {{ $summary($row) }}
                                        @elseif ($plan['fields'] === [])
                                            No field changes.
                                        @else
                                            <dl class="space-y-1">
                                                @foreach ($plan['fields'] as $field => $change)
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <dt class="w-32 shrink-0 text-gray-500 dark:text-gray-400">{{ $label($field) }}</dt>
                                                        <dd class="flex min-w-0 flex-wrap items-center gap-2">
                                                            @if (\App\Imports\RecordTypes::adds($batch->record_type, $field))
                                                                @foreach (\App\Imports\RecordTypes::additions($batch->record_type, $field, $change['old'], $change['new']) as $addition)
                                                                    <span class="min-w-0 rounded-sm bg-emerald-50 px-2 py-0.5 wrap-anywhere text-emerald-900 dark:bg-emerald-500/10 dark:text-emerald-200">{{ ucfirst($addition) }}</span>
                                                                @endforeach
                                                            @else
                                                                <span class="min-w-0 rounded-sm bg-red-50 px-2 py-0.5 wrap-anywhere text-red-900 dark:bg-red-500/10 dark:text-red-200">{{ $shown($field, $change['old']) ?? 'Blank' }}</span>
                                                                <span aria-hidden="true">&rarr;</span><span class="sr-only">to</span>
                                                                <span class="min-w-0 rounded-sm bg-emerald-50 px-2 py-0.5 wrap-anywhere text-emerald-900 dark:bg-emerald-500/10 dark:text-emerald-200">{{ $shown($field, $change['new']) ?? 'Blank' }}</span>
                                                            @endif
                                                        </dd>
                                                    </div>
                                                @endforeach
                                            </dl>
                                        @endif
                                        @if (in_array($plan['action'], ['new', 'update', 'unchanged'], true))
                                            @foreach ($unmatched($row) as $reason)
                                                <p class="mt-1 text-amber-800 dark:text-amber-300">{{ $reason }}</p>
                                            @endforeach
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                        @if (count($plans) > \App\Livewire\Imports\ReviewChanges::SHOWN)
                            <p class="border-t border-gray-100 px-5 py-3 text-sm text-gray-500 dark:border-gray-700/60 dark:text-gray-400">And {{ $count(count($plans) - \App\Livewire\Imports\ReviewChanges::SHOWN, 'more row') }}. Export CSV on the import lists every row.</p>
                        @endif
                    </section>
                @empty
                    <p class="rounded-xl bg-white px-5 py-10 text-center text-sm text-gray-500 shadow-xs dark:bg-gray-800 dark:text-gray-400">No row writes anything.</p>
                @endforelse
            </div>

            <aside class="rounded-xl bg-white p-5 shadow-xs lg:w-72 xl:w-80 dark:bg-gray-800" aria-label="Summary">
                <x-heading :level="2" title="Summary" />
                <ul class="mb-4 text-sm">
                    @foreach (['new' => 'New records', 'update' => 'Updates', 'unchanged' => 'Unchanged', 'skipped' => 'Skipped', 'review' => 'To review'] as $key => $name)
                        <li class="flex justify-between border-b border-gray-200 py-3 dark:border-gray-700/60">
                            <span>{{ $name }}</span>
                            <span @class(['font-medium', 'text-amber-600 dark:text-amber-400' => $key === 'review' && $counts[$key] > 0, 'text-gray-800 dark:text-gray-100' => ! ($key === 'review' && $counts[$key] > 0)])>{{ \Illuminate\Support\Number::format($counts[$key]) }}</span>
                        </li>
                    @endforeach
                </ul>
                <div class="flex flex-col gap-3">
                    @if ($pending !== null)
                        <p class="text-sm text-gray-600 dark:text-gray-300">{{ $pending }}</p>
                        <x-filament::button tag="a" class="w-full" :href="route('incoming.imports.show', ['batch' => $batch, 'tab' => $firstPending])">Review remaining ({{ \Illuminate\Support\Number::format($counts['review']) }})</x-filament::button>
                    @endif
                    <div class="[&_.fi-btn]:w-full">{{ $this->completeAction }}</div>
                </div>
            </aside>
        </div>
    @endif
    <x-filament-actions::modals />
</div>
