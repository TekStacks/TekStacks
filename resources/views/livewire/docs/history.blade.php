<div>
<x-docs.layout drag :page="$page">
<div class="space-y-6">
    <div>
        <a href="{{ route('docs.show', $page) }}" class="text-sm text-gray-600 hover:underline dark:text-gray-400">{{ $page->title }}</a>
        <x-heading title="Revisions" class="mt-1 mb-0!">The earlier versions of this page. Pick one to read it, or restore it as the current page.</x-heading>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
            <ul class="divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
                @foreach ($revisions as $item)
                    <li class="py-2">
                        <a href="{{ route('docs.history', ['page' => $page, 'revision' => $item->public_id]) }}" @class(['hover:underline', 'font-semibold' => $shown?->is($item)])>
                            {{ $item->created_at->local()->format('M j, Y g:i A') }}
                        </a>
                        <div class="text-gray-600 dark:text-gray-400">
                            {{ $item->user?->name ?? 'Someone' }}@if ($loop->first) · current @endif
                            @if ($item->note) · {{ $item->note }}@endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>

        <div class="lg:col-span-2">
            @if ($shown)
                <div class="mb-3 flex items-center justify-between gap-4">
                    <x-heading :level="2" :title="$shown->title" flush />
                    @can('docs.manage')
                        @unless ($revisions->first()?->is($shown))
                            {{ ($this->restoreAction)(['revision' => $shown->public_id]) }}
                        @endunless
                    @endcan
                </div>
                <article class="prose max-w-none rounded-xl bg-white p-6 shadow-xs dark:prose-invert dark:bg-gray-800">
                    {{ \App\Docs\Markdown::render($shown->body, imagePlaceholders: true, reference: \App\Docs\References::resolverFor($page)) }}
                </article>
            @else
                <p class="text-sm text-gray-600 dark:text-gray-400">Pick a version to see it.</p>
            @endif
        </div>
    </div>

</div>
</x-docs.layout>

    <x-filament-actions::modals />
</div>
