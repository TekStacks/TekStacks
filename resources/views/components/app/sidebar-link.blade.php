@props(['href', 'icon', 'active' => false, 'newTab' => false, 'count' => null, 'countLabel' => null])

<li {{ $attributes->class([
    'pl-4 pr-3 py-2 rounded-lg mb-0.5 last:mb-0 bg-linear-to-r',
    'from-blue-500/[0.12] dark:from-blue-500/[0.24] to-blue-500/[0.04]' => $active,
    'lg:sidebar-collapsed:hover:from-blue-500/[0.06] lg:sidebar-collapsed:hover:to-blue-500/[0.02] dark:lg:sidebar-collapsed:hover:from-blue-500/[0.12] lg:sidebar-collapsed:has-focus-visible:from-blue-500/[0.06] lg:sidebar-collapsed:has-focus-visible:to-blue-500/[0.02] dark:lg:sidebar-collapsed:has-focus-visible:from-blue-500/[0.12]' => ! $active,
]) }} data-sidebar-tip="{{ trim(strip_tags((string) $slot)) }}">
    <a href="{{ $href }}" @if ($newTab) target="_blank" rel="noopener" @endif @class([
        'block text-gray-800 dark:text-gray-100 truncate transition',
        'hover:text-gray-900 dark:hover:text-white' => ! $active,
    ])>
        <div class="flex items-center">
            <x-filament::icon :icon="$icon" @class(['h-5 w-5 shrink-0', 'text-blue-500' => $active, 'text-gray-400 dark:text-gray-500' => ! $active]) />
            <span class="text-sm font-medium ml-4 lg:opacity-0 lg:sidebar-expanded:opacity-100 duration-200">{{ $slot }}</span>
            @if ($count)
                <span class="ml-auto rounded-full bg-blue-600 px-2 text-xs font-medium text-white lg:opacity-0 lg:sidebar-expanded:opacity-100" title="{{ $count }} {{ $countLabel }}">{{ $count }}</span>
            @endif
        </div>
    </a>
</li>
