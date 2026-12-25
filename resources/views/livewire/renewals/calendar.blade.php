@php
    $dot = ['warranty' => 'bg-sky-500', 'end_of_life' => 'bg-gray-400', 'loan' => 'bg-amber-500', 'license' => 'bg-green-500', 'service' => 'bg-blue-600', 'secret' => 'bg-rose-500'];
@endphp
<div class="space-y-6">
    <x-heading title="Renewals">
        <p>Everything with a date coming up: warranties and end of life, loaner equipment due back, licenses and services that expire or renew. Read from each record, so it is always current.</p>
    </x-heading>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            @foreach ($available as $kind)
                <button type="button" wire:click="toggleKind('{{ $kind }}')" @class(['inline-flex items-center gap-2 rounded-full border px-3 py-1 text-sm',
                    'border-blue-500 bg-blue-50 text-blue-700 dark:bg-blue-500/10 dark:text-blue-300' => in_array($kind, $kinds, true),
                    'border-gray-200 bg-white text-gray-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300' => ! in_array($kind, $kinds, true)])>
                    <span class="h-2 w-2 rounded-full {{ $dot[$kind] }}"></span>{{ \App\Renewals\Renewals::KINDS[$kind] }}
                </button>
            @endforeach
        </div>
        <div class="flex items-center gap-1 rounded-lg border border-gray-200 bg-white p-0.5 text-sm dark:border-gray-700 dark:bg-gray-800">
            <button type="button" wire:click="$set('view', 'month')" @class(['rounded-md px-3 py-1', 'bg-gray-100 font-medium dark:bg-gray-700' => $view === 'month'])>Month</button>
            <button type="button" wire:click="$set('view', 'list')" @class(['rounded-md px-3 py-1', 'bg-gray-100 font-medium dark:bg-gray-700' => $view === 'list'])>Next 90 days</button>
        </div>
    </div>

    @if ($view === 'month')
        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <section class="rounded-xl bg-white shadow-xs dark:bg-gray-800">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-4 py-3 dark:border-gray-700/60">
                <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-100">{{ $first->format('F Y') }}</h2>
                <div class="flex flex-wrap items-center gap-1">
                    <div class="flex items-center gap-1">
                        <label class="sr-only" for="renewals-pick-month">Month</label>
                        <select id="renewals-pick-month" wire:model.live="shownMonth" class="form-select w-auto py-1 text-sm">
                            @foreach (range(1, 12) as $m)
                                <option value="{{ $m }}" @selected($m === $first->month)>{{ \Illuminate\Support\Carbon::create(2000, $m, 1)->format('F') }}</option>
                            @endforeach
                        </select>
                        <label class="sr-only" for="renewals-pick-year">Year</label>
                        <select id="renewals-pick-year" wire:model.live="shownYear" class="form-select w-auto py-1 text-sm">
                            @foreach ($this->years() as $y)
                                <option value="{{ $y }}" @selected($y === $first->year)>{{ $y }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex shrink-0 items-center gap-1">
                        <button type="button" wire:click="today" class="rounded-md px-3 py-1 text-sm hover:bg-gray-100 dark:hover:bg-gray-700">Today</button>
                        <button type="button" wire:click="previous" class="rounded-md p-1.5 hover:bg-gray-100 dark:hover:bg-gray-700" aria-label="Previous month"><x-filament::icon icon="heroicon-o-chevron-left" class="h-5 w-5" /></button>
                        <button type="button" wire:click="next" class="rounded-md p-1.5 hover:bg-gray-100 dark:hover:bg-gray-700" aria-label="Next month"><x-filament::icon icon="heroicon-o-chevron-right" class="h-5 w-5" /></button>
                    </div>
                </div>
            </div>
            <div class="grid grid-cols-7 border-b border-gray-100 text-center text-xs font-semibold uppercase text-gray-400 dark:border-gray-700/60">
                @foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $day)<div class="py-2">{{ $day }}</div>@endforeach
            </div>
            <div class="grid grid-cols-7">
                @for ($day = $from->copy(); $day->lte($to); $day->addDay())
                    @php($items = $byDay->get($day->toDateString(), collect()))
                    <div @class(['min-h-28 border-b border-r border-gray-100 p-1.5 text-xs dark:border-gray-700/60', 'bg-gray-50 dark:bg-gray-900/40' => $day->month !== $first->month])>
                        <div @class(['mb-1 inline-flex h-6 w-6 items-center justify-center rounded-full text-xs', 'bg-blue-500 font-semibold text-white' => $day->isToday(), 'text-gray-400' => ! $day->isToday() && $day->month !== $first->month])>{{ $day->day }}</div>
                        @foreach ($items->take(3) as $item)
                            <a href="{{ $item['url'] }}" title="{{ $item['title'] }}{{ $item['detail'] ? ' · '.$item['detail'] : '' }}" class="mb-0.5 flex items-center gap-1 truncate rounded px-1 py-0.5 hover:bg-gray-100 dark:hover:bg-gray-700">
                                <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $dot[$item['kind']] }}"></span><span class="truncate">{{ $item['title'] }}</span>
                            </a>
                        @endforeach
                        @if ($items->count() > 3)
                            <button type="button" wire:click="$set('view', 'list')" class="px-1 text-gray-500 hover:underline">{{ $items->count() - 3 }} more</button>
                        @endif
                    </div>
                @endfor
            </div>
        </section>

        <section class="rounded-xl bg-white p-5 shadow-xs dark:bg-gray-800" data-shot="renewals-soon">
            <h2 class="font-semibold text-gray-800 dark:text-gray-100">Next {{ \App\Livewire\Renewals\RenewalsCalendar::SOON_DAYS }} days</h2>
            <p class="mt-0.5 text-xs text-gray-500">What needs handling soon, and anything overdue: the first 30 days of the 90 day list. Record a renewal and it moves to its next date.</p>
            @forelse ($soon as $item)
                <div class="mt-3 border-t border-gray-100 pt-3 text-sm first-of-type:border-0 dark:border-gray-700/60">
                    <div class="flex items-start justify-between gap-2">
                        <a href="{{ $item['url'] }}" class="flex min-w-0 items-start gap-2 font-medium hover:underline">
                            <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full {{ $dot[$item['kind']] }}"></span><span>{{ $item['title'] }}</span>
                        </a>
                        @if ($item['renew'])<span class="shrink-0">{{ ($this->renewAction)($item['renew']) }}</span>@endif
                    </div>
                    <p class="ml-4 mt-0.5 text-xs text-gray-500">
                        @php($days = (int) abs(today()->diffInDays($item['date'])))
                        @if ($item['date']->lt(today()))
                            <span class="font-medium text-red-600 dark:text-red-400">{{ $days }} {{ \Illuminate\Support\Str::plural('day', $days) }} overdue</span>
                        @elseif ($item['date']->isToday())
                            <span class="font-medium text-amber-600 dark:text-amber-400">Today</span>
                        @else
                            {{ $item['date']->format('M j') }}, in {{ $days }} {{ \Illuminate\Support\Str::plural('day', $days) }}
                        @endif
                        @if ($item['detail']) · {{ $item['detail'] }}@endif
                    </p>
                </div>
            @empty
                <p class="mt-3 text-sm text-gray-500">Nothing due in the next {{ \App\Livewire\Renewals\RenewalsCalendar::SOON_DAYS }} days.</p>
            @endforelse
        </section>
        </div>
    @else
        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
            @forelse ($byDay as $date => $items)
                @php($day = \Illuminate\Support\Carbon::parse($date))
                <h3 class="mt-4 text-xs font-semibold uppercase text-gray-500 first:mt-0">
                    {{ $day->format('l, M j') }}
                    @if ($day->lt(today()))<span class="ml-1 text-red-600 dark:text-red-400">Overdue</span>@elseif ($day->isToday())<span class="ml-1 text-amber-600 dark:text-amber-400">Today</span>@endif
                </h3>
                <ul class="mt-1 divide-y divide-gray-100 dark:divide-gray-700/60">
                    @foreach ($items as $item)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                            <a href="{{ $item['url'] }}" class="flex items-center gap-2 font-medium hover:underline"><span class="h-2 w-2 rounded-full {{ $dot[$item['kind']] }}"></span>{{ $item['title'] }}</a>
                            <span class="flex items-center gap-3">
                                @if ($item['detail'])<span class="text-gray-500">{{ $item['detail'] }}</span>@endif
                                @if ($item['renew']){{ ($this->renewAction)($item['renew']) }}@endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            @empty
                <p class="text-sm text-gray-500">Nothing in the next {{ \App\Livewire\Renewals\RenewalsCalendar::LIST_DAYS }} days, and nothing overdue.</p>
            @endforelse
        </section>
    @endif

    <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
        @php($mailOff = \App\Mail\MailSwitch::off())
        <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">{{ $mailOff ? 'Reminders' : 'Email reminders' }}</h2>
        <p class="mt-2 text-sm">
            @if (auth()->user()->equipment_reminders)
                You get {{ $mailOff ? 'a reminder in your Inbox' : 'an email' }} before warranties end and equipment reaches end of life, on your company's reminder days.
            @else
                Get {{ $mailOff ? 'a reminder in your Inbox' : 'an email' }} before warranties end and equipment reaches end of life, on your company's reminder days.
            @endif
            @if (app(\App\Tenancy\Tenancy::class)->tenant()->managesClients())
                Licenses and services remind everyone on the reminder list in Settings (the client's own where it has one, else the company's), and the people on each one's own list, from its page.
            @else
                Licenses and services remind everyone on the company's reminder list in Settings, and the people on each one's own list, from its page.
            @endif
        </p>
        @unless ($remindersOn)
            <p class="mt-2 text-sm text-gray-500">Reminders are turned off for your company. An Admin can turn them on in Settings, Renewal reminders.</p>
        @endunless
        <div class="mt-3">{{ $this->remindersAction }}</div>
    </section>

    <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
        <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">In your calendar app</h2>
        <p class="mt-2 text-sm">Subscribe to these dates in Outlook, Google Calendar or Apple Calendar. The link is private to you and shows what you can see here, for every client.</p>
        @if ($feedUrl)
            <div class="mt-3 flex flex-wrap items-center gap-2" x-data="{ copied: false }">
                <input type="text" readonly value="{{ $feedUrl }}" class="form-input w-full max-w-xl font-mono text-xs" onclick="this.select()">
                <x-filament::button type="button" color="gray" x-on:click="navigator.clipboard.writeText({{ \Illuminate\Support\Js::from($feedUrl) }}); copied = true">
                    <span x-show="! copied">Copy</span><span x-show="copied" x-cloak>Copied</span>
                </x-filament::button>
            </div>
            <p class="mt-2 text-xs text-gray-500">Copy it now; it is not shown again. Make a new one any time, which stops this one working.</p>
        @else
            <div class="mt-3">{{ $this->getFeedAction }}{{ $this->resetFeedAction }}</div>
        @endif
    </section>

    <x-filament-actions::modals />
</div>
