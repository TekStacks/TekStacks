<section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Checklists</h2>
        {{ $this->startChecklistAction }}
    </div>
    @if ($checklists->isEmpty())
        <p class="mt-4 text-sm text-gray-500">None started.</p>
    @else
        <ul class="mt-4 divide-y divide-gray-100 dark:divide-gray-700/60">
            @foreach ($checklists as $checklist)
                <li class="flex flex-wrap items-baseline justify-between gap-2 py-2 text-sm">
                    <a href="{{ route('checklists.show', $checklist) }}" class="font-medium hover:underline">{{ $checklist->name }}</a>
                    <span class="text-gray-600 dark:text-gray-400">
                        @switch ($checklist->state())
                            @case ('done') Done {{ $checklist->completed_at->local()->toFormattedDateString() }} @break
                            @case ('cancelled') Canceled @break
                            @default {{ $checklist->progressLine() }} done
                                @if ($checklist->due_on) · <span @class(['font-medium text-red-600 dark:text-red-400' => $checklist->isOverdue()])>due {{ $checklist->due_on->toFormattedDateString() }}</span>@endif
                        @endswitch
                    </span>
                </li>
            @endforeach
        </ul>
    @endif
    <x-filament-actions::modals />
</section>
