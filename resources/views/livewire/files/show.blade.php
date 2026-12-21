@php($canManage = auth()->user()->can('files.manage') && ! $file->isDeleted())
<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('files.index') }}" class="text-sm text-gray-600 hover:underline dark:text-gray-400">Files</a>
            <h1 class="mt-1 text-2xl md:text-3xl text-gray-800 dark:text-gray-100 font-bold">{{ $file->name }}</h1>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                {{ $file->isSnippet() ? 'Snippet' : 'Upload' }} · {{ \App\Files\StorageQuota::human($file->size) }}
                · updated {{ $file->updated_at->local()->toFormattedDateString() }}@if ($file->updatedBy) by {{ $file->updatedBy->name }}@endif
                @if ($file->archived_at) · <span class="rounded bg-gray-200 px-1.5 py-0.5 text-xs text-gray-700 dark:bg-gray-700 dark:text-gray-300">Archived</span>@endif
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @unless ($file->isDeleted())
                <x-filament::button tag="a" href="{{ route('files.download', $file) }}">Download</x-filament::button>
            @endunless
            @if ($canManage && ($file->isSnippet() || $file->isEditableText()))
                <x-filament::button tag="a" href="{{ route('files.edit', $file) }}" color="gray">Edit</x-filament::button>
            @endif
            {{ $this->shareAction }}
            @if (! $file->isSnippet() && ! $file->isDeleted() && auth()->user()->can('files.manage'))
                <x-files.chunked-upload :file="$file" label="Upload a new version" :primary="false" />
            @endif
            @if ($canManage)
                <x-filament::button type="button" wire:click="archive" color="gray">{{ $file->archived_at ? 'Unarchive' : 'Archive' }}</x-filament::button>
                {{ $this->deleteAction }}
            @endif
        </div>
    </div>

    @if ($file->isDeleted())
        <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 text-sm dark:border-gray-700 dark:bg-gray-900/50">
            Deleted by {{ $file->deletedBy?->name ?? 'someone' }} on {{ $file->content_deleted_at->local()->format('M j, Y g:i A') }}. The content is gone; this record, its versions and its activity stay.
        </div>
    @endif

    @if ($file->description)
        <p class="text-gray-700 dark:text-gray-300">{{ $file->description }}</p>
    @endif

    @if ($file->isImage())
        <a href="{{ route('files.image', $file) }}" target="_blank" class="block w-fit max-w-full rounded-xl bg-white p-2 shadow-xs dark:bg-gray-800">
            <img src="{{ route('files.image', $file) }}" alt="{{ $file->name }}" class="max-h-[32rem] max-w-full rounded-lg object-contain">
        </a>
    @endif

    @if (! $file->isDeleted() && $file->isText() && ! $file->isEditableText())
        <div class="rounded-xl border border-gray-200 bg-white p-4 text-sm text-gray-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
            This file is {{ \App\Files\StorageQuota::human($file->size) }}. To keep pages fast, files over {{ \App\Files\StorageQuota::human(\App\Models\File::EDITABLE_BYTES) }} are not shown or edited here. Download it to read or change it, and upload the changed file as a new version.
        </div>
    @endif

    @include('livewire.files.code', ['parts' => $parts])

    <x-changes.touching :subject="$file" />

    @if ($canManage && ($share || $opens->isNotEmpty()))
        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
            <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Sharing</h2>
            @if ($share)
                <div class="mt-3" x-data="{ copied: false }">
                    <div class="flex flex-wrap items-center gap-2">
                        <input type="text" readonly value="{{ $share->url() }}" x-ref="link" x-on:focus="$el.select()" class="form-input min-w-0 grow text-sm">
                        <x-filament::button type="button" x-on:click="navigator.clipboard.writeText($refs.link.value); copied = true; setTimeout(() => copied = false, 1500)"><span x-text="copied ? 'Copied' : 'Copy'">Copy</span></x-filament::button>
                        <x-filament::button tag="a" href="{{ $share->url() }}" target="_blank" rel="noopener" color="gray">Open</x-filament::button>
                        {{ ($this->turnOffAction)(['share' => $share->public_id]) }}
                    </div>
                    <p class="mt-2 text-sm">
                        Made by {{ $share->createdBy?->name ?? 'someone' }} on {{ $share->created_at->local()->format('M j, Y g:i A') }}
                        · {{ $share->expires_at ? 'works until '.$share->expires_at->local()->format('M j, g:i A') : 'works until turned off' }}
                        · opened {{ trans_choice(':count time|:count times', $share->downloads) }}
                    </p>
                </div>
            @else
                <p class="mt-3 text-sm">Not shared right now. Use Share to make a link.</p>
            @endif

            @if ($opens->isNotEmpty() && auth()->user()->can('audit.view'))
                <h3 class="mt-6 text-xs font-semibold uppercase text-gray-400 dark:text-gray-500">Opened</h3>
                <ul class="mt-2 divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
                    @foreach ($opens as $open)
                        <li class="flex flex-wrap justify-between gap-2 py-1.5">
                            <span>{{ $open->created_at->local()->format('M j, Y g:i A') }} · {{ ['viewed' => 'Viewed', 'downloaded' => 'Downloaded', 'raw' => 'Raw text'][$open->how] ?? $open->how }}@unless ($open->share?->is($share)) · an earlier link @endunless</span>
                            <span class="text-gray-500">{{ $open->ip ?? 'Unknown IP' }} · {{ $open->browser() }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
        <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Versions</h2>
        <ul class="mt-3 divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
            @foreach ($versions as $version)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span>
                        {{ $version->created_at->local()->format('M j, Y g:i A') }} · {{ $version->user?->name ?? 'Someone' }} · {{ \App\Files\StorageQuota::human($version->size) }}
                        @if ($version->note) · {{ $version->note }}@endif
                        @if ($version->is($file->currentVersion)) · <span class="font-medium">current</span>@endif
                    </span>
                    <span class="flex items-center gap-3">
                        @unless ($file->isDeleted())
                            <a href="{{ route('files.versions.download', [$file, $version]) }}" class="text-blue-500 hover:text-blue-600">Download</a>
                        @endunless
                        @if ($canManage && ! $version->is($file->currentVersion))
                            {{ ($this->restoreAction)(['version' => $version->public_id]) }}
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
    </section>

    <x-filament-actions::modals />
</div>
