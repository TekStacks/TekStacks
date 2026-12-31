@foreach ($pages as $node)
    <li data-tree-page="{{ $node->public_id }}"{{ $node->id === $tree['home'] ? ' data-home' : '' }}{{ $node->archived_at ? ' data-archived' : '' }} class="data-dragging:opacity-50" @if ($node->children->isNotEmpty()) data-page="{{ $node->public_id }}"{{ in_array($node->public_id, $tree['open'], true) ? ' data-open' : '' }}@endif wire:key="tree-page-{{ $node->public_id }}">
        <div data-tree-row @class([
            'flex items-center gap-0.5',
            'rounded data-[drop=after]:shadow-[0_2px_0_0_var(--color-blue-500)] data-[drop=before]:shadow-[0_-2px_0_0_var(--color-blue-500)] data-[drop=inside]:bg-blue-50 data-[drop=inside]:ring-2 data-[drop=inside]:ring-blue-500 dark:data-[drop=inside]:bg-blue-500/15' => $tree['drag'],
        ])>
            @if ($node->children->isNotEmpty())
                <x-docs.tree-toggle :branch="$node->public_id" :name="$node->title" />
            @endif
            <a href="{{ route('docs.show', $node) }}"@if ($node->public_id === $tree['page']) aria-current="page"@endif @class([
                'flex min-w-0 flex-1 items-center gap-1.5 rounded px-1.5 py-1 hover:bg-gray-100 dark:hover:bg-gray-700/50',
                'ml-6.5' => $node->children->isEmpty(),
                'bg-blue-50 font-medium text-blue-700 dark:bg-blue-500/15 dark:text-blue-300' => $node->public_id === $tree['page'],
                'text-gray-700 dark:text-gray-200' => ! $node->archived_at && $node->public_id !== $tree['page'],
                'text-gray-500 line-through' => $node->archived_at,
            ])>
                <x-filament::icon :icon="$node->id === $tree['home'] ? 'heroicon-o-home' : 'heroicon-o-document-text'" class="h-4 w-4 shrink-0 text-gray-400" /><span class="truncate">{{ $node->title }}</span>
            </a>
            @foreach ($tree['badges']->listBadges($node) as $badge)
                <span class="shrink-0 rounded bg-blue-100 px-1.5 py-0.5 text-xs text-blue-700 dark:bg-blue-500/20 dark:text-blue-300">{{ $badge->label }}</span>
            @endforeach
            @if ($tree['drag'] && $node->id !== $tree['home'])
                {{-- Only with a mouse: touch screens do not start a browser drag. --}}
                <span draggable="true" x-on:dragstart="lift($event)" x-on:dragend="settle()" title="Drag to move {{ $node->title }}" aria-hidden="true"
                      class="hidden shrink-0 cursor-grab rounded p-1 text-gray-400 hover:bg-gray-100 hover:text-gray-600 active:cursor-grabbing pointer-fine:block dark:hover:bg-gray-700/50 dark:hover:text-gray-200">
                    <x-filament::icon icon="heroicon-m-bars-2" class="h-4 w-4" />
                </span>
            @endif
        </div>
        @if ($node->children->isNotEmpty())
            <ul @unless (in_array($node->public_id, $tree['open'], true)) x-cloak @endunless x-show="isOpen('{{ $node->public_id }}')" class="ml-3 space-y-0.5 border-l border-gray-200 pl-2 dark:border-gray-700/60">
                @include('components.docs.tree-pages', ['pages' => $node->children, 'tree' => $tree])
            </ul>
        @endif
    </li>
@endforeach
