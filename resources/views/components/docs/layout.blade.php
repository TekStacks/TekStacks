@props(['page' => null, 'folder' => null, 'archived' => false, 'q' => '', 'scope' => null, 'scoped' => false])
<div x-data="{ treeOpen: false }" x-on:keydown.escape.window="treeOpen = false" class="lg:flex lg:items-start lg:gap-6">
    <div class="mb-4 lg:hidden">
        <div class="flex items-start gap-2">
            <x-filament::button color="gray" x-on:click="treeOpen = true" aria-controls="docs-tree" x-bind:aria-expanded="treeOpen.toString()" aria-expanded="false">Folders</x-filament::button>
            <x-docs.search :q="$q" :archived="$archived" :scope="$scope ?? $folder" :scoped="$scoped" id="docs-search-phone" class="min-w-0 flex-1" />
        </div>
    </div>
    <div x-cloak x-show="treeOpen" x-transition.opacity x-on:click="treeOpen = false" class="fixed inset-0 z-40 bg-gray-900/30 lg:hidden" aria-hidden="true"></div>
    <aside id="docs-tree" x-bind:class="{ 'max-lg:-translate-x-full max-lg:invisible': ! treeOpen }"
           class="max-lg:-translate-x-full max-lg:invisible max-lg:fixed max-lg:inset-y-0 max-lg:left-0 max-lg:z-50 max-lg:w-72 max-lg:max-w-[85vw] max-lg:shadow-lg max-lg:transition-[translate,visibility] max-lg:duration-200
                  overflow-y-auto bg-white p-3 dark:bg-gray-800 lg:sticky lg:top-20 lg:max-h-[calc(100dvh-7rem)] lg:w-64 lg:shrink-0 lg:rounded-xl lg:shadow-xs xl:w-72">
        <div class="mb-2 flex items-center justify-between lg:hidden">
            <span class="px-2 font-semibold text-gray-800 dark:text-gray-100">Folders</span>
            <x-filament::icon-button icon="heroicon-o-x-mark" color="gray" label="Close folders" x-on:click="treeOpen = false" />
        </div>
        <x-docs.search :q="$q" :archived="$archived" :scope="$scope ?? $folder" :scoped="$scoped" class="mb-3 max-lg:hidden" />
        <x-docs.tree :page="$page" :folder="$folder" :archived="$archived" />
    </aside>
    <div data-doc-pane class="min-w-0 flex-1">
        {{ $slot }}
    </div>
</div>
