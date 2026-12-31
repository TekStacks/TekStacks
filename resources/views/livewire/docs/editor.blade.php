<div x-data="{
    editing: true,
    previewing: false,
    turning: false,
    // One side turns away, then the other turns in, so the two never share the space.
    open() {
        this.turning = true;
        $wire.preview().then(() => {
            this.editing = false;
            setTimeout(() => {
                this.previewing = true;
                this.turning = false;
                // Diagrams measure their text, so they are drawn once the preview has finished turning in.
                setTimeout(() => window.dispatchEvent(new CustomEvent('render-diagrams')), 320);
            }, 200);
        });
    },
    close() {
        this.turning = true;
        this.previewing = false;
        setTimeout(() => {
            this.editing = true;
            this.turning = false;
            // The editor measured itself while hidden; once the form is back it measures its lines afresh.
            setTimeout(() => window.dispatchEvent(new CustomEvent('markdown-field-measure')), 320);
        }, 200);
    },
}">
<x-docs.layout :page="$page" :space="$space">
<div x-data="docDraft(@js($this->draftConfig()))" x-on:doc-draft-saved.window="forget()">
    <div class="mb-6 flex items-start justify-between gap-4">
        <x-heading :title="$page ? 'Edit '.$page->title : 'New page'" class="mb-0!">Write in the visual editor, with <strong>Markdown source</strong> a click away, and preview the page as it will show. Unsaved changes are kept in this browser until you save.</x-heading>
        <a href="{{ $page ? route('docs.show', $page) : route('docs.index') }}" x-on:click="forget()" class="text-sm text-gray-600 hover:underline dark:text-gray-400">Cancel</a>
    </div>

    {{-- An existing page saved since the draft began is never restored over: the draft can only be compared side by
         side or discarded. --}}
    <div x-cloak x-show="draft && ! stale" class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900 dark:border-blue-500/30 dark:bg-blue-500/10 dark:text-blue-100" role="status">
        @if ($page)
            <span>You have unsaved changes to this page from <span x-text="when"></span>.</span>
        @else
            <span>You have an unsaved page from <span x-text="when"></span><span x-show="draft && draft.title">: <strong x-text="draft ? draft.title : ''"></strong></span>.</span>
        @endif
        <span class="flex gap-2">
            <x-filament::button size="sm" x-on:click="restore()">Restore</x-filament::button>
            <x-filament::button size="sm" color="danger" outlined x-on:click="discard()">Discard</x-filament::button>
        </span>
    </div>
    @if ($page)
        <div x-cloak x-show="draft && stale" class="mb-6 space-y-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-100" role="alert">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <span>You have unsaved changes to this page from <span x-text="when"></span>, but the page was saved since{{ $page->updatedBy ? ', by '.$page->updatedBy->name : '' }}, {{ $page->updated_at->local()->format('M j, Y g:i A') }}. Your changes were not put back, so nothing newer is lost.</span>
                <span class="flex gap-2">
                    <x-filament::button size="sm" color="gray" x-show="! comparing" x-on:click="compare()">Compare side by side</x-filament::button>
                    <x-filament::button size="sm" color="gray" x-cloak x-show="comparing" x-on:click="comparing = null">Close comparison</x-filament::button>
                    <x-filament::button size="sm" color="danger" outlined x-on:click="discard()">Discard my changes</x-filament::button>
                </span>
            </div>
            <template x-if="comparing">
                <div class="space-y-2">
                    <p x-show="comparing.same && ! comparing.titles.differ">The text is the same in both.</p>
                    <div class="grid gap-3 lg:grid-cols-2">
                        @foreach (['draft' => 'Your unsaved changes', 'saved' => 'Saved now'] as $side => $label)
                            <section class="min-w-0 rounded-lg bg-white ring-1 ring-gray-950/10 dark:bg-gray-900 dark:ring-white/10" aria-label="{{ $label }}">
                                <header class="flex items-center justify-between gap-2 border-b border-gray-200 px-3 py-2 dark:border-gray-700">
                                    <span class="font-semibold text-gray-800 dark:text-gray-100">{{ $label }}</span>
                                    @if ($side === 'draft')
                                        <x-filament::button size="xs" color="gray" x-on:click="copyDraft()"><span x-text="copied ? 'Copied' : 'Copy text'"></span></x-filament::button>
                                    @endif
                                </header>
                                <p class="border-b border-gray-200 px-3 py-2 font-medium text-gray-800 dark:border-gray-700 dark:text-gray-100"
                                   x-bind:class="comparing.titles.differ && '{{ $side === 'draft' ? 'bg-green-100 dark:bg-green-500/20' : 'bg-red-100 dark:bg-red-500/20' }}'" x-text="comparing.titles.{{ $side }}"></p>
                                <pre class="max-h-[60vh] overflow-auto whitespace-pre-wrap break-words px-3 py-2 font-mono text-xs leading-relaxed text-gray-800 dark:text-gray-200"><template x-for="(part, i) in comparing.{{ $side }}" :key="i"><span x-bind:class="part.changed && '{{ $side === 'draft' ? 'bg-green-100 dark:bg-green-500/20' : 'bg-red-100 dark:bg-red-500/20' }}'" x-text="part.text"></span></template></pre>
                            </section>
                        @endforeach
                    </div>
                    <p class="text-xs">Lines that differ are marked. To keep some of your changes, copy them into the page below, then discard the draft.</p>
                </div>
            </template>
        </div>
    @endif

    <form wire:submit="save" class="space-y-6 perspective-[1600px]">
        {{-- The form fades rather than turns: the editor measures its lines on screen, and turned edge on it would
             wrap every one. --}}
        <div x-show="editing"
            x-transition:enter="transition duration-300 ease-out motion-reduce:transition-none" x-transition:enter-start="opacity-0 translate-y-3 blur-sm" x-transition:enter-end="opacity-100 translate-y-0 blur-none"
            x-transition:leave="transition duration-200 ease-in motion-reduce:transition-none" x-transition:leave-start="opacity-100 translate-y-0 blur-none" x-transition:leave-end="opacity-0 translate-y-3 blur-sm">
            {{ $this->form }}
        </div>
        <section x-cloak x-show="previewing" aria-label="Preview" class="space-y-4"
            x-transition:enter="transition duration-300 ease-out motion-reduce:transition-none" x-transition:enter-start="opacity-0 -rotate-y-90" x-transition:enter-end="opacity-100 rotate-y-0"
            x-transition:leave="transition duration-200 ease-in motion-reduce:transition-none" x-transition:leave-start="opacity-100 rotate-y-0" x-transition:leave-end="opacity-0 -rotate-y-90">
            <div>
                <p class="text-sm text-gray-600 dark:text-gray-400">{{ implode(' / ', ['Documentation', ...$previewPath]) }}</p>
                <h2 class="mt-1 text-2xl md:text-3xl text-gray-800 dark:text-gray-100 font-bold">{{ $previewTitle !== '' ? $previewTitle : 'Untitled' }}</h2>
            </div>
            <article class="prose min-h-48 max-w-none rounded-xl bg-white p-6 shadow-xs ring-1 ring-gray-950/10 dark:prose-invert dark:bg-gray-800 dark:ring-white/10">
                @if (trim(strip_tags($previewHtml)) === '' && ! str_contains($previewHtml, '<img'))
                    <p class="text-gray-500">Nothing to preview yet.</p>
                @else
                    {!! $previewHtml !!}
                @endif
            </article>
        </section>
        <div class="flex justify-end gap-3">
            <x-filament::button color="gray" x-show="! previewing" x-bind:disabled="turning" x-on:click="open()">Preview</x-filament::button>
            <x-filament::button color="gray" x-cloak x-show="previewing" x-bind:disabled="turning" x-on:click="close()">Close preview</x-filament::button>
            <x-filament::button wire:loading.attr="disabled" type="submit">Save</x-filament::button>
        </div>
    </form>
</div>
</x-docs.layout>
<x-filament-actions::modals />
</div>
