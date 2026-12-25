@php($rows = $found ? array_filter(['Registrar' => $found['registrar'], 'Registered' => $found['registered'], 'Last changed' => $found['updated'], 'Expires' => $found['expires']]) : [])
<div class="space-y-6">
    <x-heading title="Whois">
        <p>Who holds a domain: its registrar, when it was registered, last changed and expires, its status and its nameservers, as the registry publishes them. Registries with RDAP are asked first; country domains without it are asked over WHOIS.</p>
    </x-heading>

    <form wire:submit="lookup" x-on:submit="$refs.domain.focus()" class="rounded-xl bg-white p-5 shadow-xs dark:bg-gray-800">
        <label for="whois-domain" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Domain</label>
        <div class="mt-1 flex flex-col gap-3 sm:flex-row">
            <x-filament::input.wrapper class="flex-1">
                <x-filament::input id="whois-domain" x-ref="domain" type="text" wire:model="domain" placeholder="example.com" autocomplete="off" autocapitalize="none" spellcheck="false" />
            </x-filament::input.wrapper>
            <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="lookup">Look up</x-filament::button>
        </div>
    </form>

    <div role="status" aria-live="polite" class="text-sm">
        <span wire:loading.flex wire:target="lookup" class="hidden items-center gap-2 text-gray-500 dark:text-gray-400">
            <x-filament::loading-indicator class="h-4 w-4" />
            Looking up the registration
        </span>
        @if ($problem)
            <div wire:loading.remove wire:target="lookup" class="rounded-xl border border-amber-200 bg-amber-50 px-5 py-4 text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">{{ $problem }}</div>
        @elseif ($found)
            <span wire:loading.remove wire:target="lookup" class="sr-only">Registration found for {{ $found['domain'] }}</span>
        @endif
    </div>

    @if ($found)
        <section class="rounded-xl bg-white p-5 shadow-xs dark:bg-gray-800">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <x-heading :level="2" :title="$found['domain']" class="mb-0! min-w-0 break-all" />
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $found['source'] === 'WHOIS' ? "From the registry's WHOIS answer" : "From the registry's RDAP record" }}</p>
            </div>
            @if ($rows)
                <dl class="mt-4 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    @foreach ($rows as $label => $value)
                        <div><dt class="text-xs text-gray-500">{{ $label }}</dt><dd class="text-gray-800 break-words dark:text-gray-100">{{ $value }}</dd></div>
                    @endforeach
                </dl>
            @else
                <p class="mt-4 text-sm text-gray-600 dark:text-gray-400">The registry publishes no registrar or dates for this domain.</p>
            @endif
            @if ($found['statuses'])
                <x-heading :level="3" title="Status" class="mt-5 mb-0!" />
                <ul class="mt-1 flex flex-wrap gap-2">
                    @foreach ($found['statuses'] as $status)<li><x-filament::badge color="gray">{{ $status }}</x-filament::badge></li>@endforeach
                </ul>
            @endif
            @if ($found['nameservers'])
                <x-heading :level="3" title="Nameservers" class="mt-5 mb-0!" />
                <ul class="mt-1 font-mono text-sm break-all text-gray-800 dark:text-gray-100">
                    @foreach ($found['nameservers'] as $nameserver)<li>{{ $nameserver }}</li>@endforeach
                </ul>
            @endif
        </section>
    @endif
</div>
