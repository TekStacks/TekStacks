@php
    $details = array_filter([
        'Email' => $employee->email ? new \Illuminate\Support\HtmlString('<a class="underline" href="mailto:'.e($employee->email).'">'.e($employee->email).'</a>') : null,
        'Desk phone' => trim(($employee->phone ?? '').($employee->extension ? ' ext. '.$employee->extension : '')) ?: null,
        'Mobile' => $employee->mobile,
        'Job title' => $employee->job_title,
        'Location' => $employee->location ? new \Illuminate\Support\HtmlString('<a class="underline" href="'.e(route('locations.show', $employee->location)).'">'.e($employee->location->name).'</a>') : null,
        'Department' => $employee->department?->name,
        'Client' => app(\App\Tenancy\Tenancy::class)->tenant()->managesClients() ? $employee->organization?->name : null,
    ], filled(...));
    // Where each imported detail came from and when, by its label. The desk phone has one only when each part it shows does.
    $deskParts = array_keys(array_filter(['phone' => $employee->phone, 'extension' => $employee->extension], filled(...)));
    $deskOrigin = $deskParts !== [] && array_diff($deskParts, array_keys($origins)) === [] ? $origins[$deskParts[0]] : null;
    $detailOrigins = ['Email' => $origins['email'] ?? null, 'Desk phone' => $deskOrigin, 'Mobile' => $origins['mobile'] ?? null,
        'Job title' => $origins['job_title'] ?? null, 'Location' => $origins['location'] ?? null, 'Department' => $origins['department'] ?? null];
    $equipment = fn ($custody) => trim(($custody->asset?->manufacturer?->name ?? '').' '.($custody->asset?->model ?? '')) ?: ($custody->asset?->type?->name ?? 'Equipment');
@endphp

<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('employees.index') }}" class="text-sm text-gray-600 hover:underline dark:text-gray-400">Employees</a>
            <h1 class="mt-1 text-2xl md:text-3xl text-gray-800 dark:text-gray-100 font-bold">{{ $employee->name }}</h1>
            <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                @if ($employee->job_title)<span>{{ $employee->job_title }}</span>@endif
                @if ($employee->is_contractor)<span class="rounded bg-amber-100 px-1.5 py-0.5 text-xs text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">Contractor</span>@endif
                @unless ($employee->account_enabled)<span class="rounded bg-gray-200 px-1.5 py-0.5 text-xs text-gray-700 dark:bg-gray-700 dark:text-gray-300">Left</span>@endunless
            </p>
            @if ($origins['name'] ?? null)
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Name {{ lcfirst($origins['name']) }}</p>
            @endif
        </div>
        @if ($employee->account_enabled && auth()->user()->can('create', \App\Models\Asset::class) && auth()->user()->can('assets.assign'))
            <x-filament::button tag="a" href="{{ route('assets.create', ['for' => $employee->public_id]) }}">Add equipment for {{ \Illuminate\Support\Str::before($employee->name, ' ') }}</x-filament::button>
        @endif
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
            <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Details</h2>
            <dl class="mt-4 space-y-3">
                @forelse ($details as $label => $value)
                    <div>
                        <dt class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                        <dd class="text-sm">{{ $value }}</dd>
                        @if ($detailOrigins[$label] ?? null)
                            <dd class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $detailOrigins[$label] }}</dd>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-gray-500">Nothing recorded yet.</p>
                @endforelse
            </dl>
        </section>

        <div class="space-y-6 lg:col-span-2">
            <x-docs.mentioned-in :names="[$employee->name, $employee->email]" />
            <x-changes.touching :subject="$employee" />
            <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
                <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Has now</h2>
                @if ($current->isEmpty())
                    <p class="mt-4 text-sm text-gray-500">No equipment assigned.</p>
                @else
                    <ul class="mt-4 divide-y divide-gray-100 dark:divide-gray-700/60">
                        @foreach ($current as $custody)
                            <li class="flex flex-wrap items-baseline justify-between gap-2 py-2 text-sm">
                                <a href="{{ route('assets.show', $custody->asset) }}" class="font-medium hover:underline">{{ $equipment($custody) }}
                                    @if ($custody->asset?->asset_tag)<span class="ml-1 font-normal text-gray-500">{{ $custody->asset->asset_tag }}</span>@endif
                                </a>
                                <span class="text-gray-600 dark:text-gray-400">
                                    since {{ $custody->started_at->local()->toFormattedDateString() }}
                                    @if ($custody->isLoan()) · <span @class(['font-medium text-red-600 dark:text-red-400' => $custody->isOverdue()])>{{ $custody->loanDescription() }}</span>@endif
                                    @if (filled($custody->accessories)) · with {{ implode(', ', $custody->accessories) }}@endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
                <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Had before</h2>
                @if ($past->isEmpty())
                    <p class="mt-4 text-sm text-gray-500">Nothing returned yet.</p>
                @else
                    <ul class="mt-4 divide-y divide-gray-100 dark:divide-gray-700/60">
                        @foreach ($past as $custody)
                            <li class="flex flex-wrap items-baseline justify-between gap-2 py-2 text-sm">
                                <a href="{{ route('assets.show', $custody->asset) }}" class="hover:underline">{{ $equipment($custody) }}
                                    @if ($custody->asset?->asset_tag)<span class="ml-1 text-gray-500">{{ $custody->asset->asset_tag }}</span>@endif
                                </a>
                                <span class="text-gray-600 dark:text-gray-400">
                                    {{ $custody->started_at->local()->toFormattedDateString() }} to {{ $custody->ended_at->local()->toFormattedDateString() }}
                                    @if (filled($custody->accessories_missing)) · <span class="text-red-600 dark:text-red-400">missing {{ implode(', ', $custody->accessories_missing) }}</span>@endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            @if (app(\App\Tenancy\Tenancy::class)->tenant()->hasFeature(\App\Features\Feature::Licenses) && auth()->user()->can('licenses.view'))
                <livewire:licenses.subject-seats :subject="$employee" :key="'seats-'.$employee->public_id" />
            @endif

            @if (app(\App\Tenancy\Tenancy::class)->tenant()->hasFeature(\App\Features\Feature::Checklists) && auth()->user()->can('checklists.view'))
                <livewire:checklists.subject-checklists :subject="$employee" :key="'checklists-'.$employee->public_id" />
            @endif
            @foreach ($sections as $section)
                @livewire($section->component, ['subject' => $employee], key('section-'.$section->component.'-'.$employee->public_id))
            @endforeach
        </div>
    </div>
</div>
