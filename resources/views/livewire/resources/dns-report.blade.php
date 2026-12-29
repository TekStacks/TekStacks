@php($verdicts = ['pass' => ['Pass', 'success'], 'warn' => ['Warn', 'warning'], 'fail' => ['Fail', 'danger'], 'info' => ['Info', 'gray']])
<div class="space-y-6">
    <x-heading title="DNS report">
        <p>A domain's delegation, nameservers, SOA, mail, web and DNSSEC records, asked live of the parent zone and of each of its own nameservers, with what is wrong with them. A report can take several seconds.</p>
        <p>Reports are saved and shared with everyone in your company. One under 30 days old is shown again; Look up again gets a current one.</p>
    </x-heading>

    <form wire:submit="check" x-on:submit="$refs.domain.focus()" class="rounded-xl bg-white p-5 shadow-xs dark:bg-gray-800">
        <label for="dns-domain" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Domain</label>
        <div class="mt-1 flex flex-col gap-3 sm:flex-row">
            <x-filament::input.wrapper class="flex-1">
                <x-filament::input id="dns-domain" x-ref="domain" type="text" wire:model="domain" placeholder="example.com" autocomplete="off" autocapitalize="none" spellcheck="false" />
            </x-filament::input.wrapper>
            <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="check, lookup">Check</x-filament::button>
        </div>
    </form>

    <div role="status" aria-live="polite" class="text-sm">
        <span wire:loading.flex wire:target="check, lookup" class="hidden items-center gap-2 text-gray-500 dark:text-gray-400">
            <x-filament::loading-indicator class="h-4 w-4" />
            Asking the nameservers
        </span>
        @if ($problem)
            <div wire:loading.remove wire:target="check, lookup" class="rounded-xl border border-amber-200 bg-amber-50 px-5 py-4 text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">{{ $problem }}</div>
        @elseif ($report)
            <span wire:loading.remove wire:target="check, lookup" class="sr-only">Report ready for {{ $report['domain'] }}: {{ $report['tally']['pass'] }} passed, {{ $report['tally']['warn'] }} {{ \Illuminate\Support\Str::plural('warning', $report['tally']['warn']) }}, {{ $report['tally']['fail'] }} failed</span>
        @endif
    </div>

    @if ($report)
        <section class="rounded-xl bg-white p-5 shadow-xs dark:bg-gray-800">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <x-heading :level="2" :title="$report['domain']" class="mb-0! min-w-0 break-all" />
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Checked {{ \Illuminate\Support\Carbon::parse($report['checked_at'])->local()->format('M j, Y g:i A') }}</p>
                    @if ($saved)
                        <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">Saved report from {{ $saved }}.</p>
                    @endif
                    <ul class="mt-2 flex flex-wrap gap-2">
                        <li><x-filament::badge color="success">{{ $report['tally']['pass'] }} passed</x-filament::badge></li>
                        <li><x-filament::badge color="warning">{{ $report['tally']['warn'] }} {{ \Illuminate\Support\Str::plural('warning', $report['tally']['warn']) }}</x-filament::badge></li>
                        <li><x-filament::badge color="danger">{{ $report['tally']['fail'] }} failed</x-filament::badge></li>
                    </ul>
                </div>
                <x-filament::button color="gray" wire:click="lookup" x-on:click="$refs.domain.focus()" wire:loading.attr="disabled" wire:target="check, lookup">Look up again</x-filament::button>
            </div>

            @foreach ($report['sections'] as $section)
                <x-heading :level="3" :title="$section['title']" class="mt-6 mb-0!" />
                <ul class="mt-2 divide-y divide-gray-100 dark:divide-gray-700/60">
                    @foreach ($section['checks'] as $check)
                        <li class="py-3">
                            <div class="flex items-start gap-3">
                                <x-filament::badge :color="$verdicts[$check['status']][1]" class="w-12 shrink-0">{{ $verdicts[$check['status']][0] }}</x-filament::badge>
                                <div class="min-w-0 flex-1 text-sm">
                                    <p class="font-medium text-gray-800 break-words dark:text-gray-100">{{ $check['title'] }}</p>
                                    <p class="mt-0.5 text-gray-600 dark:text-gray-400">{{ $check['detail'] }}</p>
                                    @if ($check['values'] !== [])
                                        <pre class="mt-2 rounded-lg whitespace-pre-wrap break-words bg-gray-50 px-3 py-2 font-mono text-xs text-gray-700 dark:bg-gray-900/40 dark:text-gray-300">{{ implode("\n", $check['values']) }}</pre>
                                    @endif
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endforeach
        </section>

        @if ($report['raw'] !== [])
            <section class="rounded-xl bg-white p-5 shadow-xs dark:bg-gray-800">
                <x-heading :level="2" title="Raw answers" class="mb-0!" />
                <div class="mt-2 divide-y divide-gray-100 dark:divide-gray-700/60">
                    @foreach ($report['raw'] as $nameserver)
                        <details class="py-3">
                            <summary class="cursor-pointer text-sm font-medium text-gray-800 break-all dark:text-gray-100">{{ $nameserver['host'] }} <span class="font-normal text-gray-500 dark:text-gray-400">{{ $nameserver['ip'] ?? 'no address' }}</span></summary>
                            @if ($nameserver['note'])
                                <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">{{ $nameserver['note'] }}</p>
                            @endif
                            @if ($nameserver['answers'] !== [])
                                <dl class="mt-2 space-y-2 font-mono text-xs">
                                    @foreach ($nameserver['answers'] as $answer)
                                        <div>
                                            <dt class="text-gray-500 dark:text-gray-400">{{ $answer['question'] }}</dt>
                                            <dd class="break-words text-gray-800 dark:text-gray-100">
                                                @if ($answer['outcome'] !== null)
                                                    <span class="text-gray-500 dark:text-gray-400">{{ $answer['outcome'] }}</span>
                                                @else
                                                    @foreach ($answer['records'] as $record)<div>{{ $record['name'] }} {{ $record['ttl'] }} {{ $record['type'] }} {{ $record['value'] }}</div>@endforeach
                                                @endif
                                            </dd>
                                        </div>
                                    @endforeach
                                </dl>
                            @endif
                        </details>
                    @endforeach
                </div>
            </section>
        @endif
    @endif

    @if ($recent->isNotEmpty())
        <section class="rounded-xl bg-white shadow-xs dark:bg-gray-800">
            <header class="flex items-baseline justify-between gap-3 border-b border-gray-100 px-5 py-4 dark:border-gray-700/60">
                <x-heading :level="2" title="Recent domains" class="mb-0!" />
                <a href="{{ route('resources.history', ['filters' => ['tool' => ['value' => \App\Lookups\Lookups::DNS]]]) }}" class="shrink-0 text-sm font-medium text-blue-600 hover:underline dark:text-blue-400">View all</a>
            </header>
            <ul class="divide-y divide-gray-100 px-5 dark:divide-gray-700/60">
                @foreach ($recent as $lookup)
                    <li wire:key="recent-{{ $lookup->public_id }}" class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 py-3 text-sm">
                        <a href="{{ route('resources.dns', ['domain' => $lookup->target]) }}" class="min-w-0 font-medium break-all text-blue-600 hover:underline dark:text-blue-400">{{ $lookup->target }}</a>
                        <span class="text-gray-500 dark:text-gray-400">{{ $lookup->user->name ?? 'Someone no longer here' }} · {{ $lookup->created_at->local()->format('M j, Y g:i A') }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
