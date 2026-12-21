<div>
    <x-heading title="Inbox" class="mb-6">
        <p>Notices and reminders that would have been emailed to you while this TekStacks does not send mail. Open one to
            read it; messages are kept for a year.</p>
    </x-heading>

    @if ($mailOn)
        <div class="mb-6 rounded-lg bg-blue-50 px-4 py-3 text-sm text-blue-800 dark:bg-blue-900/30 dark:text-blue-200" data-live-mail-banner>
            Local delivery is off because live mail is on. New notices and reminders are emailed; the messages here stay
            until you delete them.
        </div>
    @endif

    <div class="flex min-h-[28rem] overflow-hidden rounded-xl bg-white shadow-xs dark:bg-gray-800">
        <section aria-label="Messages" @class([
            'w-full shrink-0 border-gray-200 md:w-72 md:border-r xl:w-80 dark:border-gray-700/60',
            'max-md:hidden' => $current !== null,
        ])>
            <div class="px-5 py-4">
                <p class="mb-3 text-xs font-semibold uppercase text-gray-400 dark:text-gray-500">Inbox ({{ $messages->count() }})</p>
                @if ($messages->isEmpty())
                    <p class="text-sm text-gray-500 dark:text-gray-400">Nothing here.</p>
                @else
                    <ul class="space-y-1">
                        @foreach ($messages as $message)
                            <li class="-mx-2" wire:key="message-{{ $message->public_id }}">
                                <button type="button" data-message="{{ $message->public_id }}" @unless ($message->isRead()) data-unread @endunless
                                        wire:click="open('{{ $message->public_id }}')" @if ($current?->is($message)) aria-current="true" @endif
                                        @class([
                                            'flex w-full gap-2 rounded-lg p-2 text-left focus-visible:outline-2 focus-visible:outline-blue-500',
                                            'bg-linear-to-r from-blue-500/[0.12] to-blue-500/[0.04] dark:from-blue-500/[0.24]' => $current?->is($message),
                                            'hover:bg-gray-50 dark:hover:bg-gray-700/30' => ! $current?->is($message),
                                        ])>
                                    <span @class(['mt-1.5 h-2 w-2 shrink-0 rounded-full', 'bg-blue-500' => ! $message->isRead()])>
                                        @unless ($message->isRead())<span class="sr-only">Unread</span>@endunless
                                    </span>
                                    <span class="min-w-0 grow">
                                        <span class="mb-0.5 flex items-center justify-between gap-2">
                                            <span @class(['truncate text-xs text-gray-800 dark:text-gray-100', 'font-semibold' => ! $message->isRead(), 'font-medium' => $message->isRead()])>{{ $message->subject }}</span>
                                            <time class="shrink-0 text-xs font-medium text-gray-500" title="{{ $message->created_at->local()->toDayDateTimeString() }}">{{ $message->created_at->local()->format('M j') }}</time>
                                        </span>
                                        <span class="line-clamp-2 block text-xs text-gray-500 dark:text-gray-400">{{ $message->excerpt() }}</span>
                                    </span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </section>

        <section aria-label="Message" @class(['min-w-0 grow', 'max-md:hidden' => $current === null])>
            @if ($current)
                <div class="flex items-center justify-between gap-2 border-b border-gray-200 px-4 py-3 sm:px-6 md:px-5 dark:border-gray-700/60">
                    <x-filament::icon-button icon="heroicon-o-arrow-left" color="gray" wire:click="close" label="Back to the Inbox" class="md:hidden" />
                    <span class="grow"></span>
                    {{ $this->deleteAction }}
                </div>
                <article class="px-4 py-4 sm:px-6 md:px-5">
                    <header class="mb-4">
                        <h2 class="text-xl font-bold leading-snug text-gray-800 dark:text-gray-100">{{ $current->subject }}</h2>
                        <time class="text-xs font-medium text-gray-500">{{ $current->created_at->local()->toDayDateTimeString() }}</time>
                    </header>
                    <div class="space-y-3 text-sm text-gray-800 dark:text-gray-100">
                        @foreach ($current->paragraphs() as $index => $paragraph)
                            @foreach ($current->actionsAt($index) as $action)
                                <p><x-filament::button tag="a" :href="$action['url']">{{ $action['label'] }}</x-filament::button></p>
                            @endforeach
                            <p class="whitespace-pre-line break-words">{{ $paragraph }}</p>
                        @endforeach
                        @foreach ($current->actionsAt(count($current->paragraphs())) as $action)
                            <p><x-filament::button tag="a" :href="$action['url']">{{ $action['label'] }}</x-filament::button></p>
                        @endforeach
                    </div>
                </article>
            @else
                <p class="p-6 text-sm text-gray-500 dark:text-gray-400">Choose a message to read it.</p>
            @endif
        </section>
    </div>

    <x-filament-actions::modals />
</div>
