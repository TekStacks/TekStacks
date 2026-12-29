@php($statuses = ['pass' => ['Pass', 'success'], 'warn' => ['Warning', 'warning'], 'fail' => ['Fail', 'danger'], 'info' => ['Note', 'gray']])
<div class="space-y-6">
    <x-heading title="Mail check">
        <p>Why mail to or from a domain fails: its mail servers, whether each takes mail over TLS with a certificate that is current, names the server and is publicly trusted, and the SPF, DMARC and DKIM records receivers check. Give a DKIM selector to check that key.</p>
        <p>Checks are saved and shared with everyone in your company. One under 30 days old is shown again; Look up again gets a current one.</p>
    </x-heading>

    <form wire:submit="check" x-on:submit="$refs.domain.focus()" class="rounded-xl bg-white p-5 shadow-xs dark:bg-gray-800">
        <div class="flex flex-col items-end gap-3 sm:flex-row">
            <div class="w-full sm:flex-1">
                <label for="mail-check-domain" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Domain</label>
                <x-filament::input.wrapper class="mt-1">
                    <x-filament::input id="mail-check-domain" x-ref="domain" type="text" wire:model="domain" placeholder="example.com" autocomplete="off" autocapitalize="none" spellcheck="false" />
                </x-filament::input.wrapper>
            </div>
            <div class="w-full sm:w-64">
                <label for="mail-check-selector" class="block text-sm font-medium text-gray-700 dark:text-gray-300">DKIM selector <span class="font-normal text-gray-500 dark:text-gray-400">(optional)</span></label>
                <x-filament::input.wrapper class="mt-1">
                    <x-filament::input id="mail-check-selector" type="text" wire:model="selector" placeholder="google" autocomplete="off" autocapitalize="none" spellcheck="false" />
                </x-filament::input.wrapper>
            </div>
            <x-filament::button type="submit" class="w-full sm:w-auto" wire:loading.attr="disabled" wire:target="check, lookup">Check</x-filament::button>
        </div>
    </form>

    <div role="status" aria-live="polite" class="text-sm">
        <span wire:loading.flex wire:target="check, lookup" class="hidden items-center gap-2 text-gray-500 dark:text-gray-400">
            <x-filament::loading-indicator class="h-4 w-4" />
            Checking the mail setup
        </span>
        @if ($problem)
            <div wire:loading.remove wire:target="check, lookup" class="rounded-xl border border-amber-200 bg-amber-50 px-5 py-4 text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">{{ $problem }}</div>
        @elseif ($found)
            <span wire:loading.remove wire:target="check, lookup" class="sr-only">Mail check done for {{ $found['domain'] }}: {{ $found['tally']['pass'] }} passed, {{ $found['tally']['warn'] }} {{ $found['tally']['warn'] === 1 ? 'warning' : 'warnings' }}, {{ $found['tally']['fail'] }} failed</span>
        @endif
    </div>

    @if ($found)
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <div class="flex flex-wrap items-baseline gap-x-3 gap-y-2">
                    <x-heading :level="2" :title="$found['domain']" class="mb-0! min-w-0 break-all" />
                    <ul class="flex flex-wrap gap-2 text-sm">
                        <li><x-filament::badge color="success">{{ $found['tally']['pass'] }} passed</x-filament::badge></li>
                        <li><x-filament::badge color="warning">{{ $found['tally']['warn'] }} {{ $found['tally']['warn'] === 1 ? 'warning' : 'warnings' }}</x-filament::badge></li>
                        <li><x-filament::badge color="danger">{{ $found['tally']['fail'] }} failed</x-filament::badge></li>
                    </ul>
                </div>
                @if ($saved)
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">Saved check from {{ $saved }}.</p>
                @endif
            </div>
            <x-filament::button color="gray" wire:click="lookup" x-on:click="$refs.domain.focus()" wire:loading.attr="disabled" wire:target="check, lookup">Look up again</x-filament::button>
        </div>

        @foreach ($found['sections'] as $section)
            <section class="rounded-xl bg-white shadow-xs dark:bg-gray-800">
                <header class="border-b border-gray-100 px-5 py-4 dark:border-gray-700/60">
                    <x-heading :level="3" :title="$section['title']" class="mb-0!" />
                </header>
                <ul class="divide-y divide-gray-100 dark:divide-gray-700/60">
                    @foreach ($section['checks'] as $check)
                        <li class="grid gap-2 px-5 py-3 sm:grid-cols-[6rem_1fr]">
                            <div><x-filament::badge :color="$statuses[$check['status']][1]">{{ $statuses[$check['status']][0] }}</x-filament::badge></div>
                            <div class="min-w-0 text-sm">
                                <p class="font-medium text-gray-800 break-words dark:text-gray-100">{{ $check['title'] }}</p>
                                <p class="text-gray-600 break-words dark:text-gray-400">{{ $check['detail'] }}</p>
                                @if ($check['values'])
                                    <ul class="mt-2 space-y-1 rounded-lg bg-gray-50 px-3 py-2 font-mono text-xs break-all text-gray-700 dark:bg-gray-900/40 dark:text-gray-300">
                                        @foreach ($check['values'] as $value)<li>{{ $value }}</li>@endforeach
                                    </ul>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    @endif

    @if ($recent->isNotEmpty())
        <section class="rounded-xl bg-white shadow-xs dark:bg-gray-800">
            <header class="flex items-baseline justify-between gap-3 border-b border-gray-100 px-5 py-4 dark:border-gray-700/60">
                <x-heading :level="2" title="Recent domains" class="mb-0!" />
                <a href="{{ route('resources.history', ['filters' => ['tool' => ['value' => \App\Lookups\Lookups::MAIL]]]) }}" class="shrink-0 text-sm font-medium text-blue-600 hover:underline dark:text-blue-400">View all</a>
            </header>
            <ul class="divide-y divide-gray-100 px-5 dark:divide-gray-700/60">
                @foreach ($recent as $lookup)
                    <li wire:key="recent-{{ $lookup->public_id }}" class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 py-3 text-sm">
                        <span class="min-w-0 break-all">
                            <a href="{{ route('resources.mail-check', array_filter(['domain' => $lookup->target, 'selector' => $lookup->selector])) }}" class="font-medium text-blue-600 hover:underline dark:text-blue-400">{{ $lookup->target }}</a>
                            @if ($lookup->selector)
                                <span class="text-gray-500 dark:text-gray-400">DKIM selector {{ $lookup->selector }}</span>
                            @endif
                        </span>
                        <span class="text-gray-500 dark:text-gray-400">{{ $lookup->user->name ?? 'Someone no longer here' }} · {{ $lookup->created_at->local()->format('M j, Y g:i A') }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
