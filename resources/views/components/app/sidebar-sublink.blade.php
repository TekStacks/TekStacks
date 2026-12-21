@props(['href', 'active' => false, 'count' => null])

<li class="mb-1 last:mb-0">
    <a href="{{ $href }}" @class([
        'flex items-center justify-between gap-2 text-gray-500/90 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200 transition truncate',
        'text-blue-500!' => $active,
    ])>
        <span class="text-sm font-medium lg:opacity-0 lg:sidebar-expanded:opacity-100 duration-200">{{ $slot }}</span>
        @if ($count)
            <span class="rounded-full bg-violet-500 px-2 text-xs font-medium text-white lg:opacity-0 lg:sidebar-expanded:opacity-100">{{ $count }}</span>
        @endif
    </a>
</li>
