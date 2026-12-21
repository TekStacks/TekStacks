<div>
<x-docs.layout :folder="$folder">
<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <nav class="text-sm text-gray-600 dark:text-gray-400">
                <a href="{{ route('docs.index') }}" class="hover:underline">Documentation</a>
                @foreach ($ancestors as $ancestor)
                    / <a href="{{ route('docs.folders.show', $ancestor) }}" class="hover:underline">{{ $ancestor->name }}</a>
                @endforeach
            </nav>
            <x-heading :title="$folder->name" class="mb-0">
                <p>A folder groups pages and other folders. Its folders are listed first, then its pages, each A to Z.</p>
            </x-heading>
        </div>
        @can('docs.manage')
            <div class="flex flex-wrap items-center gap-2">
                <x-filament::button tag="a" href="{{ route('docs.create', ['folder' => $folder->public_id]) }}">New page here</x-filament::button>
                {{ $this->newFolderAction }}
                {{ $this->renameAction }}
                {{ $this->moveAction }}
                {{ $this->removeAction }}
            </div>
        @endcan
    </div>

    <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
        @if ($folders->isEmpty() && $pages->isEmpty())
            <p class="text-sm text-gray-600 dark:text-gray-400">This folder is empty.</p>
        @else
            @if ($folders->isNotEmpty())
                <ul class="mb-1 space-y-1">
                    @foreach ($folders as $child)
                        <li wire:key="folder-{{ $child->public_id }}">
                            <a href="{{ route('docs.folders.show', $child) }}" class="inline-flex items-center gap-1.5 font-medium text-gray-800 hover:underline dark:text-gray-100">
                                <x-filament::icon icon="heroicon-o-folder" class="h-4 w-4 shrink-0 text-gray-400" />{{ $child->name }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($pages->isNotEmpty())
                <ul class="space-y-1">
                    @foreach ($pages as $page)
                        <li wire:key="page-{{ $page->public_id }}">
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('docs.show', $page) }}" @class(['font-medium text-gray-800 hover:underline dark:text-gray-100', 'text-gray-500 line-through' => $page->archived_at])>{{ $page->title }}</a>
                                @foreach (app(\App\Docs\PageAdditions::class)->listBadges($page) as $badge)
                                    <span class="rounded bg-blue-100 px-1.5 py-0.5 text-xs text-blue-700 dark:bg-blue-500/20 dark:text-blue-300">{{ $badge->label }}</span>
                                @endforeach
                                {{ ($this->movePageAction)(['page' => $page->public_id]) }}
                                {{ ($this->pinPageAction)(['page' => $page->public_id]) }}
                                {{ ($this->unpinPageAction)(['page' => $page->public_id]) }}
                            </div>
                            @if ($page->children->isNotEmpty())
                                @include('livewire.docs.tree', ['pages' => $page->children, 'depth' => 1])
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        @endif
    </section>

</div>
</x-docs.layout>

    <x-filament-actions::modals />
</div>
