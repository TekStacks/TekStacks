@php($state = $checklist->state())
<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('checklists.index') }}" class="text-sm text-gray-600 hover:underline dark:text-gray-400">Checklists</a>
            <h1 class="mt-1 text-2xl md:text-3xl text-gray-800 dark:text-gray-100 font-bold">{{ $checklist->name }}</h1>
            <p class="mt-2 flex flex-wrap items-center gap-2 text-sm text-gray-600 dark:text-gray-400">
                @if ($checklist->subjectName())
                    <span>For @if ($checklist->subjectUrl())<a href="{{ $checklist->subjectUrl() }}" class="font-medium underline">{{ $checklist->subjectName() }}</a>@else{{ $checklist->subjectName() }}@endif</span>
                @endif
                <x-filament::badge :color="match ($state) { 'done' => 'success', 'cancelled' => 'gray', default => 'warning' }">
                    {{ $state === 'open' ? $checklist->progressLine().' done' : \App\Models\Checklist::STATES[$state] }}
                </x-filament::badge>
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            {{ $this->printStatusTagAction }}
            {{ $this->editAction }}
            {{ $this->cancelAction }}
            {{ $this->reopenAction }}
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800 lg:col-span-2">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Steps</h2>
                {{ $this->addStepAction }}
            </div>
            <ul class="mt-3 divide-y divide-gray-100 dark:divide-gray-700/60">
                @forelse ($checklist->items as $item)
                    <li class="flex items-start gap-3 py-3" wire:key="step-{{ $item->public_id }}">
                        <input type="checkbox" id="step-{{ $item->public_id }}" @checked($item->done_at) @disabled(! $canWork)
                            {{-- The wipe step asks how before it ticks, so the box waits for the answer. --}}
                            @if ($item->does === 'wipe' && ! $item->done_at) wire:click.prevent="toggle('{{ $item->public_id }}')" @else wire:click="toggle('{{ $item->public_id }}')" @endif
                            class="mt-0.5 h-5 w-5 shrink-0 rounded border-gray-300 text-blue-500 focus:ring-blue-500 disabled:opacity-60 dark:border-gray-600 dark:bg-gray-900">
                        <div class="min-w-0 flex-1">
                            <label for="step-{{ $item->public_id }}" @class(['text-sm', 'text-gray-800 dark:text-gray-100' => ! $item->done_at, 'text-gray-500 line-through' => $item->done_at])>{{ $item->title }}</label>
                            @if ($item->asset)
                                <a href="{{ route('assets.show', $item->asset) }}" class="ml-1 text-xs text-gray-500 underline">open</a>
                            @endif
                            @if ($item->details)<p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $item->details }}</p>@endif
                            @if ($item->does === 'wipe' && $item->done_at && $checklist->subject instanceof \App\Models\Asset && $checklist->subject->wipeLine())
                                <p class="mt-0.5 text-xs text-gray-600 dark:text-gray-300">Drive {{ $checklist->subject->wipeLine() }}.</p>
                            @elseif ($item->does === 'dispose' && ! $item->done_at && $checklist->subject instanceof \App\Models\Asset)
                                <a href="{{ route('assets.show', $checklist->subject) }}" class="mt-0.5 inline-block text-xs font-medium text-blue-600 hover:underline dark:text-blue-400">Open {{ $checklist->subject->asset_tag ?? 'the equipment' }} to dispose of it</a>
                            @endif
                            @if ($item->done_at)
                                <p class="mt-0.5 text-xs text-gray-500">{{ $item->doneBy?->name ?? 'Someone' }}, {{ $item->done_at->local()->format('M j, g:i a') }}</p>
                            @endif
                        </div>
                        @if ($canWork && ! $item->done_at)
                            {{ ($this->deleteStepAction)(['item' => $item->public_id]) }}
                        @endif
                    </li>
                @empty
                    <li class="py-3 text-sm text-gray-500">No steps. Add one.</li>
                @endforelse
            </ul>
        </section>

        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
            <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Details</h2>
            <dl class="mt-3 space-y-3 text-sm">
                <div><dt class="text-xs text-gray-500">Due</dt><dd @class(['font-medium text-red-600 dark:text-red-400' => $checklist->isOverdue()])>{{ $checklist->due_on?->toFormattedDateString() ?? 'No date' }}</dd></div>
                <div><dt class="text-xs text-gray-500">For</dt><dd>{{ $checklist->assignee?->name ?? 'Anyone' }}</dd></div>
                <div><dt class="text-xs text-gray-500">Started</dt><dd>{{ $checklist->created_at->local()->toFormattedDateString() }}@if ($checklist->starterName()) by {{ $checklist->starterName() }}@endif</dd></div>
                @if ($checklist->completed_at)
                    <div><dt class="text-xs text-gray-500">Done</dt><dd>{{ $checklist->completed_at->local()->toFormattedDateString() }}</dd></div>
                @endif
                @if ($checklist->template)
                    <div><dt class="text-xs text-gray-500">From the template</dt><dd>{{ $checklist->template->name }}</dd></div>
                @endif
            </dl>
        </section>
    </div>
    <x-filament-actions::modals />
</div>
