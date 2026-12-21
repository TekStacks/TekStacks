<div>
<x-docs.layout :page="$page">
<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <nav data-breadcrumb aria-label="Breadcrumb" class="text-sm text-gray-600 dark:text-gray-400">
                <a href="{{ route('docs.index') }}" class="hover:underline">Documentation</a>
                @foreach ($page->folder?->lineage() ?? [] as $crumb)
                    / <a href="{{ route('docs.folders.show', $crumb) }}" class="hover:underline">{{ $crumb->name }}</a>
                @endforeach
                @foreach ($page->ancestors() as $ancestor)
                    / <a href="{{ route('docs.show', $ancestor) }}" class="hover:underline">{{ $ancestor->title }}</a>
                @endforeach
                / <span aria-current="page">{{ $page->title }}</span>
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
        </div>
        @can('docs.manage')
            <div class="flex flex-wrap items-center gap-2">
                <x-filament::button tag="a" href="{{ route('docs.edit', $page) }}">Edit</x-filament::button>
                <x-filament::button tag="a" href="{{ route('docs.create', ['parent' => $page->public_id]) }}" color="gray">New page here</x-filament::button>
                {{ $this->moveAction }}
                {{ $this->pinAction }}
                {{ $this->unpinAction }}
                @foreach ($addedActions as $name)
                    {{ $this->getAction($name) }}
                @endforeach
                {{ $this->archiveAction }}
            </div>
        @endcan
    </div>

    <article class="prose max-w-none rounded-xl bg-white p-6 shadow-xs dark:prose-invert dark:bg-gray-800">
        @if (blank($page->body))
            <p class="text-gray-500 dark:text-gray-400">This page is empty.</p>
        @else
            {{ \App\Docs\Markdown::render($page->body, imagePlaceholders: true) }}
        @endif
    </article>

    <x-changes.touching :subject="$page" />

    @if ($page->children->isNotEmpty())
        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
            <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Pages in {{ $page->title }}</h2>
            <ul class="mt-3 space-y-1">
                @foreach ($page->children as $child)
                    <li><a href="{{ route('docs.show', $child) }}" class="hover:underline">{{ $child->title }}</a></li>
                @endforeach
            </ul>
        </section>
    @endif

</div>
</x-docs.layout>

    <x-filament-actions::modals />
</div>
