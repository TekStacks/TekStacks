<div class="space-y-6">
    <x-heading title="IP lookup">
        <p>Who an IP address belongs to: its reverse name, the network its registry records with the owner and abuse contact, the route that carries it and the network that announces it, whether common blocklists list it or it is a Tor exit, the open ports Shodan has seen and the cloud provider ranges it falls in. Private and reserved addresses are not looked up.</p>
        <p>Lookups are saved and shared with everyone in your company. One under 30 days old is shown again; Look up again gets a current one. A lookup of your own address is never saved.</p>
    </x-heading>

    <form wire:submit="check" x-on:submit="$refs.address.focus()" class="rounded-xl bg-white p-5 shadow-xs dark:bg-gray-800">
        <label for="ip-lookup-address" class="block text-sm font-medium text-gray-700 dark:text-gray-300">IP address</label>
        <div class="mt-1 flex flex-col gap-3 sm:flex-row">
            <x-filament::input.wrapper class="flex-1">
                <x-filament::input id="ip-lookup-address" x-ref="address" type="text" wire:model="address" placeholder="8.8.8.8" autocomplete="off" autocapitalize="none" spellcheck="false" />
            </x-filament::input.wrapper>
            <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="check,lookup,lookupMine">Look up</x-filament::button>
        </div>
        @if ($yours)
            <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-gray-600 dark:text-gray-400">
                <span>Your address, as TekStacks sees it: <span class="inline-block max-w-full font-mono break-all text-gray-800 dark:text-gray-100">{{ $yours }}</span></span>
                @if ($yoursIsPublic)
                    <x-filament::button color="gray" size="sm" wire:click="lookupMine" x-on:click="$refs.address.focus()" wire:loading.attr="disabled" wire:target="check,lookup,lookupMine">Look up my address</x-filament::button>
                @else
                    <span>This is a private address, so your public address is not known here.</span>
                @endif
            </div>
        @endif
    </form>

    <div role="status" aria-live="polite" class="text-sm">
        <span wire:loading.flex wire:target="check,lookup,lookupMine" class="hidden items-center gap-2 text-gray-500 dark:text-gray-400">
            <x-filament::loading-indicator class="h-4 w-4" />
            Looking up the address
        </span>
        @if ($problem)
            <div wire:loading.remove wire:target="check,lookup,lookupMine" class="rounded-xl border border-amber-200 bg-amber-50 px-5 py-4 text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">{{ $problem }}</div>
        @elseif ($found)
            <span wire:loading.remove wire:target="check,lookup,lookupMine" class="sr-only">Lookup done for {{ $found['ip'] }}</span>
        @endif
    </div>

    @if ($found)
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <div class="flex flex-wrap items-baseline gap-x-3 gap-y-2">
                    <x-heading :level="2" :title="$found['ip']" class="mb-0! min-w-0 break-all font-mono" />
                    <x-filament::badge color="gray">{{ $found['version'] }}</x-filament::badge>
                </div>
                @if ($saved)
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">Saved lookup from {{ $saved }}.</p>
                @endif
            </div>
            <x-filament::button color="gray" wire:click="lookup" x-on:click="$refs.address.focus()" wire:loading.attr="disabled" wire:target="check,lookup,lookupMine">Look up again</x-filament::button>
        </div>

        @foreach ($found['sections'] as $key => $section)
            <section class="rounded-xl bg-white shadow-xs dark:bg-gray-800">
                <header class="flex flex-wrap items-baseline justify-between gap-2 border-b border-gray-100 px-5 py-4 dark:border-gray-700/60">
                    <x-heading :level="3" :title="$section['title']" class="mb-0!" />
                    <p class="text-xs text-gray-500 dark:text-gray-400">From {{ $section['source'] }}</p>
                </header>
                <div class="px-5 py-4 text-sm">
                    @if ($section['problem'])
                        <p class="text-amber-800 dark:text-amber-200">{{ $section['title'] }} could not be read: {{ $section['problem'] }}</p>
                    @else
                        @include('livewire.resources.ip-lookup.'.$key, ['section' => $section])
                    @endif
                </div>
            </section>
        @endforeach
    @endif

    @if ($recent->isNotEmpty())
        <section class="rounded-xl bg-white shadow-xs dark:bg-gray-800">
            <header class="flex items-baseline justify-between gap-3 border-b border-gray-100 px-5 py-4 dark:border-gray-700/60">
                <x-heading :level="2" title="Recent addresses" class="mb-0!" />
                <a href="{{ route('resources.history', ['filters' => ['tool' => ['value' => \App\Lookups\Lookups::IP]]]) }}" class="shrink-0 text-sm font-medium text-blue-600 hover:underline dark:text-blue-400">View all</a>
            </header>
            <ul class="divide-y divide-gray-100 px-5 dark:divide-gray-700/60">
                @foreach ($recent as $lookup)
                    <li wire:key="recent-{{ $lookup->public_id }}" class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 py-3 text-sm">
                        <a href="{{ route('resources.ip-lookup', ['address' => $lookup->target]) }}" class="min-w-0 font-mono font-medium break-all text-blue-600 hover:underline dark:text-blue-400">{{ $lookup->target }}</a>
                        <span class="text-gray-500 dark:text-gray-400">{{ $lookup->user->name ?? 'Someone no longer here' }} · {{ $lookup->created_at->local()->format('M j, Y g:i A') }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
