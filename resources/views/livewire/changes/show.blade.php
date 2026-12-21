@php($viewer = auth()->user())
<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('changes.index') }}" class="text-sm text-gray-600 hover:underline dark:text-gray-400">Change management</a>
            <h1 class="mt-1 text-2xl md:text-3xl text-gray-800 dark:text-gray-100 font-bold">{{ $change->title }}</h1>
            <p class="mt-2 flex flex-wrap items-center gap-2 text-sm text-gray-600 dark:text-gray-400">
                <x-filament::badge :color="$change->statusColor()">{{ $change->statusLabel() }}</x-filament::badge>
                @if ($change->when())<span>{{ $change->status === 'planned' ? 'planned for' : 'on' }} {{ $change->when()->local()->format('M j, Y g:i A') }}</span>@endif
                @if ($change->doneBy)<span>· by {{ $change->doneBy->name }}</span>@endif
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            {{ $this->approveAction }}
            {{ $this->markDoneAction }}
            @can('changes.manage')
                <x-filament::button tag="a" href="{{ route('changes.edit', $change) }}" color="gray">Edit</x-filament::button>
            @endcan
            {{ $this->rollBackAction }}
            {{ $this->cancelAction }}
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
                <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Why</h2>
                <p class="mt-2 whitespace-pre-line text-gray-800 dark:text-gray-100">{{ $change->reason }}</p>
            </section>

            @if (filled($change->description))
                <article class="prose max-w-none rounded-xl bg-white p-6 shadow-xs dark:prose-invert dark:bg-gray-800">
                    {{ \App\Docs\Markdown::render($change->description) }}
                </article>
            @endif

            @if (filled($change->rollback))
                <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
                    <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">How to undo it</h2>
                    <p class="mt-2 whitespace-pre-line">{{ $change->rollback }}</p>
                </section>
            @endif
        </div>

        <div class="space-y-6">
            <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
                <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">What it touched</h2>
                @if ($change->targets->isEmpty())
                    <p class="mt-3 text-sm text-gray-500">Nothing listed.</p>
                @else
                    <ul class="mt-3 space-y-2 text-sm">
                        @foreach ($change->targets as $target)
                            <li>
                                <span class="block text-xs text-gray-500">{{ \App\Changes\TargetKinds::label($target->kind) }}</span>
                                @if ($url = $target->url($viewer))
                                    <a href="{{ $url }}" class="font-medium hover:underline">{{ $target->label }}</a>
                                @else
                                    <span class="font-medium">{{ $target->label }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            @if ($configCopies->isNotEmpty())
                <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
                    <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Config copies</h2>
                    <ul class="mt-3 space-y-1 text-sm">
                        @foreach ($configCopies as $copy)
                            <li>{{ ucfirst($copy->change_role) }}: @if ($copy->asset)<a class="font-medium hover:underline" href="{{ route('assets.show', $copy->asset) }}">{{ $copy->asset->asset_tag ?: $copy->asset->displayName() }}</a>@endif <span class="text-gray-500">{{ $copy->created_at->local()->toDayDateTimeString() }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($change->files->isNotEmpty())
                <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
                    <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Files</h2>
                    <ul class="mt-3 space-y-2 text-sm">
                        @foreach ($change->files as $attached)
                            <li>
                                <span class="block text-xs text-gray-500">{{ \App\Models\ChangeFile::ROLES[$attached->role] ?? 'Other' }}</span>
                                @if ($attached->file && $viewer->can('files.view'))
                                    <a href="{{ route('files.show', $attached->file) }}" class="font-medium hover:underline">{{ $attached->file->name }}</a>
                                @else
                                    <span class="font-medium">{{ $attached->file?->name ?? 'A file' }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section class="space-y-3 rounded-xl bg-white p-6 text-sm shadow-xs dark:bg-gray-800">
                @if ($change->ticket_url)
                    <div><span class="block text-xs text-gray-500">Request ticket</span><a href="{{ $change->ticket_url }}" target="_blank" rel="noopener noreferrer" class="break-all text-blue-600 hover:underline dark:text-blue-400">{{ $change->ticket_url }}</a></div>
                @endif
                <div><span class="block text-xs text-gray-500">Asked by</span>{{ $change->requester() ?? 'Not recorded' }}</div>
                <div><span class="block text-xs text-gray-500">Done by</span>{{ $change->doneBy?->name ?? 'Nobody yet' }}</div>
                @if ($change->approved_at)
                    <div><span class="block text-xs text-gray-500">Approved</span>{{ $change->approvedBy?->name ?? 'Someone' }}, {{ $change->approved_at->local()->format('M j, Y g:i A') }}</div>
                @endif
                <div><span class="block text-xs text-gray-500">Recorded</span>{{ $change->created_at->local()->format('M j, Y g:i A') }}</div>
            </section>
        </div>
    </div>

    <x-filament-actions::modals />
</div>
