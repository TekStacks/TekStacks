<section data-doc-pinned aria-label="Pinned pages" class="mb-3 border-b border-gray-200 pb-3 dark:border-gray-700/60">
    <h3 class="mb-1 flex items-center gap-1 px-2 text-xs font-semibold uppercase text-gray-400 dark:text-gray-500">
        <x-filament::icon icon="heroicon-m-bookmark" class="h-3.5 w-3.5" />Pinned
    </h3>
    <ul class="space-y-0.5">
        @foreach ($pages as $node)
            <li wire:key="tree-pinned-{{ $node->public_id }}">
                <a href="{{ route('docs.show', $node) }}" @class([
                    'flex items-center gap-1.5 rounded px-1.5 py-1 hover:bg-gray-100 dark:hover:bg-gray-700/50',
                    'bg-blue-50 font-medium text-blue-700 dark:bg-blue-500/15 dark:text-blue-300' => $node->public_id === $tree['page'],
                    'text-gray-700 dark:text-gray-200' => $node->public_id !== $tree['page'],
                ])>
                    <x-filament::icon icon="heroicon-o-document-text" class="h-4 w-4 shrink-0 text-gray-400" /><span class="truncate">{{ $node->title }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</section>
