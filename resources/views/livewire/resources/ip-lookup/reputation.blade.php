@php($listings = ['clear' => ['Not listed', 'success'], 'listed' => ['Listed', 'danger'], 'refused' => ['Would not answer this server', 'gray'], 'unknown' => ['Unexpected answer', 'warning'], 'unanswered' => ['Did not answer', 'warning']])
@if ($section['checked'])
    <ul class="divide-y divide-gray-100 dark:divide-gray-700/60">
        @foreach ($section['lists'] as $list)
            <li class="flex flex-wrap items-center justify-between gap-2 py-2 first:pt-0 last:pb-0">
                <span class="text-gray-800 dark:text-gray-100">{{ $list['name'] }}</span>
                <x-filament::badge :color="$listings[$list['status']][1]">{{ $listings[$list['status']][0] }}</x-filament::badge>
            </li>
        @endforeach
    </ul>
@else
    <p class="text-gray-600 dark:text-gray-400">The blocklists checked cover IPv4 addresses only.</p>
@endif
