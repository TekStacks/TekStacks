@foreach ($folders as $node)
    <li data-folder="{{ $node->public_id }}"@if (in_array($node->public_id, $tree['open'], true)) data-open @endif wire:key="tree-folder-{{ $node->public_id }}">
        <div class="flex items-center gap-0.5">
            <button type="button" x-on:click="toggle('{{ $node->public_id }}')" x-bind:aria-expanded="isOpen('{{ $node->public_id }}').toString()" aria-expanded="false"
                    class="shrink-0 rounded p-1 text-gray-400 hover:bg-gray-100 hover:text-gray-600 dark:hover:bg-gray-700/50 dark:hover:text-gray-200">
                <x-filament::icon icon="heroicon-m-chevron-right" class="h-4 w-4 transition-transform" x-bind:class="isOpen('{{ $node->public_id }}') && 'rotate-90'" />
                <span class="sr-only">Show or hide {{ $node->name }}</span>
            </button>
            <a href="{{ route('docs.folders.show', $node) }}"@if ($node->public_id === $tree['folder']) aria-current="page"@endif @class([
                'flex min-w-0 flex-1 items-center gap-1.5 rounded px-1.5 py-1 hover:bg-gray-100 dark:hover:bg-gray-700/50',
                'bg-blue-50 font-medium text-blue-700 dark:bg-blue-500/15 dark:text-blue-300' => $node->public_id === $tree['folder'],
                'text-gray-700 dark:text-gray-200' => $node->public_id !== $tree['folder'],
            ])>
                <x-filament::icon icon="heroicon-o-folder" class="h-4 w-4 shrink-0 text-gray-400" /><span class="truncate">{{ $node->name }}</span>
            </a>
        </div>
        @if ($node->folders->isNotEmpty() || $node->pages->isNotEmpty())
            <ul @unless (in_array($node->public_id, $tree['open'], true)) x-cloak @endunless x-show="isOpen('{{ $node->public_id }}')" class="ml-3 space-y-0.5 border-l border-gray-200 pl-2 dark:border-gray-700/60">
                @include('components.docs.tree-folders', ['folders' => $node->folders, 'tree' => $tree])
                @include('components.docs.tree-pages', ['pages' => $node->pages, 'tree' => $tree])
            </ul>
        @endif
    </li>
@endforeach
