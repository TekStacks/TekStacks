<div class="max-w-3xl">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <x-heading title="Notifications" class="mb-0">
            <p>Everything the bell has told you, newest first. Open one to go to its ticket and mark it read.
                Old notifications are removed: read ones after {{ \App\Models\UserNotification::KEEP_READ_DAYS }} days,
                and any after {{ \App\Models\UserNotification::KEEP_DAYS }}.</p>
        </x-heading>
        {{ $this->markAllReadAction }}
    </div>

    <section class="rounded-xl bg-white shadow-xs dark:bg-gray-800">
        @if ($notifications->isEmpty())
            <p class="p-6 text-sm text-gray-500 dark:text-gray-400">Nothing yet.</p>
        @else
            <ul class="divide-y divide-gray-100 dark:divide-gray-700/60">
                @foreach ($notifications as $notification)
                    <li wire:key="notification-{{ $notification->public_id }}">
                        <button type="button" data-notification="{{ $notification->public_id }}" @unless ($notification->isRead()) data-unread @endunless
                                wire:click="open('{{ $notification->public_id }}')"
                                @class([
                                    'flex w-full gap-3 px-4 py-3 text-left text-sm hover:bg-gray-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-500 sm:px-6 dark:hover:bg-gray-700/30',
                                    'text-gray-800 dark:text-gray-100' => ! $notification->isRead(),
                                    'text-gray-500 dark:text-gray-400' => $notification->isRead(),
                                ])>
                            <span @class(['mt-1.5 h-2 w-2 shrink-0 rounded-full', 'bg-blue-500' => ! $notification->isRead()])>
                                @unless ($notification->isRead())<span class="sr-only">Unread</span>@endunless
                            </span>
                            <span class="min-w-0 grow">
                                <span @class(['block', 'font-semibold' => ! $notification->isRead()])>{{ $notification->title() }}</span>
                                @if ($notification->body() !== '')
                                    <span class="block text-gray-500 dark:text-gray-400">{{ $notification->body() }}</span>
                                @endif
                                <time class="block text-xs text-gray-500 dark:text-gray-400" title="{{ $notification->created_at->local()->toDayDateTimeString() }}">{{ $notification->created_at->local()->diffForHumans() }}</time>
                            </span>
                        </button>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <div class="mt-4">{{ $notifications->links() }}</div>

    <x-filament-actions::modals />
</div>
