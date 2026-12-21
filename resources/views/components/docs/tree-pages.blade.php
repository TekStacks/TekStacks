@foreach ($pages as $node)
    <li wire:key="tree-page-{{ $node->public_id }}">
        <a href="{{ route('docs.show', $node) }}"@if ($node->public_id === $tree['page']) aria-current="page"@endif @class([
            'flex items-center gap-1.5 rounded py-1 pl-6 pr-1.5 hover:bg-gray-100 dark:hover:bg-gray-700/50',
            'bg-blue-50 font-medium text-blue-700 dark:bg-blue-500/15 dark:text-blue-300' => $node->public_id === $tree['page'],
            'text-gray-700 dark:text-gray-200' => ! $node->archived_at && $node->public_id !== $tree['page'],
            'text-gray-500 line-through' => $node->archived_at,
        ])>
            <x-filament::icon icon="heroicon-o-document-text" class="h-4 w-4 shrink-0 text-gray-400" /><span class="truncate">{{ $node->title }}</span>
        </a>
        @if ($node->children->isNotEmpty())
            <ul class="ml-3 space-y-0.5 border-l border-gray-200 pl-2 dark:border-gray-700/60">
                @include('components.docs.tree-pages', ['pages' => $node->children, 'tree' => $tree])
            </ul>
        @endif
    </li>
@endforeach
