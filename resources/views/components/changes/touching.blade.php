@props(['subject'])
@php
    $tenant = app(\App\Tenancy\Tenancy::class)->tenant();
    $changes = $tenant->hasFeature(\App\Features\Feature::ChangeLog) && auth()->user()->can('changes.view')
        ? \App\Models\Change::where(fn ($q) => $q->whereHas('targets', fn ($t) => $t->where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey()))
                ->when($subject instanceof \App\Models\File, fn ($q) => $q->orWhereHas('files', fn ($f) => $f->where('file_id', $subject->getKey()))))
            ->orderByRaw('coalesce(done_at, planned_for, created_at) desc')->limit(10)->get()
        : collect();
@endphp
@if ($changes->isNotEmpty())
    <section {{ $attributes->merge(['class' => 'rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800']) }}>
        <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Changes</h2>
        <ul class="mt-3 space-y-2 text-sm">
            @foreach ($changes as $change)
                <li class="flex flex-wrap items-baseline justify-between gap-2">
                    <a href="{{ route('changes.show', $change) }}" class="font-medium hover:underline">{{ $change->title }}</a>
                    <span class="text-gray-500">{{ $change->statusLabel() }}@if ($change->when()) · {{ $change->when()->local()->toFormattedDateString() }}@endif</span>
                </li>
            @endforeach
        </ul>
    </section>
@endif
