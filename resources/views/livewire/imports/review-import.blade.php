<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <x-heading title="Review the import" class="mb-0!">
            <p>Each row of the file, as it was read. Open a row with its pencil or plus to type a value, or to compare it with the record it changes and copy a current value over the imported one. Every edit and decision is saved as you leave the field, and anyone else reviewing this import sees it. To give many rows the same value, tick them and press Set a field.</p>
            <p>Where the record and the file hold different values, choose Keep existing or Use imported. A blank field on the record is filled either way, and a blank in the file never clears a value. A row that matches two records waits for you to pick one, or to create it as new.</p>
            <p>Nothing is written to records from this page. Review changes shows what completing the import writes, and completes it. Export CSV downloads every row as it stands, and Discard import deletes the rows and writes nothing.</p>
        </x-heading>
        <div class="flex flex-wrap items-center gap-2">
            <x-filament::button tag="a" color="gray" :href="route('incoming.index')">Incoming updates</x-filament::button>
            @if ($batch->state === 'done')
                <x-filament::button color="gray" wire:click="exportCsv">Export CSV</x-filament::button>
                {{ $this->discardAction }}
            @endif
            @if (in_array($batch->state, ['done', 'completing', 'completed'], true))
                <x-filament::button tag="a" :href="route('incoming.imports.changes', $batch)">Review changes</x-filament::button>
            @endif
        </div>
    </div>
    <p class="text-sm text-gray-500 dark:text-gray-400">
        {{ \Illuminate\Support\Str::ucfirst($records) }} from a spreadsheet{{ ', '.\Illuminate\Support\Number::format($tabs['all']).' '.str('row')->plural($tabs['all']) }}{{ $batch->startedBy ? ', imported by '.$batch->startedBy->name : '' }} on {{ $batch->created_at->local()->format('M j, g:i A') }}
    </p>

    @if ($batch->state !== 'done')
        {{-- Discarding removes the button that had focus, so focus moves here. --}}
        <div tabindex="-1" class="focus:outline-none" x-data x-on:import-focus.window="setTimeout(() => $el.focus(), 100)">
        <x-filament::callout color="gray" :heading="match ($batch->state) { 'completing' => 'This import is being completed', 'completed' => 'This import was completed', 'discarded' => 'This import was discarded', 'expired' => 'This import expired', default => 'This import is still being read' }">
            <x-slot name="description">{{ match ($batch->state) { 'completing', 'completed' => 'Review changes shows what completing it wrote.', 'discarded', 'expired' => ! $batch->wroteRecords() ? 'Nothing from it was written to records.' : 'The rows already applied stay; the rows left were deleted.', default => 'Its rows show here once the file is read.' } }}</x-slot>
        </x-filament::callout>
        </div>
    @else
        {{-- After an action removes or disables the control that had focus, focus moves to the one the page names. --}}
        <section class="rounded-xl bg-white shadow-xs focus:outline-none dark:bg-gray-800" aria-label="Import rows" tabindex="-1" data-focus="rows" x-data
            x-on:review-focus.window="const detail = $event.detail; setTimeout(() => window.reviewFocus($el, detail), detail.force ? 300 : 50)">
            <div class="flex flex-col gap-3 border-b border-gray-200 px-4 py-3 2xl:flex-row 2xl:items-center 2xl:justify-between dark:border-gray-700/60">
                <div class="-mx-1 overflow-x-auto">
                    <x-filament::tabs label="Rows">
                        @foreach (\App\Livewire\Imports\ReviewImport::TABS as $key => $label)
                            <x-filament::tabs.item :active="$tab === $key" wire:click="$set('tab', '{{ $key }}')" :badge="\Illuminate\Support\Number::format($tabs[$key])"
                                :badge-color="match ($key) { 'fixing' => 'danger', 'conflicts' => 'warning', default => 'gray' }">
                                {{ $label }}
                            </x-filament::tabs.item>
                        @endforeach
                    </x-filament::tabs>
                </div>
                <div class="flex w-full items-center gap-2 2xl:w-auto">
                    <x-filament::button color="gray" size="sm" class="shrink-0 whitespace-nowrap" :disabled="$expandable === []" wire:click="expandAll">{{ $allOpen ? 'Collapse all' : 'Expand all' }}</x-filament::button>
                <div class="min-w-0 flex-1 2xl:w-64 2xl:flex-none">
                    <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
                        <x-filament::input type="search" wire:model.live.debounce.400ms="search" placeholder="Search rows" aria-label="Search rows" />
                    </x-filament::input.wrapper>
                </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 border-b border-gray-200 bg-gray-50 px-4 py-2 text-sm text-gray-600 dark:border-gray-700/60 dark:bg-gray-900/20 dark:text-gray-300">
                <span class="mr-auto">{{ \Illuminate\Support\Number::format($awaiting) }} {{ str('row')->plural($awaiting) }} with fields to decide, across all pages</span>
                {{ $this->keepAllExistingAction }}
                {{ $this->useAllImportedAction }}
            </div>

            @if ($onPage !== [] || $ticked !== [])
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-gray-200 px-4 py-2 text-sm text-gray-600 dark:border-gray-700/60 dark:text-gray-300">
                    <label class="flex items-center gap-2 py-1 font-medium">
                        <input type="checkbox" class="form-checkbox focus-visible:ring-2! focus-visible:ring-blue-500! focus-visible:ring-offset-2! dark:focus-visible:ring-offset-gray-800!" wire:model.live="pageTicked" data-focus="tick-page" @disabled($onPage === [])>
                        Tick this page
                    </label>
                    <span class="mr-auto" role="status">{{ $ticked === [] ? 'No rows ticked' : \Illuminate\Support\Number::format(count($ticked)).' '.str('row')->plural(count($ticked)).' ticked' }}{{ $tickedElsewhere === 0 ? '' : ', '.\Illuminate\Support\Number::format($tickedElsewhere).' of them not on this page' }}</span>
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($pages > 1)
                            <x-filament::button color="gray" size="sm" wire:click="tickAll">Tick all {{ \Illuminate\Support\Number::format($tickable) }} rows on every page</x-filament::button>
                        @endif
                        @if ($ticked !== [])
                            <x-filament::button color="gray" size="sm" wire:click="untickAll">Untick all</x-filament::button>
                        @endif
                        {{ $this->setFieldAction }}
                    </div>
                </div>
            @endif

            @if ($visible->isEmpty())
                <p class="px-4 py-10 text-center text-sm text-gray-500 dark:text-gray-400">No rows to show.</p>
            @else
                {{-- Wide screens: one table row per file row, its columns scrolling sideways. --}}
                {{-- A control that takes focus behind the columns that stay in place is scrolled out from under them. --}}
                <div class="hidden scroll-pr-36 scroll-pl-56 overflow-x-auto md:block" data-scroll
                    x-data x-on:focusin="const target = $event.target; if (target.closest('.sticky')) return; const box = target.getBoundingClientRect(), view = $el.getBoundingClientRect(), left = view.left + 256, right = view.right - 144; if (box.left < left) $el.scrollLeft -= left - box.left + 8; else if (box.right > right) $el.scrollLeft += box.right - right + 8">
                    <table class="w-full table-auto text-sm dark:text-gray-300">
                        <thead class="border-b border-gray-100 bg-gray-50 text-left text-xs font-semibold uppercase text-gray-500 dark:border-gray-700/60 dark:bg-gray-900/20 dark:text-gray-400">
                            <tr>
                                <th class="sticky left-0 z-10 w-12 min-w-12 bg-gray-50 px-2 py-3 pl-4 dark:bg-gray-800"><span class="sr-only">Open</span></th>
                                <th class="sticky left-12 z-10 w-44 min-w-44 border-r border-gray-100 bg-gray-50 px-2 py-3 whitespace-nowrap dark:border-gray-700/60 dark:bg-gray-800">Row</th>
                                @foreach ($columns as $label)
                                    <th class="min-w-36 px-2 py-3 whitespace-nowrap">{{ $label }}</th>
                                @endforeach
                                <th class="sticky right-0 z-10 min-w-36 border-l border-gray-100 bg-gray-50 px-2 py-3 pr-4 whitespace-nowrap dark:border-gray-700/60 dark:bg-gray-800">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                            @foreach ($visible as $row)
                                @include('livewire.imports.review-import-row', ['row' => $row])
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Phones: each row as a card. --}}
                <ul class="divide-y divide-gray-100 md:hidden dark:divide-gray-700/60">
                    @foreach ($visible as $row)
                        @include('livewire.imports.review-import-card', ['row' => $row])
                    @endforeach
                </ul>
            @endif

            <div class="flex flex-col gap-3 border-t border-gray-200 px-4 py-3 text-sm text-gray-500 sm:flex-row sm:items-center sm:justify-between dark:border-gray-700/60 dark:text-gray-400" aria-live="polite">
                <span>{{ $total === 0 ? 0 : \Illuminate\Support\Number::format(($page - 1) * $perPage + 1) }} to {{ \Illuminate\Support\Number::format(($page - 1) * $perPage + $visible->count()) }} of {{ \Illuminate\Support\Number::format($total) }} {{ str('row')->plural($total) }}</span>
                <label class="flex items-center gap-2">
                    Rows per page
                    <x-filament::input.wrapper class="w-20">
                        <x-filament::input.select wire:model.live="perPage">
                            @foreach (\App\Livewire\Imports\ReviewImport::PAGE_SIZES as $size)
                                <option value="{{ $size }}">{{ $size }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
                <div class="flex items-center gap-3">
                    <x-filament::button color="gray" size="sm" :disabled="$page <= 1" wire:click="previousPage">Previous</x-filament::button>
                    <span>Page {{ $page }} of {{ $pages }}</span>
                    <x-filament::button color="gray" size="sm" :disabled="$page >= $pages" wire:click="nextPage">Next</x-filament::button>
                </div>
            </div>
        </section>
    @endif
    <x-filament-actions::modals />
</div>
