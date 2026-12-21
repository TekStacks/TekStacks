import { Annotation, EditorState, StateEffect, StateField } from '@codemirror/state';
import {
    Decoration,
    EditorView,
    MatchDecorator,
    ViewPlugin,
    drawSelection,
    dropCursor,
    keymap,
    placeholder as placeholderText,
    tooltips,
} from '@codemirror/view';
import { defaultKeymap, history, historyKeymap, redo, undo } from '@codemirror/commands';
import { indentOnInput, syntaxHighlighting, syntaxTree } from '@codemirror/language';
import { markdown, markdownLanguage } from '@codemirror/lang-markdown';
import { languages } from '@codemirror/language-data';
import { autocompletion, closeCompletion, completionKeymap, startCompletion } from '@codemirror/autocomplete';
import { highlightSelectionMatches, search, searchKeymap } from '@codemirror/search';
import { tagHighlighter, tags as t } from '@lezer/highlight';
import { COMMANDS, DIAGRAMS, indentList, insertBlock, insertDiagram, insertReference, insertText, link } from './commands';

const External = Annotation.define();

const highlighter = tagHighlighter([
    { tag: t.heading1, class: 'tok-h1' },
    { tag: t.heading2, class: 'tok-h2' },
    { tag: t.heading3, class: 'tok-h3' },
    { tag: [t.heading4, t.heading5, t.heading6], class: 'tok-h4' },
    { tag: t.strong, class: 'tok-strong' },
    { tag: t.emphasis, class: 'tok-em' },
    { tag: t.strikethrough, class: 'tok-strike' },
    { tag: [t.link, t.url], class: 'tok-link' },
    { tag: t.monospace, class: 'tok-mono' },
    { tag: [t.processingInstruction, t.contentSeparator, t.labelName], class: 'tok-mark' },
    { tag: t.quote, class: 'tok-quote' },
    { tag: [t.keyword, t.operatorKeyword, t.controlKeyword], class: 'tok-keyword' },
    { tag: [t.string, t.special(t.string), t.regexp], class: 'tok-string' },
    { tag: [t.comment, t.meta], class: 'tok-comment' },
    { tag: [t.number, t.bool, t.atom], class: 'tok-number' },
    { tag: [t.variableName, t.propertyName, t.attributeName], class: 'tok-name' },
    { tag: [t.typeName, t.className, t.tagName], class: 'tok-type' },
]);

const CODE = new Set(['FencedCode', 'CodeBlock', 'InlineCode', 'CodeText']);

function inCode(state, pos) {
    for (let node = syntaxTree(state).resolveInner(pos, 1); node; node = node.parent) {
        if (CODE.has(node.name)) return true;
    }

    return false;
}

// Not inside code, where Mermaid uses [[ ]] for a shape.
const references = ViewPlugin.fromClass(class {
    constructor(view) {
        this.matcher = new MatchDecorator({
            regexp: /\[\[[^[\]\n]{1,120}\]\]/g,
            decorate: (add, from, to, match, view) => inCode(view.state, from) || add(from, to, Decoration.mark({ class: 'tok-ref' })),
        });
        this.decorations = this.matcher.createDeco(view);
    }

    update(update) {
        this.decorations = update.docChanged || update.viewportChanged || syntaxTree(update.startState) !== syntaxTree(update.state)
            ? this.matcher.createDeco(update.view)
            : this.matcher.updateDeco(update, this.decorations);
    }
}, { decorations: (plugin) => plugin.decorations });

const codeLines = ViewPlugin.fromClass(class {
    constructor(view) {
        this.decorations = this.build(view);
    }

    update(update) {
        if (update.docChanged || update.viewportChanged || syntaxTree(update.startState) !== syntaxTree(update.state)) {
            this.decorations = this.build(update.view);
        }
    }

    build(view) {
        const line = Decoration.line({ class: 'cm-code-line' });
        const ranges = [];
        for (const { from, to } of view.visibleRanges) {
            syntaxTree(view.state).iterate({
                from,
                to,
                enter: (node) => {
                    if (node.name !== 'FencedCode' && node.name !== 'CodeBlock') return;
                    for (let pos = node.from; pos <= node.to;) {
                        const l = view.state.doc.lineAt(pos);
                        if (!ranges.length || ranges[ranges.length - 1] !== l.from) ranges.push(l.from);
                        pos = l.to + 1;
                    }

                    return false;
                },
            });
        }

        return Decoration.set(ranges.map((pos) => line.range(pos)));
    }
}, { decorations: (plugin) => plugin.decorations });

const addPending = StateEffect.define();
const removePending = StateEffect.define();
const pending = StateField.define({
    create: () => [],
    update(value, tr) {
        let next = tr.docChanged ? value.map((p) => ({ ...p, pos: tr.changes.mapPos(p.pos, 1) })) : value;
        for (const effect of tr.effects) {
            if (effect.is(addPending)) next = [...next, effect.value];
            if (effect.is(removePending)) next = next.filter((p) => p.id !== effect.value);
        }

        return next;
    },
});

const SLASH = [
    { label: '/heading', detail: 'Heading', run: (view) => insertText(view, '## ') },
    { label: '/table', detail: 'Table', run: (view) => COMMANDS.table(view) },
    { label: '/checklist', detail: 'Checklist', run: (view) => insertText(view, '- [ ] ') },
    ...DIAGRAMS.map((d) => ({ label: `/diagram ${d.label.toLowerCase()}`, detail: `${d.label} diagram`, run: (view) => insertDiagram(view, d.label) })),
    { label: '/code', detail: 'Code block', run: (view) => insertBlock(view, '```\n\n```\n', 4) },
    { label: '/quote', detail: 'Quote', run: (view) => insertText(view, '> ') },
    { label: '/link', detail: 'Link', run: (view) => link(view) },
    { label: '/record', detail: 'Link to a record', run: (view) => (insertText(view, '[['), startCompletion(view), true) },
];

function slashCommands(context) {
    const line = context.state.doc.lineAt(context.pos);
    const typed = context.matchBefore(/\/[\w ]*$/);
    if (!typed || context.state.sliceDoc(line.from, typed.from).trim() !== '' || inCode(context.state, context.pos)) {
        return null;
    }

    return {
        from: typed.from,
        validFor: /^\/[\w ]*$/,
        options: SLASH.map((command, i) => ({
            label: command.label,
            boost: -i,
            detail: command.detail,
            type: 'text',
            apply: (view, completion, from, to) => {
                view.dispatch({ changes: { from, to }, userEvent: 'delete' });
                command.run(view);
            },
        })),
    };
}

export function createEditor({ parent, doc, labelledBy, placeholder, onChange, searchRecords, onRecordDialog, onContextMenu, onFiles }) {
    async function recordCompletions(context) {
        const typed = context.matchBefore(/\[\[[^[\]\n]{0,120}$/);
        if (!typed || inCode(context.state, typed.from)) {
            return null;
        }
        const term = typed.text.slice(2);
        if (term.trim() === '') {
            return context.explicit ? { from: typed.from, options: [{ label: 'Type a name to search', apply: () => {}, type: 'text' }], filter: false } : null;
        }
        const results = await searchRecords(term);
        if (context.aborted) {
            return null;
        }

        return {
            from: typed.from,
            filter: false,
            options: results.map((r, i) => ({
                label: r.label,
                detail: r.kind,
                info: r.detail || undefined,
                boost: -i,
                apply: (view, completion, from, to) => insertReference(view, r.insert, from, to),
            })),
        };
    }

    const view = new EditorView({
        parent,
        state: EditorState.create({
            doc: doc ?? '',
            extensions: [
                history(),
                drawSelection(),
                dropCursor(),
                indentOnInput(),
                EditorView.lineWrapping,
                markdown({ base: markdownLanguage, codeLanguages: languages }),
                syntaxHighlighting(highlighter),
                references,
                codeLines,
                pending,
                search({ top: true }),
                highlightSelectionMatches(),
                // Lists and menus open over the page, never cut off by the form around the editor.
                tooltips({ parent: document.body }),
                autocompletion({ override: [recordCompletions, slashCommands], icons: false, activateOnTypingDelay: 150 }),
                placeholder ? placeholderText(placeholder) : [],
                EditorView.contentAttributes.of({ 'aria-labelledby': labelledBy, 'aria-multiline': 'true', spellcheck: 'true', autocorrect: 'on', autocapitalize: 'sentences' }),
                keymap.of([
                    { key: 'Mod-b', run: COMMANDS.bold },
                    { key: 'Mod-i', run: COMMANDS.italic },
                    { key: 'Mod-k', run: COMMANDS.link },
                    { key: 'Mod-Shift-k', run: () => (onRecordDialog(), true) },
                    { key: 'Tab', run: (v) => indentList(v) },
                    { key: 'Shift-Tab', run: (v) => indentList(v, true) },
                    ...completionKeymap,
                    ...searchKeymap,
                    ...historyKeymap,
                    ...defaultKeymap,
                ]),
                EditorView.domEventHandlers({
                    contextmenu(event, v) {
                        // Shift right click is the browser's own menu, with its spelling suggestions.
                        if (event.shiftKey) return false;
                        event.preventDefault();
                        const pos = v.posAtCoords({ x: event.clientX, y: event.clientY });
                        const range = v.state.selection.main;
                        if (pos !== null && (pos < range.from || pos > range.to)) {
                            v.dispatch({ selection: { anchor: pos } });
                        }
                        closeCompletion(v);
                        onContextMenu(event.clientX, event.clientY);

                        return true;
                    },
                    paste(event, v) {
                        const files = [...(event.clipboardData?.files ?? [])];
                        if (files.length && onFiles(files, v.state.selection.main.head)) {
                            event.preventDefault();

                            return true;
                        }
                        // An address pasted over selected text is made a link by lang-markdown's own pasteURLAsLink.
                        return false;
                    },
                    drop(event, v) {
                        const files = [...(event.dataTransfer?.files ?? [])];
                        if (!files.length) return false;
                        const pos = v.posAtCoords({ x: event.clientX, y: event.clientY }) ?? v.state.selection.main.head;
                        // Taken by the field's upload, or refused; never read in as text, which is what CodeMirror
                        // would do.
                        onFiles(files, pos);
                        event.preventDefault();

                        return true;
                    },
                }),
                EditorView.updateListener.of((update) => {
                    if (update.docChanged && !update.transactions.some((tr) => tr.annotation(External))) {
                        onChange(update.state.doc.toString());
                    }
                }),
            ],
        }),
    });

    return {
        view,
        run(name) {
            if (name === 'undo') return undo(view), view.focus();
            if (name === 'redo') return redo(view), view.focus();
            COMMANDS[name]?.(view);
        },
        insertDiagram: (label) => insertDiagram(view, label),
        insertReference: (name) => insertReference(view, name),
        insertText: (text) => insertText(view, text),
        pasteText(text) {
            if (/^https?:\/\/\S+$/.test(text.trim()) && !view.state.selection.main.empty) return link(view, text.trim());

            return insertText(view, text);
        },
        selectedText: () => view.state.sliceDoc(view.state.selection.main.from, view.state.selection.main.to),
        deleteSelection: () => (view.dispatch(view.state.replaceSelection(''), { userEvent: 'delete.cut' }), view.focus()),
        cursorCoords() {
            const coords = view.coordsAtPos(view.state.selection.main.head);
            const box = view.dom.getBoundingClientRect();

            return coords ?? { left: box.left + 16, bottom: box.top + 16 };
        },
        setText(text) {
            const value = text ?? '';
            if (value === view.state.doc.toString()) return;
            view.dispatch({ changes: { from: 0, to: view.state.doc.length, insert: value }, annotations: External.of(true) });
        },
        beginUpload(id, pos) {
            view.dispatch({ effects: addPending.of({ id, pos: Math.min(pos, view.state.doc.length) }) });
        },
        finishUpload(id, markdownText) {
            const spot = view.state.field(pending).find((p) => p.id === id);
            if (!spot) return;
            const effects = removePending.of(id);
            if (markdownText === null) {
                view.dispatch({ effects });

                return;
            }
            const line = view.state.doc.lineAt(spot.pos);
            const before = view.state.sliceDoc(line.from, spot.pos);
            const insert = (before.trim() !== '' && !/\s$/.test(before) ? ' ' : '') + markdownText;
            view.dispatch({ changes: { from: spot.pos, insert }, effects, userEvent: 'input.drop' });
        },
        focus: () => view.focus(),
        measure: () => view.requestMeasure(),
        destroy: () => view.destroy(),
    };
}
