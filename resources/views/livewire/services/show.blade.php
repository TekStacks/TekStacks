@php($row = fn ($label, $value, $url = null) => ['label' => $label, 'value' => $value, 'url' => $url])
@php($details = array_filter([
    $row('Kind', $service->kindLabel()),
    $row('Expires', $service->expires_on?->toFormattedDateString()),
    $row('Issuer', $service->kind === 'certificate' ? $service->issuer : null),
    $row('Renews automatically', $service->expires_on ? ($service->auto_renew ? 'Yes' : 'No') : null),
    $row('Purchased', $service->kind === 'domain' ? null : $service->purchased_on?->toFormattedDateString()),
    $row('Cost', $service->costLine()),
    $row('DNS hosted at', $service->kind === 'domain' ? ($service->dnsService?->name ?? $service->dns_host) : null, $service->dnsService ? route('services.show', $service->dnsService) : null),
], fn ($r) => filled($r['value'])))
<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('services.index') }}" class="text-sm text-gray-600 hover:underline dark:text-gray-400">Services</a>
            <h1 class="mt-1 text-2xl md:text-3xl text-gray-800 dark:text-gray-100 font-bold">{{ $service->name }}</h1>
            <p class="mt-2 flex flex-wrap items-center gap-2 text-sm text-gray-600 dark:text-gray-400">
                <span>{{ $service->kindLabel() }}</span>
                @if ($state = $service->state())
                    <x-filament::badge :color="$service->expiryColor()">{{ $state }}</x-filament::badge>
                    @if ($service->status !== 'cancelled' && ($line = $service->expiryLine()))<span>{{ $line }}</span>@endif
                @elseif ($line = $service->expiryLine())
                    <x-filament::badge :color="$service->expiryColor()">{{ $line }}</x-filament::badge>
                @endif
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            {{ $this->renewAction }}
            {{ $this->dnsAction }}
            {{ $this->whoisAction }}
            {{ $this->editAction }}
            {{ $this->deleteAction }}
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800 lg:col-span-2">
            <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Details</h2>
            <dl class="mt-3 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                @foreach ($details as $item)
                    <div><dt class="text-xs text-gray-500">{{ $item['label'] }}</dt><dd class="text-gray-800 dark:text-gray-100">@if ($item['url'])<a href="{{ $item['url'] }}" class="text-blue-600 hover:underline dark:text-blue-400">{{ $item['value'] }}</a>@else{{ $item['value'] }}@endif</dd></div>
                @endforeach
            </dl>
            @if ($service->kind === 'certificate' && $service->hostnameList())
                <h3 class="mt-5 text-xs text-gray-500">Covers</h3>
                <ul class="mt-1 font-mono text-sm">
                    @foreach ($service->hostnameList() as $hostname)<li>{{ $hostname }}</li>@endforeach
                </ul>
            @endif
            @if ($service->kind === 'domain' && filled($service->nameservers))
                <h3 class="mt-5 text-xs text-gray-500">Nameservers</h3>
                <ul class="mt-1 font-mono text-sm break-all">
                    @foreach (explode("\n", $service->nameservers) as $nameserver)<li>{{ $nameserver }}</li>@endforeach
                </ul>
            @endif
            @if ($service->dnsDomains->isNotEmpty())
                <h3 class="mt-5 text-xs text-gray-500">DNS for</h3>
                <ul class="mt-1 space-y-1 text-sm">
                    @foreach ($service->dnsDomains as $domain)<li><a href="{{ route('services.show', $domain) }}" class="text-blue-600 hover:underline dark:text-blue-400">{{ $domain->name }}</a></li>@endforeach
                </ul>
            @endif
            @if (filled($service->notes))
                <p class="mt-5 whitespace-pre-line text-sm">{{ $service->notes }}</p>
            @endif
            @if ($relatedDocs->isNotEmpty())
                <h3 class="mt-5 text-xs text-gray-500">Related documentation</h3>
                <ul class="mt-1 space-y-1 text-sm">
                    @foreach ($relatedDocs as $page)
                        <li>
                            <a href="{{ route('docs.show', $page) }}" @class(['hover:underline', 'text-blue-600 dark:text-blue-400' => ! $page->archived_at, 'text-gray-500 line-through' => $page->archived_at])>{{ $page->title }}</a>
                            @if ($page->archived_at) · <span class="rounded bg-gray-200 px-1.5 py-0.5 text-xs text-gray-700 dark:bg-gray-700 dark:text-gray-300">Archived</span>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
            <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">{{ $service->kind === 'domain' ? 'Registrar' : 'Purchased from' }}</h2>
            <dl class="mt-3 space-y-3 text-sm">
                <div><dt class="text-xs text-gray-500">Vendor</dt><dd class="text-gray-800 dark:text-gray-100">@if ($service->vendor && auth()->user()->can('assets.view'))<a href="{{ route('vendors.show', $service->vendor) }}" class="hover:underline">{{ $service->vendor->name }}</a>@else{{ $service->purchasedFrom() ?? 'Not recorded' }}@endif</dd></div>
                @if ($service->account_number)<div><dt class="text-xs text-gray-500">Account number</dt><dd class="font-mono text-gray-800 dark:text-gray-100">{{ $service->account_number }}</dd></div>@endif
                @if ($service->provider_id)<div><dt class="text-xs text-gray-500">Their service ID</dt><dd class="break-all font-mono text-gray-800 dark:text-gray-100">{{ $service->provider_id }}</dd></div>@endif
                @if ($service->reference)<div><dt class="text-xs text-gray-500">Order or reference</dt><dd class="font-mono text-gray-800 dark:text-gray-100">{{ $service->reference }}</dd></div>@endif
                @if ($service->portal_url)<div><dt class="text-xs text-gray-500">Managed at</dt><dd><a href="{{ $service->portal_url }}" target="_blank" rel="noopener noreferrer" class="break-all text-blue-600 hover:underline dark:text-blue-400">{{ $service->portal_url }}</a></dd></div>@endif
                @if ($phone = $service->vendor?->supportPhone())<div><dt class="text-xs text-gray-500">Vendor support</dt><dd><a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}" class="hover:underline">{{ $phone }}</a></dd></div>@endif
            </dl>
        </section>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        @if (\App\Services\Checks\CheckService::checks($service))
            <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">{{ $service->kind === 'certificate' ? 'Certificate check' : 'Registration check' }}</h2>
                    {{ $this->checkNowAction }}
                </div>
                @if (! $service->checked_at)
                    <p class="mt-3 text-sm text-gray-500">Not checked yet. {{ $service->kind === 'certificate' ? 'The certificate on each hostname is read every morning, and its expiry and issuer replace the ones recorded here.' : 'The registry is asked every morning, and its expiry replaces the one recorded here.' }}</p>
                @else
                    @if ($service->found_expires_on)
                        <p class="mt-3 text-sm">Found expiring <span class="font-medium text-gray-800 dark:text-gray-100">{{ $service->found_expires_on->toFormattedDateString() }}</span>. {{ rtrim($service->found_detail, '.') }}.</p>
                    @endif
                    @if ($service->disagrees())
                        <div class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-lg bg-yellow-50 px-3 py-2 text-sm text-yellow-800 dark:bg-yellow-500/10 dark:text-yellow-300">
                            <span>This record says {{ $service->expires_on?->toFormattedDateString() ?? 'nothing' }}.</span>
                            {{ $this->useFoundDateAction }}
                        </div>
                    @endif
                    @if ($service->check_problem)
                        <p class="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm break-words text-red-700 dark:bg-red-500/10 dark:text-red-300">{{ $service->check_problem }}</p>
                    @endif
                    <p class="mt-3 text-xs text-gray-500">Checked {{ $service->checked_at->local()->format('M j, Y g:i A') }}</p>
                @endif
            </section>
        @endif

        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Reminders</h2>
                <div class="flex flex-wrap items-center gap-2 whitespace-nowrap">
                    @foreach (['remindMe' => $this->remindMeAction, 'chooseSubscribers' => $this->chooseSubscribersAction, 'reminders' => $this->remindersAction] as $name => $action)
                        @if ($action->isVisible())
                            <span wire:key="reminders-card-{{ $name }}">{{ $action }}</span>
                        @endif
                    @endforeach
                </div>
            </div>
            @if ($service->reminders_off)
                <p class="mt-3 text-sm break-words">Reminders are off for this service. Nobody is reminded, not even {{ $whose }} list.</p>
                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ "Turning them back on reminds {$whose} list and this service's own people again." }}</p>
            @else
            <p class="mt-3 text-sm break-words">
                @if ($reminded['listed'] !== [])
                    {{ collect($reminded['listed'])->join(', ', ' and ') }} {{ count($reminded['listed']) === 1 ? 'is' : 'are' }} on {{ $whose }} reminder list, in Settings.
                    @if ($reminded['extra'] !== [])
                        {{ collect($reminded['extra'])->join(', ', ' and ') }} {{ count($reminded['extra']) === 1 ? 'is' : 'are' }} {{ "also on this service's reminder list." }}
                    @endif
                @elseif ($reminded['extra'] === [])
                    Nobody is on the reminder list.
                @else
                    {{ collect($reminded['extra'])->join(', ', ' and ') }} {{ count($reminded['extra']) === 1 ? 'is' : 'are' }} on the reminder list.
                @endif
            </p>
            <p class="mt-2 text-xs text-gray-500">
                @if ($service->state() === 'Let go')
                    No reminders: this {{ $service->kind === 'domain' ? 'domain' : 'certificate' }} was let go.
                @elseif ($remindersOn)
                    {{ \App\Mail\MailSwitch::off() ? 'Reminded in their Inbox' : 'Emailed' }} {{ collect($reminderDays)->join(', ', ' and ') }} days before it {{ $service->auto_renew ? 'renews' : 'expires' }}.
                    @if ($listedMe)
                        You are reminded through {{ $whose }} list.
                    @endif
                @else
                    Reminders are off for the company. An Admin can turn them on in Settings, Renewal reminders.
                @endif
            </p>
            @endif
        </section>
    </div>

    <livewire:vault.subject-secrets :subject="$service" :key="'secrets-'.$service->public_id" />
    <x-changes.touching :subject="$service" />
    <x-links.on-record :subject="$service" />

    <x-filament-actions::modals />
</div>
