<div wire:poll.120s.visible>
    @if ($shown)
        <a href="{{ route('inbox') }}" data-inbox-icon
           class="relative inline-flex h-9 w-9 items-center justify-center rounded-lg text-gray-600 hover:bg-gray-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:text-gray-300 dark:hover:bg-gray-700/50"
           aria-label="Inbox, {{ $unread > 0 ? $unread.' unread' : 'none unread' }}">
            <x-filament::icon icon="heroicon-o-envelope" class="h-5 w-5" />
            @if ($unread > 0)
                <span class="absolute -right-0.5 -top-0.5 min-w-4 rounded-full bg-blue-600 px-1 text-center text-[10px] font-semibold leading-4 text-white" aria-hidden="true" data-inbox-badge>{{ $unread > 99 ? '99+' : $unread }}</span>
            @endif
        </a>
    @endif
</div>
