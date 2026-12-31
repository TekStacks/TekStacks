<div>
<x-docs.layout :drag="$space->archived_at === null" :page="$page" :space="$space" :tree="$tree" :archived="$archived">
<x-slot:under-tree>
    <label class="mt-3 flex items-center gap-2 border-t border-gray-200 px-1.5 pt-3 text-sm text-gray-600 dark:border-gray-700/60 dark:text-gray-400">
        <input type="checkbox" wire:model.live="archived" class="form-checkbox"> Show archived pages
    </label>
</x-slot:under-tree>
<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <nav data-breadcrumb aria-label="Breadcrumb" class="text-sm text-gray-600 dark:text-gray-400">
                <a href="{{ route('docs.index') }}" class="hover:underline">Documentation</a>
                @if ($home)
                    / <span aria-current="page">{{ $space->name }}</span>
                @else
                    / <a href="{{ route('docs.show', $space->homePage) }}" class="hover:underline">{{ $space->name }}</a>
                    @foreach ($above as $ancestor)
                        / <a href="{{ route('docs.show', $ancestor) }}" class="hover:underline">{{ $ancestor->title }}</a>
                    @endforeach
                    / <span aria-current="page">{{ $page->title }}</span>
                @endif
            </nav>
            <h1 class="mt-1 text-2xl md:text-3xl text-gray-800 dark:text-gray-100 font-bold">{{ $page->title }}</h1>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                Updated {{ $page->updated_at->local()->toFormattedDateString() }}@if ($page->updatedBy) by {{ $page->updatedBy->name }}@endif
                · <a href="{{ route('docs.history', $page) }}" class="hover:underline">Revisions</a>
                @if ($page->archived_at) · <span class="rounded bg-gray-200 px-1.5 py-0.5 text-xs text-gray-700 dark:bg-gray-700 dark:text-gray-300">Archived</span>@endif
                @if ($badges) · @endif
                @foreach ($badges as $badge)
                    @if ($badge->url)<a href="{{ $badge->url }}" class="rounded bg-blue-100 px-1.5 py-0.5 text-xs text-blue-700 hover:underline focus-visible:underline dark:bg-blue-500/20 dark:text-blue-300">{{ $badge->label }}</a>@else<span class="rounded bg-blue-100 px-1.5 py-0.5 text-xs text-blue-700 dark:bg-blue-500/20 dark:text-blue-300">{{ $badge->label }}</span>@endif
                @endforeach
            </p>
            @if ($owner)
                <p class="mt-1 flex items-start gap-1.5 text-sm text-gray-600 dark:text-gray-400">
                    <x-filament::icon icon="heroicon-o-building-office" class="mt-0.5 h-4 w-4 shrink-0" /><span class="min-w-0 wrap-anywhere">{{ \App\Tenancy\ReadOnlyInClient::reason($owner) }}</span>
                </p>
            @endif
        </div>
        @if ($owner === null && auth()->user()->can('docs.manage'))
            <div class="flex flex-wrap items-center gap-2">
                <x-filament::button tag="a" href="{{ route('docs.edit', $page) }}">Edit</x-filament::button>
                @if ($space->archived_at === null && $page->archived_at === null)
                    <x-filament::button tag="a" href="{{ route('docs.create', $home ? ['space' => $space->public_id] : ['parent' => $page->public_id]) }}" color="gray">{{ $home ? 'New page' : 'New page here' }}</x-filament::button>
                @endif
                {{ $this->moveAction }}
                {{-- Pin and Unpin take each other's place, which drops focus: it goes to the one now shown, else to Edit. --}}
                <div class="contents" x-data x-on:page-pinned.window="setTimeout(() => document.activeElement === document.body && ($el.querySelector('button') ?? $el.parentElement.querySelector('a')).focus({ preventScroll: true }), 100)">
                    {{ $this->pinAction }}
                    {{ $this->unpinAction }}
                </div>
                @foreach ($addedActions as $name)
                    {{ $this->getAction($name) }}
                @endforeach
                {{ $this->archiveAction }}
            </div>
        @endif
    </div>

    @if ($space->archived_at !== null)
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-5 py-4 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
            This space is archived.
            @if ($owner === null && auth()->user()->can('docs.manage'))
                <a href="{{ route('docs.index', ['archived' => 1]) }}" class="font-medium underline">Restore it from the archived spaces</a>
            @endif
        </div>
    @endif

    @if ($pinned->isNotEmpty())
        <x-docs.page-list data-doc-pinned title="Pinned pages" icon="heroicon-o-bookmark" :pages="$pinned" />
    @endif

    @unless (blank($page->body) && $children->isNotEmpty())
    <div class="lg:flex lg:items-start lg:gap-6 lg:max-xl:sidebar-expanded:block">
        @if ($headings)
            <x-docs.on-this-page :headings="$headings" />
        @endif
        <article class="prose min-w-0 max-w-none flex-1 rounded-xl bg-white p-6 shadow-xs dark:prose-invert dark:bg-gray-800">
            @if (blank($page->body))
                <p class="text-gray-500 dark:text-gray-400">This page is empty.</p>
            @else
                {{ $body }}
            @endif
        </article>
    </div>
    @endunless

    @if ($children->isNotEmpty())
        <x-docs.page-list :title="'Pages in '.($home ? $space->name : $page->title)" :pages="$children" />
    @endif

    <x-changes.touching :subject="$page" />

    <x-docs.steps :previous="$steps['previous']" :next="$steps['next']" />
</div>
</x-docs.layout>

    <x-filament-actions::modals />
</div>
