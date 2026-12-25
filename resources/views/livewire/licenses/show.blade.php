<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('software.index') }}" class="text-sm text-gray-600 hover:underline dark:text-gray-400">Software</a>
            <h1 class="mt-1 text-2xl md:text-3xl text-gray-800 dark:text-gray-100 font-bold">{{ $software->name }}</h1>
            <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">{{ collect([$software->publisher, $software->categoryLabel()])->filter()->join(' · ') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            {{ $this->addLicenseAction }}
            {{ $this->editAction }}
            {{ $this->deleteAction }}
        </div>
    </div>

    @if ($software->notes)
        <section class="rounded-xl bg-white p-6 text-sm whitespace-pre-line shadow-xs dark:bg-gray-800">{{ $software->notes }}</section>
    @endif

    @forelse ($licenses as $license)
        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800" wire:key="license-{{ $license->public_id }}">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="font-semibold text-gray-800 dark:text-gray-100">{{ $license->name ?: $license->kindLabel() }}</h2>
                    <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-gray-600 dark:text-gray-400">
                        <span>{{ $license->kindLabel() }}</span>
                        <span @class(['font-medium text-red-600 dark:text-red-400' => $license->isOverAllocated()])>{{ $license->seatLine() }} seats</span>
                        @if ($license->status === 'cancelled')<x-filament::badge color="gray">Canceled</x-filament::badge>@endif
                        @if ($line = $license->expiryLine())<x-filament::badge :color="$license->expiryColor()">{{ $line }}</x-filament::badge>@endif
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-1">
                    @if ($license->expires_on && $license->status === 'active')
                        <div class="mr-2 flex flex-wrap items-center gap-x-4 gap-y-1">
                            @foreach (['remindMe' => ($this->remindMeAction)(['license' => $license->public_id]), 'chooseSubscribers' => ($this->chooseSubscribersAction)(['license' => $license->public_id]), 'reminders' => $license->term !== 'perpetual' ? ($this->remindersAction)(['license' => $license->public_id]) : null] as $name => $action)
                                @if ($action?->isVisible())
                                    <span wire:key="license-{{ $license->public_id }}-{{ $name }}">{{ $action }}</span>
                                @endif
                            @endforeach
                        </div>
                    @endif
                    {{ ($this->editLicenseAction)(['license' => $license->public_id]) }}
                    {{ ($this->deleteLicenseAction)(['license' => $license->public_id]) }}
                </div>
            </div>

            <dl class="mt-4 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
                @foreach (array_filter([
                    'Bought from' => $license->vendor ? new \Illuminate\Support\HtmlString('<a class="underline" href="'.e(route('vendors.show', $license->vendor)).'">'.e($license->vendor->name).'</a>') : null,
                    'Order number' => $license->order_number,
                    'Purchased' => $license->purchased_on?->toFormattedDateString(),
                    'Term' => \App\Models\License::TERMS[$license->term] ?? null,
                    'Expires or renews' => $license->expires_on?->toFormattedDateString(),
                    'Cost' => $license->cost ? '$'.number_format((float) $license->cost, 2) : null,
                ], filled(...)) as $label => $value)
                    <div><dt class="text-xs text-gray-500">{{ $label }}</dt><dd class="text-gray-800 dark:text-gray-100">{{ $value }}</dd></div>
                @endforeach
                @if ($license->maskedKey())
                    <div class="sm:col-span-3">
                        <dt class="text-xs text-gray-500">Key or account</dt>
                        <dd class="flex flex-wrap items-center gap-2">
                            @if ($canManage && in_array($license->public_id, $revealed, true))
                                <code class="break-all rounded bg-gray-100 px-2 py-1 text-sm dark:bg-gray-900">{{ $license->license_key }}</code>
                            @else
                                <code class="rounded bg-gray-100 px-2 py-1 text-sm dark:bg-gray-900">{{ $license->maskedKey() }}</code>
                                @if ($canManage)
                                    <button type="button" wire:click="reveal('{{ $license->public_id }}')" class="text-sm text-blue-600 underline dark:text-blue-400">Show</button>
                                @endif
                            @endif
                        </dd>
                    </div>
                @endif
            </dl>
            @if ($license->notes)<p class="mt-3 whitespace-pre-line text-sm">{{ $license->notes }}</p>@endif
            @if ($license->expires_on && $license->status === 'active')
                @php($reminded = $reminderList->names($license->subscribers))
                <p class="mt-3 text-xs text-gray-500 break-words dark:text-gray-400" data-reminded>
                    @if ($license->term === 'perpetual')
                        Perpetual: no renewal reminders.
                    @elseif ($license->reminders_off)
                        Reminders are off for this license. Nobody is reminded, not even {{ $reminderList->whose() }} list.
                    @elseif (! $remindersOn)
                        Reminders are off for the company. An Admin can turn them on in Settings, Renewal reminders.
                    @elseif ($reminded['listed'] === [] && $reminded['extra'] === [])
                        Nobody is reminded.
                    @else
                        Reminded: {{ collect($reminded['listed'])->join(', ', ' and ') }}{{ $reminded['listed'] !== [] ? ' from '.$reminderList->whose().' list' : '' }}{{ $reminded['listed'] !== [] && $reminded['extra'] !== [] ? ', and ' : '' }}{{ collect($reminded['extra'])->join(', ', ' and ') }}.
                        @if ($listedMe)
                            You are reminded through {{ $reminderList->whose() }} list.
                        @endif
                    @endif
                </p>
            @endif

            <div class="mt-5 flex items-center justify-between gap-2">
                <h3 class="text-xs font-semibold text-gray-500 dark:text-gray-400">Seats</h3>
                @if ($license->status === 'active')
                    {{ ($this->assignSeatAction)(['license' => $license->public_id]) }}
                @endif
            </div>
            @if ($license->assignments->isEmpty())
                <p class="mt-2 text-sm text-gray-500">None given out.</p>
            @else
                <ul class="mt-2 divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
                    @foreach ($license->assignments->sortBy(fn ($s) => $s->holderName()) as $seat)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2" wire:key="seat-{{ $seat->public_id }}">
                            <span>
                                @if ($seat->employee)
                                    <a href="{{ route('employees.show', $seat->employee) }}" class="font-medium hover:underline">{{ $seat->holderName() }}</a>
                                @elseif ($seat->asset)
                                    <a href="{{ route('assets.show', $seat->asset) }}" class="font-medium hover:underline">{{ $seat->holderName() }}</a>
                                @elseif ($seat->virtualMachine)
                                    @can('network.view')<a href="{{ route('network.vms.show', $seat->virtualMachine) }}" class="font-medium hover:underline">{{ $seat->holderName() }}</a>@else{{ $seat->holderName() }}@endcan
                                    <span class="text-gray-500">virtual machine</span>
                                @endif
                                @if ($seat->isReclaimable())<x-filament::badge color="danger" class="ml-1 inline-flex">Left, reclaim it</x-filament::badge>@endif
                                @if ($seat->note)<span class="text-gray-500"> · {{ $seat->note }}</span>@endif
                            </span>
                            <span class="flex items-center gap-2 text-gray-500">since {{ $seat->assigned_on->toFormattedDateString() }} {{ ($this->removeSeatAction)(['seat' => $seat->public_id]) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @empty
        <section class="rounded-xl bg-white p-6 text-sm text-gray-500 shadow-xs dark:bg-gray-800">No licenses recorded. Add the first one: how many seats, the key, and when it renews.</section>
    @endforelse
    <livewire:vault.subject-secrets :subject="$software" :key="'secrets-'.$software->public_id" />
    <x-filament-actions::modals />
</div>
