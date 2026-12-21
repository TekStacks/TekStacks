@php
    $id = $getId();
    $statePath = $getStatePath();
    $attachments = $hasFileAttachments();
    $tool = 'inline-flex size-8 shrink-0 items-center justify-center rounded-lg text-gray-500 outline-none transition hover:bg-gray-100 hover:text-gray-700 focus-visible:ring-2 focus-visible:ring-blue-600 disabled:opacity-50 dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-gray-200 dark:focus-visible:ring-blue-500';
    $divider = 'mx-1 h-5 w-px shrink-0 bg-gray-200 dark:bg-white/10';
    $menu = 'z-50 min-w-44 rounded-lg bg-white p-1 text-sm shadow-lg ring-1 ring-gray-950/10 dark:bg-gray-800 dark:ring-white/10';
    $item = 'flex w-full items-center justify-between gap-6 whitespace-nowrap rounded-md px-2.5 py-1.5 text-left text-gray-700 outline-none hover:bg-gray-100 focus-visible:bg-gray-100 dark:text-gray-200 dark:hover:bg-white/10 dark:focus-visible:bg-white/10';
    $kbd = 'text-xs text-gray-400 dark:text-gray-500';
    $markdownGuide = 'https://www.markdownguide.org/basic-syntax/';
    $mermaidGuide = 'https://mermaid.js.org/intro/syntax-reference.html';
    $tools = [
        ['bold', 'Bold', 'heroicon-m-bold', 'Ctrl B'],
        ['italic', 'Italic', 'heroicon-m-italic', 'Ctrl I'],
        ['strike', 'Strikethrough', 'heroicon-m-strikethrough', null],
        ['link', 'Link', 'heroicon-m-link', 'Ctrl K'],
        '|',
        ['heading', 'Heading', 'heroicon-m-h1', null],
        '|',
        ['quote', 'Quote', 'heroicon-m-chat-bubble-bottom-center-text', null],
        ['code', 'Code block', 'heroicon-m-code-bracket', null],
        ['bullets', 'Bulleted list', 'heroicon-m-list-bullet', null],
        ['numbers', 'Numbered list', 'heroicon-m-numbered-list', null],
        ['checklist', 'Checklist', 'heroicon-m-clipboard-document-check', null],
        '|',
        ['table', 'Table', 'heroicon-m-table-cells', null],
        'diagram',
        ['record', 'Link to a record', 'heroicon-m-document-magnifying-glass', 'Ctrl Shift K'],
        ...($attachments ? [['attach', 'Attach a file', 'heroicon-m-paper-clip', null]] : []),
        '|',
        ['undo', 'Undo', 'heroicon-m-arrow-uturn-left', 'Ctrl Z'],
        ['redo', 'Redo', 'heroicon-m-arrow-uturn-right', 'Ctrl Y'],
        'help',
    ];
@endphp
<div
    x-data="markdownField({
        state: $wire.$entangle(@js($statePath)),
        key: @js($getKey()),
        statePath: @js($statePath),
        labelledBy: @js($id.'-label'),
        placeholder: @js($getPlaceholder()),
        attachments: @js($attachments ? ['types' => $getFileAttachmentsAcceptedFileTypes(), 'maxKb' => $getFileAttachmentsMaxSize()] : null),
    })"
    x-on:markdown-field-measure.window="measure()"
    x-on:keydown.escape="closeMenus(true)"
    wire:ignore
    id="{{ $id }}"
    class="ts-md rounded-lg bg-white shadow-xs ring-1 ring-gray-950/10 focus-within:ring-2 focus-within:ring-blue-600 dark:bg-white/5 dark:ring-white/20 dark:focus-within:ring-blue-500"
>
    <div role="toolbar" aria-label="Formatting" aria-controls="{{ $id }}-editor" x-on:keydown="toolbarKeys($event)"
        class="flex flex-wrap items-center gap-0.5 rounded-t-lg border-b border-gray-200 px-1.5 py-1 dark:border-white/10">
        @foreach ($tools as $t)
            @if ($t === '|')
                <span class="{{ $divider }}" aria-hidden="true"></span>
            @elseif ($t === 'diagram')
                <div class="relative" x-on:click.outside="diagramOpen = false">
                    <button type="button" class="{{ $tool }}" data-tool title="Diagram" aria-label="Insert a diagram" aria-haspopup="menu"
                        x-bind:aria-expanded="diagramOpen" tabindex="-1" x-on:click="toggleDiagram()">
                        <x-filament::icon icon="heroicon-m-rectangle-group" class="size-5" />
                    </button>
                    <div x-cloak x-show="diagramOpen" x-ref="diagramMenu" role="menu" aria-label="Diagram" x-on:keydown="menuKeys($event, $refs.diagramMenu)"
                        class="{{ $menu }} absolute left-0 top-full mt-1">
                        <template x-for="d in diagrams" :key="d.label">
                            <button type="button" role="menuitem" tabindex="-1" class="{{ $item }}" x-on:click="insertDiagram(d.label)" x-text="d.label"></button>
                        </template>
                        <div role="separator" class="my-1 h-px bg-gray-200 dark:bg-white/10"></div>
                        <a role="menuitem" tabindex="-1" class="{{ $item }}" href="{{ $mermaidGuide }}" target="_blank" rel="noopener" x-on:click="diagramOpen = false">
                            Mermaid diagram reference <x-filament::icon icon="heroicon-m-arrow-top-right-on-square" class="size-4 text-gray-400" />
                        </a>
                    </div>
                </div>
            @elseif ($t === 'help')
                <div class="relative ms-auto" x-on:click.outside="helpOpen = false">
                    <button type="button" class="{{ $tool }}" data-tool title="Formatting help" aria-label="Formatting help" aria-haspopup="menu"
                        x-bind:aria-expanded="helpOpen" tabindex="-1" x-ref="helpButton" x-on:click="toggleHelp()">
                        <x-filament::icon icon="heroicon-m-question-mark-circle" class="size-5" />
                    </button>
                    <div x-cloak x-show="helpOpen" x-ref="helpMenu" role="menu" aria-label="Formatting help" x-on:keydown="menuKeys($event, $refs.helpMenu)"
                        class="{{ $menu }} absolute right-0 top-full mt-1">
                        <a role="menuitem" tabindex="-1" class="{{ $item }}" href="{{ $markdownGuide }}" target="_blank" rel="noopener" x-on:click="helpOpen = false">
                            Markdown guide <x-filament::icon icon="heroicon-m-arrow-top-right-on-square" class="size-4 text-gray-400" />
                        </a>
                        <a role="menuitem" tabindex="-1" class="{{ $item }}" href="{{ $mermaidGuide }}" target="_blank" rel="noopener" x-on:click="helpOpen = false">
                            Mermaid diagrams <x-filament::icon icon="heroicon-m-arrow-top-right-on-square" class="size-4 text-gray-400" />
                        </a>
                    </div>
                </div>
            @else
                <button type="button" class="{{ $tool }}" data-tool tabindex="-1" x-on:click="run(@js($t[0]))"
                    title="{{ $t[1] }}{{ $t[3] ? ' ('.$t[3].')' : '' }}" aria-label="{{ $t[1] }}" @if ($t[3]) aria-keyshortcuts="{{ str_replace(' ', '+', $t[3]) }}" @endif>
                    <x-filament::icon :icon="$t[2]" class="size-5" />
                </button>
            @endif
        @endforeach
    </div>

    <div id="{{ $id }}-editor" x-ref="host" class="ts-md-host min-h-72">
        <div x-show="! ready" class="px-3 py-2 text-sm text-gray-400 dark:text-gray-500">Loading the editor</div>
    </div>

    @if ($attachments)
        <input type="file" x-ref="files" class="hidden" multiple tabindex="-1" aria-hidden="true"
            accept="{{ implode(',', $getFileAttachmentsAcceptedFileTypes() ?? []) }}" x-on:change="uploadAll([...$event.target.files]); $event.target.value = ''">
    @endif

    <p x-cloak x-show="status" x-text="status" role="status" aria-live="polite"
        x-bind:class="statusError ? 'text-danger-600 dark:text-danger-400' : 'text-gray-500 dark:text-gray-400'"
        class="border-t border-gray-200 px-3 py-1.5 text-sm dark:border-white/10"></p>

    <template x-teleport="body">
        <div>
            {{-- Shift right click leaves the browser's own menu, with its spelling suggestions. --}}
            <div x-cloak x-show="context.open" x-ref="contextMenu" role="menu" aria-label="Editor" class="{{ $menu }} fixed"
                x-bind:style="`left: ${context.x}px; top: ${context.y}px`" x-on:click.outside="context.open = false"
                x-on:keydown="menuKeys($event, $refs.contextMenu)" x-on:keydown.escape.stop="closeMenus(true)">
                <button type="button" role="menuitem" tabindex="-1" class="{{ $item }}" x-on:click="menu('cut')">Cut <span class="{{ $kbd }}">Ctrl X</span></button>
                <button type="button" role="menuitem" tabindex="-1" class="{{ $item }}" x-on:click="menu('copy')">Copy <span class="{{ $kbd }}">Ctrl C</span></button>
                <button type="button" role="menuitem" tabindex="-1" class="{{ $item }}" x-on:click="menu('paste')">Paste <span class="{{ $kbd }}">Ctrl V</span></button>
                <button type="button" role="menuitem" tabindex="-1" class="{{ $item }}" x-on:click="menu('pastePlain')">Paste as plain text</button>
                <div role="separator" class="my-1 h-px bg-gray-200 dark:bg-white/10"></div>
                <button type="button" role="menuitem" tabindex="-1" class="{{ $item }}" x-on:click="menu('bold')">Bold <span class="{{ $kbd }}">Ctrl B</span></button>
                <button type="button" role="menuitem" tabindex="-1" class="{{ $item }}" x-on:click="menu('italic')">Italic <span class="{{ $kbd }}">Ctrl I</span></button>
                <button type="button" role="menuitem" tabindex="-1" class="{{ $item }}" x-on:click="menu('link')">Link <span class="{{ $kbd }}">Ctrl K</span></button>
                <button type="button" role="menuitem" tabindex="-1" class="{{ $item }}" x-on:click="menu('record')">Link to a record <span class="{{ $kbd }}">Ctrl Shift K</span></button>
                <div role="separator" class="my-1 h-px bg-gray-200 dark:bg-white/10"></div>
                <div class="relative" x-on:mouseleave="context.diagrams = false">
                    <button type="button" role="menuitem" tabindex="-1" class="{{ $item }}" aria-haspopup="menu" x-bind:aria-expanded="context.diagrams"
                        x-on:mouseenter="context.diagrams = true" x-on:click="openContextDiagrams()" x-on:keydown.arrow-right.stop.prevent="openContextDiagrams()">
                        Insert diagram <x-filament::icon icon="heroicon-m-chevron-right" class="size-4 text-gray-400" />
                    </button>
                    <div x-cloak x-show="context.diagrams" x-ref="contextDiagrams" role="menu" aria-label="Insert diagram"
                        x-bind:class="context.flip ? 'right-full mr-1' : 'left-full ml-1'" class="{{ $menu }} absolute top-0"
                        x-on:keydown="menuKeys($event, $refs.contextDiagrams)" x-on:keydown.arrow-left.stop.prevent="closeContextDiagrams()">
                        <template x-for="d in diagrams" :key="d.label">
                            <button type="button" role="menuitem" tabindex="-1" class="{{ $item }}" x-on:click="closeMenus(); insertDiagram(d.label)" x-text="d.label"></button>
                        </template>
                    </div>
                </div>
                <button type="button" role="menuitem" tabindex="-1" class="{{ $item }}" x-on:click="menu('table')">Insert table</button>
                <button type="button" role="menuitem" tabindex="-1" class="{{ $item }}" x-on:click="menu('checklist')">Insert checklist</button>
                <div role="separator" class="my-1 h-px bg-gray-200 dark:bg-white/10"></div>
                <button type="button" role="menuitem" tabindex="-1" class="{{ $item }}" x-on:click="menu('help')">Formatting help</button>
            </div>

            <div x-cloak x-show="dialog.open" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-record-title"
                x-bind:style="`left: ${dialog.x}px; top: ${dialog.y}px`" x-on:click.outside="dialog.open && closeDialog(false)"
                x-on:keydown.escape.stop="closeDialog(true)"
                class="fixed z-50 w-[min(26rem,calc(100vw-2rem))] rounded-xl bg-white p-3 shadow-xl ring-1 ring-gray-950/10 dark:bg-gray-800 dark:ring-white/10">
                <p id="{{ $id }}-record-title" class="mb-2 text-sm font-medium text-gray-800 dark:text-gray-100">Link to a record</p>
                <input type="search" x-ref="dialogInput" x-model="dialog.term" x-on:input.debounce.200ms="searchDialog()"
                    x-on:keydown="dialogKeys($event)" role="combobox" aria-autocomplete="list" aria-controls="{{ $id }}-record-list"
                    x-bind:aria-expanded="dialog.results.length > 0" x-bind:aria-activedescendant="dialog.results.length ? '{{ $id }}-record-' + dialog.active : null"
                    placeholder="A page, tag, person, place, file or change" aria-label="Search for a record"
                    class="block w-full rounded-lg border-0 bg-white px-3 py-1.5 text-sm text-gray-950 ring-1 ring-gray-950/10 placeholder:text-gray-400 focus:ring-2 focus:ring-blue-600 dark:bg-white/5 dark:text-white dark:ring-white/20 dark:placeholder:text-gray-500">
                <ul id="{{ $id }}-record-list" role="listbox" aria-label="Records" class="mt-2 max-h-72 overflow-y-auto">
                    <template x-for="(r, i) in dialog.results" :key="r.kind + r.id">
                        <li role="option" x-bind:id="'{{ $id }}-record-' + i" x-bind:aria-selected="i === dialog.active"
                            x-on:mousemove="dialog.active = i" x-on:mousedown.prevent x-on:click="pick(r)"
                            x-bind:class="i === dialog.active ? 'bg-blue-50 dark:bg-blue-500/15' : ''"
                            class="flex cursor-pointer items-baseline justify-between gap-3 rounded-md px-2.5 py-1.5 text-sm">
                            <span class="min-w-0">
                                <span class="block truncate text-gray-800 dark:text-gray-100" x-text="r.label"></span>
                                <span x-show="r.detail" class="block truncate text-xs text-gray-500 dark:text-gray-400" x-text="r.detail"></span>
                            </span>
                            <span class="shrink-0 text-xs text-gray-500 dark:text-gray-400" x-text="r.kind"></span>
                        </li>
                    </template>
                </ul>
                <p x-show="dialog.message" x-text="dialog.message" class="mt-2 px-1 text-sm text-gray-500 dark:text-gray-400"></p>
            </div>
        </div>
    </template>
</div>
