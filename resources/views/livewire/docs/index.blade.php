<div>
<x-docs.layout :archived="$archived" :q="$q" :scope="$scope" :scoped="$scope !== null">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <x-heading title="Documentation" class="mb-0">
            <p>How things are set up, written down once: firewall and switch notes, how the offices connect, the steps for a new hire. Folders group pages and other folders; a page can still have pages under it.</p>
            <p>Pages are written in a visual editor, with <strong>Markdown source</strong> a click away. Type <code>/</code> for diagrams, tables and checklists. Every save is kept as a revision of the page.</p>
        </x-heading>
        @can('docs.manage')
            @unless (app(\App\Tenancy\Tenancy::class)->viewingAllOrganizations())
                <div class="flex flex-wrap gap-2">
                    {{ $this->newFolderAction }}
                    <x-filament::button tag="a" href="{{ route('docs.create') }}">New page</x-filament::button>
                </div>
            @endunless
        @endcan
    </div>

    @if ($search !== null)
    <section data-doc-results class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
        <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
            <x-heading :level="2" :title="'Search results for “'.trim($q).'”'.($scope !== null ? ' in '.$scope->name : '')" class="mb-0" />
            <a href="{{ route('docs.index') }}" class="text-sm text-blue-600 hover:underline dark:text-blue-400">Clear search</a>
        </div>
        @if ($search['results'] === [])
            <p class="text-sm text-gray-600 dark:text-gray-400">No pages match “{{ trim($q) }}”.{{ $archived ? '' : ' Try Include archived.' }}</p>
        @else
            <ul class="divide-y divide-gray-100 dark:divide-gray-700/60">
                @foreach ($search['results'] as $result)
                    <li wire:key="result-{{ $result->page->public_id }}" class="py-3 first:pt-0 last:pb-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ route('docs.show', $result->page) }}" class="font-medium text-gray-800 hover:underline dark:text-gray-100">{{ $result->page->title }}</a>
                            @if ($result->archived)
                                <x-filament::badge color="gray" size="sm">Archived</x-filament::badge>
                            @endif
                        </div>
                        @if ($result->folder !== null)
                            <p class="mt-0.5 inline-flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400">
                                <x-filament::icon icon="heroicon-o-folder" class="h-3.5 w-3.5 shrink-0" />{{ $result->folder }}
                            </p>
                        @endif
                        @if ((string) $result->snippet !== '')
                            <p class="mt-1 text-sm break-words text-gray-600 dark:text-gray-400 [&_mark]:rounded-sm [&_mark]:bg-yellow-200 [&_mark]:px-0.5 [&_mark]:text-gray-900 dark:[&_mark]:bg-yellow-500/40 dark:[&_mark]:text-gray-100">{{ $result->snippet }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($search['more'])
                <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">Showing the first {{ \App\Docs\Search::LIMIT }} matches. Add words to narrow the search.</p>
            @endif
        @endif
    </section>
    @else
    <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
        @if ($folders->isEmpty() && $pages->isEmpty())
            <p class="text-sm text-gray-600 dark:text-gray-400">No pages yet. Start with an overview of the network, or the steps for setting up a new laptop.</p>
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
            @include('livewire.docs.tree', ['pages' => $pages, 'depth' => 0])
        @endif
    </section>

    <label class="mt-4 inline-flex items-center gap-2 text-sm text-gray-600 dark:text-gray-400">
        <input type="checkbox" wire:model.live="archived" class="form-checkbox"> Show archived pages
    </label>
    @endif
</x-docs.layout>

    <x-filament-actions::modals />
</div>
