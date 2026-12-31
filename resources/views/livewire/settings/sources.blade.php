<div class="space-y-6">
    <x-heading title="Sources">
        <p>Where records come from besides someone typing them. What a source sends arrives on Incoming updates for review before anything changes, unless its connection has auto-apply on.</p>
        <p>A source that signs in to another tool needs a connection, one for each account it reads. Credentials are typed once, kept encrypted and never shown again, and they stay out of the data export. Deleting a connection erases them.</p>
    </x-heading>

    <section class="grid grid-cols-12 gap-6">
        @foreach ($sources as $source)
            <div class="col-span-full flex flex-col rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800 xl:col-span-6 2xl:col-span-4">
                <div class="grow">
                    <x-heading :level="2" :title="$source->name" flush />
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">{{ $source->kind === 'file' ? 'Uploaded files, imported from Incoming updates.' : 'Syncs records from another tool.' }}</p>
                    @unless ($source->onPlan($tenant))
                        <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">Needs {{ $source->feature->label() }}, which is not on your plan. See Billing for the plans that include it. Its connections are kept but not synced.</p>
                    @endunless
                </div>
                <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">
                    @if ($source->needsConnection())
                        {{ trans_choice('{0} No connections yet|{1} :count connection|[2,*] :count connections', $counts[$source->key] ?? 0) }}
                    @else
                        No connection needed
                    @endif
                </p>
            </div>
        @endforeach
    </section>

    {{-- Always on the page, so each sync that starts or ends is announced. --}}
    <div role="status" class="sr-only">
        @foreach ($announcements as $announcement)
            <p>{{ $announcement }}</p>
        @endforeach
    </div>

    {{-- Deleting a connection or picking its client removes the focused button, so focus moves to the list. --}}
    <section aria-label="Connections" tabindex="-1" class="focus:outline-none" x-data
        x-on:source-connection-deleted.window="setTimeout(() => $el.focus(), 100)"
        x-on:source-connection-client-picked.window="setTimeout(() => $el.focus(), 100)">
        {{ $this->table }}
    </section>
    <x-filament-actions::modals />
</div>
