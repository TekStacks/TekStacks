@props(['redis' => true])

@php
    $database = (array) config('database.connections.'.config('database.default'));
    $cache = config('install.configured_cache');
@endphp

<ul class="space-y-2 rounded-lg bg-green-500/10 px-3 py-2 text-sm text-green-700 dark:text-green-400">
    <li class="flex items-baseline justify-between gap-3">
        <span class="min-w-0 break-words">Your database is connected and set up: {{ $database['database'] ?? '' }} on {{ $database['host'] ?? '' }}:{{ $database['port'] ?? '' }}.</span>
        <a class="shrink-0 font-medium underline hover:no-underline" href="/install/database">Change<span class="sr-only"> the database</span></a>
    </li>
    @if ($redis)
        <li class="flex items-baseline justify-between gap-3">
            <span class="min-w-0 break-words">
                @if ($cache === 'redis')
                    Redis is connected: {{ config('database.redis.default.host') }}:{{ config('database.redis.default.port') }}, for the cache and queue.
                @elseif ($cache === 'database')
                    Redis is skipped: the cache and queue are in the database.
                @else
                    Redis is not used: the cache is on {{ $cache }}.
                @endif
            </span>
            <a class="shrink-0 font-medium underline hover:no-underline" href="/install/redis">Change<span class="sr-only"> Redis</span></a>
        </li>
    @endif
</ul>
