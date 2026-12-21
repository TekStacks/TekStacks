@php
    $unread = $this->unread;
    $badge = $unread > 99 ? '99+' : (string) $unread;
@endphp
{{-- Redrawn by the person's private channel and every two minutes while the tab is visible, for when the socket cannot
     connect. --}}
<div class="relative" wire:poll.120s.visible data-notification-bell
     x-data="{
        open: false,
        items() { return [...this.$refs.menu.querySelectorAll('[role=menuitem]')] },
        move(step) { const items = this.items(); if (! items.length) return; const at = items.indexOf(document.activeElement); items[(at + step + items.length) % items.length].focus() },
        show() { this.open = true; this.$nextTick(() => this.items()[0]?.focus()) },
        close(focusButton = true) { this.open = false; if (focusButton) this.$refs.button.focus() },
     }"
     x-on:keydown.escape.prevent.stop="if (open) close()" x-on:click.outside="open = false">
    <button type="button" x-ref="button"
            class="relative inline-flex h-9 w-9 items-center justify-center rounded-lg text-gray-600 hover:bg-gray-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:text-gray-300 dark:hover:bg-gray-700/50"
            aria-haspopup="menu" x-bind:aria-expanded="open.toString()" aria-expanded="false" aria-controls="notifications-menu"
            aria-label="Notifications, {{ $unread > 0 ? $unread.' unread' : 'none unread' }}"
            x-on:click="open ? close(false) : show()" x-on:keydown.arrow-down.prevent="show()">
        <x-filament::icon icon="heroicon-o-bell" class="h-5 w-5" />
        @if ($unread > 0)
            <span class="absolute -right-0.5 -top-0.5 min-w-4 rounded-full bg-blue-600 px-1 text-center text-[10px] font-semibold leading-4 text-white" aria-hidden="true" data-badge>{{ $badge }}</span>
        @endif
    </button>
    <div id="notifications-menu" x-ref="menu" x-show="open" x-cloak x-transition.opacity
         class="fixed inset-x-2 top-16 z-50 max-h-[calc(100dvh-5rem)] overflow-y-auto rounded-xl border border-gray-200 bg-white p-2 text-sm shadow-lg sm:absolute sm:inset-x-auto sm:right-0 sm:top-full sm:mt-2 sm:w-96 dark:border-gray-700/60 dark:bg-gray-800"
         role="menu" aria-label="Notifications" x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)">
        <div class="flex items-center justify-between gap-2 px-2 pb-1 pt-1.5">
            <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">Notifications</p>
            {{ $this->markAllReadAction }}
        </div>
        @forelse ($this->notifications as $notification)
            <button type="button" role="menuitem" wire:key="notification-{{ $notification->public_id }}" data-notification="{{ $notification->public_id }}"
                    wire:click="open('{{ $notification->public_id }}')"
                    @class([
                        'flex w-full gap-2 rounded-lg px-2 py-2 text-left hover:bg-gray-100 focus:bg-gray-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-500 dark:hover:bg-gray-700/50 dark:focus:bg-gray-700/50',
                        'text-gray-800 dark:text-gray-100' => ! $notification->isRead(),
                        'text-gray-500 dark:text-gray-400' => $notification->isRead(),
                    ])>
                <span @class(['mt-1.5 h-2 w-2 shrink-0 rounded-full', 'bg-blue-500' => ! $notification->isRead()])>
                    @unless ($notification->isRead())<span class="sr-only">Unread</span>@endunless
                </span>
                <span class="min-w-0 grow">
                    <span @class(['block truncate', 'font-semibold' => ! $notification->isRead()])>{{ $notification->title() }}</span>
                    @if ($notification->body() !== '')
                        <span class="line-clamp-2 block text-gray-500 dark:text-gray-400">{{ $notification->body() }}</span>
                    @endif
                    <time class="block text-xs text-gray-500 dark:text-gray-400" title="{{ $notification->created_at->local()->toDayDateTimeString() }}">{{ $notification->created_at->local()->diffForHumans() }}</time>
                </span>
            </button>
        @empty
            <p class="px-2 py-3 text-gray-500 dark:text-gray-400">Nothing new</p>
        @endforelse
        <div class="mt-1 border-t border-gray-200 px-2 pt-2 pb-1 dark:border-gray-700/60">
            <a role="menuitem" href="{{ route('notifications.index') }}"
               class="block rounded-lg px-2 py-1.5 text-center font-medium text-blue-600 hover:bg-gray-100 focus:bg-gray-100 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-500 dark:text-blue-400 dark:hover:bg-gray-700/50 dark:focus:bg-gray-700/50">See all</a>
        </div>
    </div>
    <x-filament-actions::modals />
</div>
