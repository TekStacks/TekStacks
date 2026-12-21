@php
    $id = $getId();
    $attachments = $hasFileAttachments();
@endphp
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field" label-tag="div">
    <div x-data="crepeField({
            key: @js($getKey()),
            state: $wire.$entangle(@js($getStatePath())),
            statePath: @js($getStatePath()),
            labelledBy: @js($id.'-label'),
            attachments: @js($attachments ? ['types' => $getFileAttachmentsAcceptedFileTypes(), 'maxKb' => $getFileAttachmentsMaxSize()] : null),
        })" wire:ignore class="space-y-2">
        <div class="flex justify-end gap-2">
            @if ($attachments)
                <x-filament::button size="xs" color="gray" icon="heroicon-m-paper-clip" x-show="! source" x-on:click="$refs.files.click()">
                    Attach a file
                </x-filament::button>
            @endif
            <x-filament::button size="xs" color="gray" icon="heroicon-m-code-bracket" x-show="! failed" x-on:click="toggleSource()"
                aria-label="Markdown source" x-bind:aria-pressed="source ? 'true' : 'false'"
                x-bind:class="source && 'ring-2 ring-blue-600 dark:ring-blue-500'">
                Markdown source
            </x-filament::button>
        </div>
        <div x-show="! source" class="ts-crepe rounded-lg bg-white shadow-xs ring-1 ring-gray-950/10 focus-within:ring-2 focus-within:ring-blue-600 dark:bg-white/5 dark:ring-white/20 dark:focus-within:ring-blue-500">
            <div x-ref="host" class="min-h-72">
                <div x-show="! ready" class="px-3 py-2 text-sm text-gray-400 dark:text-gray-500">Loading the editor</div>
            </div>
            @if ($attachments)
                <input type="file" x-ref="files" class="hidden" multiple tabindex="-1" aria-hidden="true"
                    accept="{{ implode(',', $getFileAttachmentsAcceptedFileTypes() ?? []) }}" x-on:change="attach([...$event.target.files]); $event.target.value = ''">
            @endif
            <p x-cloak x-show="status" x-text="status" role="status" aria-live="polite"
                x-bind:class="statusError ? 'text-danger-600 dark:text-danger-400' : 'text-gray-500 dark:text-gray-400'"
                class="border-t border-gray-200 px-3 py-1.5 text-sm dark:border-white/10"></p>
        </div>
        <p x-cloak x-show="failed" x-text="failure" role="alert" class="text-sm text-danger-600 dark:text-danger-400"></p>
        <div x-cloak x-show="source">
            @include('forms.components.markdown-field.editor')
        </div>

        <template x-teleport="body">
            <div x-cloak x-show="records.open" x-bind:role="records.dialog ? 'dialog' : null" x-bind:aria-modal="records.dialog ? 'true' : null"
                aria-labelledby="{{ $id }}-crepe-record-title" x-bind:style="`left: ${records.x}px; top: ${records.y}px`"
                x-on:click.outside="records.open && closeRecords(false)" x-on:keydown.escape.stop="closeRecords(true)"
                class="fixed z-50 w-[min(26rem,calc(100vw-2rem))] rounded-xl bg-white p-3 shadow-xl ring-1 ring-gray-950/10 dark:bg-gray-800 dark:ring-white/10">
                <p id="{{ $id }}-crepe-record-title" class="mb-2 text-sm font-medium text-gray-800 dark:text-gray-100">Link to a record</p>
                <input x-show="records.dialog" type="search" x-ref="recordInput" x-model="records.term" x-on:input.debounce.200ms="searchRecordList()"
                    x-on:keydown="recordKeys($event)" role="combobox" aria-autocomplete="list" aria-controls="{{ $id }}-crepe-record-list"
                    x-bind:aria-expanded="records.results.length > 0" x-bind:aria-activedescendant="records.results.length ? '{{ $id }}-crepe-record-' + records.active : null"
                    placeholder="A page, tag, person, place, file or change" aria-label="Search for a record"
                    class="block w-full rounded-lg border-0 bg-white px-3 py-1.5 text-sm text-gray-950 ring-1 ring-gray-950/10 placeholder:text-gray-400 focus:ring-2 focus:ring-blue-600 dark:bg-white/5 dark:text-white dark:ring-white/20 dark:placeholder:text-gray-500">
                <ul id="{{ $id }}-crepe-record-list" role="listbox" aria-label="Records" class="max-h-72 overflow-y-auto" x-bind:class="records.dialog && 'mt-2'">
                    <template x-for="(r, i) in records.results" :key="r.kind + r.id">
                        <li role="option" x-bind:id="'{{ $id }}-crepe-record-' + i" x-bind:aria-selected="i === records.active"
                            x-on:mousemove="records.active = i" x-on:mousedown.prevent x-on:click="pickRecord(r)"
                            x-effect="i === records.active && $el.scrollIntoView({ block: 'nearest' })"
                            x-bind:class="i === records.active ? 'bg-blue-50 dark:bg-blue-500/15' : ''"
                            class="flex cursor-pointer items-baseline justify-between gap-3 rounded-md px-2.5 py-1.5 text-sm">
                            <span class="min-w-0">
                                <span class="block truncate text-gray-800 dark:text-gray-100" x-text="r.label"></span>
                                <span x-show="r.detail" class="block truncate text-xs text-gray-500 dark:text-gray-400" x-text="r.detail"></span>
                            </span>
                            <span class="shrink-0 text-xs text-gray-500 dark:text-gray-400" x-text="r.kind"></span>
                        </li>
                    </template>
                </ul>
                <p x-show="records.message" x-text="records.message" class="mt-2 px-1 text-sm text-gray-500 dark:text-gray-400"></p>
            </div>
        </template>
    </div>
</x-dynamic-component>
