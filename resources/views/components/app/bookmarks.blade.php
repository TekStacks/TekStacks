@php
    $tenancy = app(\App\Tenancy\Tenancy::class);
    $links = \App\Models\Link::active()->with('organization')->orderBy('name')->get(['id', 'public_id', 'organization_id', 'name', 'url', 'category'])
        ->filter(fn ($l) => preg_match('#^https?://#i', $l->url) === 1);
    $starredIds = \App\Models\LinkStar::where('user_id', auth()->id())->pluck('link_id')->all();
    $starred = $links->filter(fn ($l) => in_array($l->id, $starredIds, true));
    $rest = $links->reject(fn ($l) => in_array($l->id, $starredIds, true));
    $category = fn ($l) => $l->category ?: 'Other';
    $groups = collect($starred->isNotEmpty() ? ['Starred' => $starred->values()] : [])
        ->merge($tenancy->viewingAllOrganizations()
            ? $rest->groupBy(fn ($l) => $l->organization?->name ?? 'Every client')->sortKeys()
                ->flatMap(fn ($ofClient, $client) => $ofClient->groupBy($category)->sortKeys()->mapWithKeys(fn ($ls, $c) => [$client.' · '.$c => $ls->values()]))
            : $rest->groupBy($category)->sortKeys()->map->values());
@endphp
@if ($links->isNotEmpty())
    <div class="relative" x-data="{
            open: false, query: '',
            items() { return [...this.$refs.menu.querySelectorAll('a[role=menuitem]')].filter(a => a.offsetParent !== null) },
            move(step) { const items = this.items(); if (! items.length) return; const at = items.indexOf(document.activeElement); items[(at + step + items.length) % items.length].focus() },
            show() { this.open = true; this.$nextTick(() => (this.$refs.filter ?? this.items()[0])?.focus()) },
            close(focusButton = true) { this.open = false; if (focusButton) this.$refs.button.focus() },
            matches(name) { return name.toLowerCase().includes(this.query.trim().toLowerCase()) },
         }"
         x-on:keydown.escape.prevent.stop="if (open) close()" x-on:click.outside="open = false" data-bookmarks>
        <button type="button" x-ref="button" class="inline-flex h-9 items-center gap-1.5 rounded-lg px-2 text-sm font-medium text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700/50"
                aria-haspopup="menu" x-bind:aria-expanded="open.toString()" aria-expanded="false" aria-controls="bookmarks-menu"
                x-on:click="open ? close(false) : show()" x-on:keydown.arrow-down.prevent="show()">
            <x-filament::icon icon="heroicon-o-bookmark" class="h-5 w-5" />
            <span class="max-md:sr-only">Bookmarks</span>
        </button>
        <div id="bookmarks-menu" x-ref="menu" x-show="open" x-cloak x-transition.opacity
             class="fixed inset-x-2 top-16 z-50 max-h-[calc(100dvh-5rem)] overflow-y-auto rounded-xl border border-gray-200 bg-white p-2 text-sm shadow-lg sm:absolute sm:inset-x-auto sm:right-0 sm:top-full sm:mt-2 sm:w-80 dark:border-gray-700/60 dark:bg-gray-800"
             role="menu" aria-label="Bookmarks" x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)">
            @if ($links->count() > 10)
                <label for="bookmarks-filter" class="sr-only">Filter bookmarks</label>
                <input id="bookmarks-filter" x-ref="filter" x-model="query" type="search" placeholder="Filter" autocomplete="off" class="form-input mb-2 w-full py-1.5 text-sm">
            @endif
            @foreach ($groups as $heading => $groupLinks)
                <div x-data="{ names: @js($groupLinks->pluck('name')->all()) }" x-show="names.some(n => matches(n))" class="py-1" role="group" aria-label="{{ $heading }}">
                    <p class="px-2 pb-1 pt-1.5 text-xs font-semibold uppercase text-gray-400 dark:text-gray-500">{{ $heading }}</p>
                    <div class="max-h-48 overflow-y-auto">
                    @foreach ($groupLinks as $link)
                        <a href="{{ $link->url }}" target="_blank" rel="noopener noreferrer" role="menuitem" x-show="matches(@js($link->name))"
                           class="block truncate rounded-lg px-2 py-1.5 text-gray-700 hover:bg-gray-100 focus:bg-gray-100 focus:outline-none dark:text-gray-200 dark:hover:bg-gray-700/50 dark:focus:bg-gray-700/50"
                           x-on:click="close(false)">{{ $link->name }}</a>
                    @endforeach
                    </div>
                </div>
            @endforeach
            <div class="mt-1 border-t border-gray-100 pt-1 dark:border-gray-700/60">
                <a href="{{ route('links.index') }}" role="menuitem" class="block rounded-lg px-2 py-1.5 font-medium text-blue-600 hover:bg-gray-100 focus:bg-gray-100 focus:outline-none dark:text-blue-400 dark:hover:bg-gray-700/50 dark:focus:bg-gray-700/50">All links</a>
            </div>
        </div>
    </div>
@endif
