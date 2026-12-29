@php($rows = $found ? array_filter(['Registrar' => $found['registrar'], 'Registered' => $found['registered'], 'Last changed' => $found['updated'], 'Expires' => $found['expires']]) : [])
<div class="space-y-6">
    <x-heading title="Whois">
        <p>Who holds a domain: its registrar, when it was registered, last changed and expires, its status and its nameservers, as the registry publishes them. Registries with RDAP are asked first; country domains without it are asked over WHOIS.</p>
        <p>Lookups are saved and shared with everyone in your company. One under 30 days old is shown again; Look up again gets a current one.</p>
    </x-heading>

    <form wire:submit="check" x-on:submit="$refs.domain.focus()" class="rounded-xl bg-white p-5 shadow-xs dark:bg-gray-800">
        <label for="whois-domain" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Domain</label>
        <div class="mt-1 flex flex-col gap-3 sm:flex-row">
            <x-filament::input.wrapper class="flex-1">
                <x-filament::input id="whois-domain" x-ref="domain" type="text" wire:model="domain" placeholder="example.com" autocomplete="off" autocapitalize="none" spellcheck="false" />
            </x-filament::input.wrapper>
            <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="check,lookup">Look up</x-filament::button>
        </div>
    </form>

    <div role="status" aria-live="polite" class="text-sm">
        <span wire:loading.flex wire:target="check,lookup" class="hidden items-center gap-2 text-gray-500 dark:text-gray-400">
            <x-filament::loading-indicator class="h-4 w-4" />
            Looking up the registration
        </span>
        @if ($problem)
            <div wire:loading.remove wire:target="check,lookup" class="rounded-xl border border-amber-200 bg-amber-50 px-5 py-4 text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">{{ $problem }}</div>
        @elseif ($found)
            <span wire:loading.remove wire:target="check,lookup" class="sr-only">Registration found for {{ $found['domain'] }}</span>
        @endif
    </div>

    @if ($found)
        <section class="rounded-xl bg-white p-5 shadow-xs dark:bg-gray-800">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <x-heading :level="2" :title="$found['domain']" class="mb-0! min-w-0 break-all" />
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $found['source'] === 'WHOIS' ? "From the registry's WHOIS answer" : "From the registry's RDAP record" }}</p>
                    @if ($saved)
                        <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">Saved lookup from {{ $saved }}.</p>
                    @endif
                </div>
                <div class="flex flex-wrap gap-2">
                    @if ($found['replies'] ?? [])
                        <x-filament::button color="gray" wire:click="showAll" wire:loading.attr="disabled" wire:target="check,lookup">{{ $all ? 'Show less' : 'Show all' }}</x-filament::button>
                    @endif
                    <x-filament::button color="gray" wire:click="lookup" x-on:click="$refs.domain.focus()" wire:loading.attr="disabled" wire:target="check,lookup">Look up again</x-filament::button>
                </div>
            </div>
            @if ($found['problem'] ?? null)
                <p class="mt-4 text-sm text-amber-800 dark:text-amber-200">{{ $found['problem'] }}</p>
            @endif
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

        @if ($all)
            @foreach ($found['replies'] ?? [] as $reply)
                @php($heading = 'From the '.strtolower($reply['from']).', '.$reply['server'].', over '.$reply['source'])
                <section class="rounded-xl bg-white shadow-xs dark:bg-gray-800">
                    <header class="border-b border-gray-100 px-5 py-4 dark:border-gray-700/60">
                        <x-heading :level="3" :title="$heading" class="mb-0! break-all" />
                        @if ($reply['cut'])
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Cut at {{ intdiv(\App\Services\Checks\Registry\RegistryLookup::REPLY_LIMIT, 1024) }} KB.</p>
                        @endif
                    </header>
                    <pre tabindex="0" role="region" aria-label="{{ $heading }}" class="max-h-[32rem] overflow-auto px-5 py-4 font-mono text-xs whitespace-pre-wrap break-words text-gray-800 dark:text-gray-100">{{ $reply['text'] }}</pre>
                </section>
            @endforeach
        @endif
    @endif

    @if ($recent->isNotEmpty())
        <section class="rounded-xl bg-white shadow-xs dark:bg-gray-800">
            <header class="flex items-baseline justify-between gap-3 border-b border-gray-100 px-5 py-4 dark:border-gray-700/60">
                <x-heading :level="2" title="Recent domains" class="mb-0!" />
                <a href="{{ route('resources.history', ['filters' => ['tool' => ['value' => \App\Lookups\Lookups::WHOIS]]]) }}" class="shrink-0 text-sm font-medium text-blue-600 hover:underline dark:text-blue-400">View all</a>
            </header>
            <ul class="divide-y divide-gray-100 px-5 dark:divide-gray-700/60">
                @foreach ($recent as $lookup)
                    <li wire:key="recent-{{ $lookup->public_id }}" class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 py-3 text-sm">
                        <a href="{{ route('resources.whois', ['domain' => $lookup->target]) }}" class="min-w-0 font-medium break-all text-blue-600 hover:underline dark:text-blue-400">{{ $lookup->target }}</a>
                        <span class="text-gray-500 dark:text-gray-400">{{ $lookup->user->name ?? 'Someone no longer here' }} · {{ $lookup->created_at->local()->format('M j, Y g:i A') }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
