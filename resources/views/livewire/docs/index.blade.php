<div>
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <x-heading title="Documentation" class="mb-0">
            <p>How things are set up, written down once: firewall and switch notes, how the offices connect, the steps for a new hire. Each space holds the pages on one topic, such as Network or Onboarding, and opens on its home page.</p>
            <p>Pages are written in a visual editor, with <strong>Markdown source</strong> a click away. Type <code>/</code> for diagrams, tables and checklists. Every save is kept as a revision of the page.</p>
        </x-heading>
        @can('docs.manage')
            <div class="flex flex-wrap items-center gap-2">
                <x-filament::button tag="a" href="{{ route('docs.create') }}">New page</x-filament::button>
                @if ($search === null)
                    {{ $this->createSpaceAction }}
                    {{ $this->reorderSpacesAction }}
                @endif
            </div>
        @endcan
    </div>

    <x-docs.search :q="$q" :archived="$archived" :space="$within" :spaces="$choices" class="mb-6 max-w-md" />

    @if ($search !== null)
    <section data-doc-results class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
        <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
            <x-heading :level="2" :title="'Search results for “'.trim($q).'”'.($within ? ' in '.$within->label() : '')" flush class="min-w-0 wrap-anywhere" />
            <a href="{{ $within ? route('docs.show', $within->homePage) : route('docs.index') }}" class="text-sm text-blue-600 hover:underline dark:text-blue-400">Clear search</a>
        </div>
        @if ($search['results'] === [])
            <p class="text-sm wrap-anywhere text-gray-600 dark:text-gray-400">No pages {{ $within ? 'in '.$within->label().' ' : '' }}match “{{ trim($q) }}”.{{ $archived ? '' : ' Try Include archived.' }}</p>
            @if ($within && $choices->count() > 1)
                <a href="{{ route('docs.index', ['q' => trim($q), ...($archived ? ['archived' => 1] : [])]) }}" class="mt-2 inline-block text-sm text-blue-600 hover:underline dark:text-blue-400">Search every space</a>
            @endif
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
                        <p class="mt-0.5 flex items-start gap-1 text-xs text-gray-500 dark:text-gray-400">
                            <x-filament::icon icon="heroicon-o-book-open" class="mt-px h-3.5 w-3.5 shrink-0" /><span class="min-w-0 wrap-anywhere">{{ $result->place }}</span>
                        </p>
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
    {{-- Archiving or restoring removes the row holding the focused button, so focus moves to the space now in its place. --}}
    <section aria-label="Spaces" tabindex="-1" class="focus:outline-none" x-data="spaceList" x-on:click="remember($event)" x-on:spaces-changed.window="changed()">
    @if ($spaces->isEmpty())
    <div class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
        <p class="text-sm text-gray-600 dark:text-gray-400">{{ $hasArchived ? 'Every space is archived.' : 'No pages yet. Start with an overview of the network, or the steps for setting up a new laptop.' }}</p>
    </div>
    @else
    <ul class="grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($spaces as $space)
            <li wire:key="space-{{ $space->public_id }}" class="relative flex min-w-0 flex-col rounded-xl bg-white p-5 shadow-xs hover:ring-1 hover:ring-gray-300 dark:bg-gray-800 dark:hover:ring-gray-600">
                <div class="flex grow items-start gap-2">
                    <div class="min-w-0 grow">
                        {{-- The link covers the whole card, under its buttons. --}}
                        <a href="{{ route('docs.show', $space->homePage) }}" aria-label="{{ $space->label() }}" class="flex items-start gap-2 text-gray-800 after:absolute after:inset-0 after:rounded-xl hover:underline focus-visible:outline-none focus-visible:after:ring-2 focus-visible:after:ring-blue-500 dark:text-gray-100">
                            <x-filament::icon icon="heroicon-o-book-open" class="mt-1 h-5 w-5 shrink-0 text-gray-400" />
                            <x-heading :level="2" :title="$space->name" flush class="min-w-0 wrap-anywhere" />
                        </a>
                        @if (filled($space->description))
                            <p class="mt-1 text-sm wrap-anywhere text-gray-600 dark:text-gray-400">{{ $space->description }}</p>
                        @endif
                        @if ($owner = $space->readFrom())
                            <p class="mt-1 flex items-start gap-1 text-xs text-gray-500 dark:text-gray-400">
                                <x-filament::icon icon="heroicon-o-building-office" class="mt-px h-3.5 w-3.5 shrink-0" /><span class="min-w-0 wrap-anywhere">From {{ $owner->name }}</span>
                            </p>
                        @endif
                    </div>
                    {{-- The card may move in the list, which drops focus: it goes back to the star, in view for someone on a keyboard. --}}
                    <div class="relative z-10 shrink-0" x-data="{ keyboard: false }" x-on:click="keyboard = $event.detail === 0"
                         x-on:space-starred.window="$event.detail.space === @js($space->public_id) && setTimeout(() => document.activeElement === document.body && $el.querySelector('button').focus({ preventScroll: ! keyboard }), 100)">
                        {{ ($this->starSpaceAction)(['space' => $space->public_id, 'starred' => ! $space->starred])->label(($space->starred ? 'Unstar ' : 'Star ').$space->label()) }}
                    </div>
                </div>
                <div class="mt-4 flex items-center justify-between gap-4">
                    <p class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-gray-500 dark:text-gray-400">
                        <span>{{ $space->pages_count }} {{ \Illuminate\Support\Str::plural('page', $space->pages_count) }}</span>
                        <span>Updated {{ $space->pages_max_updated_at->local()->toFormattedDateString() }}</span>
                    </p>
                    @if ($owner === null && auth()->user()->can('docs.manage'))
                        <div class="relative z-10 flex shrink-0 items-center gap-3">
                            {{ ($this->editSpaceAction)(['space' => $space->public_id])->label('Edit '.$space->name) }}
                            {{ ($this->archiveSpaceAction)(['space' => $space->public_id])->label('Archive '.$space->name) }}
                        </div>
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
    @endif

    @if ($hasArchived)
    <label class="mt-6 inline-flex items-center gap-2 text-sm text-gray-600 dark:text-gray-400">
        <input type="checkbox" wire:model.live="archived" class="form-checkbox"> Show archived spaces
    </label>
    @endif

    @if ($archivedSpaces->isNotEmpty())
    <div class="mt-4 rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
        <x-heading :level="2" title="Archived spaces" />
        <ul class="divide-y divide-gray-100 dark:divide-gray-700/60">
            @foreach ($archivedSpaces as $space)
                <li wire:key="archived-{{ $space->public_id }}" class="flex items-center justify-between gap-4 py-3 first:pt-0 last:pb-0">
                    <div class="min-w-0">
                        <a href="{{ route('docs.show', ['page' => $space->homePage, 'archived' => 1]) }}" class="font-medium wrap-anywhere text-gray-800 hover:underline dark:text-gray-100">{{ $space->name }}</a>
                        <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">{{ $space->pages_count }} {{ \Illuminate\Support\Str::plural('page', $space->pages_count) }}, archived {{ $space->archived_at->local()->toFormattedDateString() }}</p>
                    </div>
                    <div class="shrink-0">{{ ($this->restoreSpaceAction)(['space' => $space->public_id])->extraAttributes(['aria-label' => 'Restore '.$space->name]) }}</div>
                </li>
            @endforeach
        </ul>
    </div>
    @endif
    </section>
    @endif

    <x-filament-actions::modals />
</div>
