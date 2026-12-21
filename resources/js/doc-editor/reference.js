// A node of its own, written back as exactly [[name]]: the serializer would escape the brackets as \[\[name]], which
// the server no longer reads as a reference.
import { remarkStringifyOptionsCtx } from '@milkdown/kit/core';
import { $inputRule, $nodeSchema, $prose, $remark } from '@milkdown/kit/utils';
import { InputRule } from '@milkdown/kit/prose/inputrules';
import { Plugin, PluginKey } from '@milkdown/kit/prose/state';

const PATTERN = /\[\[([^[\]\n]{1,120})\]\]/g;

// Code and inline code are their own nodes, so Mermaid's [[ ]] shapes are left alone.
function splitReferences() {
    const split = (node) => {
        if (!Array.isArray(node.children)) return;
        node.children = node.children.flatMap((child) => {
            if (child.type !== 'text') {
                split(child);

                return [child];
            }
            const parts = [];
            let last = 0;
            for (const match of child.value.matchAll(PATTERN)) {
                if (match.index > last) parts.push({ type: 'text', value: child.value.slice(last, match.index) });
                parts.push({ type: 'reference', value: match[1] });
                last = match.index + match[0].length;
            }
            if (!parts.length) return [child];
            if (last < child.value.length) parts.push({ type: 'text', value: child.value.slice(last) });

            return parts;
        });
    };

    return (tree) => split(tree);
}

export const referenceRemark = $remark('tsReference', () => splitReferences);

export const referenceSchema = $nodeSchema('reference', () => ({
    group: 'inline',
    inline: true,
    atom: true,
    selectable: true,
    attrs: { name: { default: '', validate: 'string' } },
    parseDOM: [{ tag: 'span[data-reference]', getAttrs: (dom) => ({ name: dom.getAttribute('data-reference') ?? '' }) }],
    toDOM: (node) => ['span', { 'data-reference': node.attrs.name, class: 'ts-ref', title: `Links to ${node.attrs.name}` }, node.attrs.name],
    leafText: (node) => `[[${node.attrs.name}]]`,
    parseMarkdown: {
        match: ({ type }) => type === 'reference',
        runner: (state, node, type) => {
            state.addNode(type, { name: node.value });
        },
    },
    toMarkdown: {
        match: (node) => node.type.name === 'reference',
        runner: (state, node) => {
            state.addNode('reference', undefined, node.attrs.name);
        },
    },
}));

export const referenceInput = $inputRule((ctx) => new InputRule(/\[\[([^[\]\n]{1,120})\]\]$/, (state, match, start, end) => (
    state.tr.replaceWith(start, end, referenceSchema.type(ctx).create({ name: match[1] }))
)));

export function referenceStringify(ctx) {
    ctx.update(remarkStringifyOptionsCtx, (options) => ({
        ...options,
        handlers: { ...options.handlers, reference: (node) => `[[${node.value}]]` },
    }));
}

export const reference = [referenceRemark, referenceSchema, referenceInput].flat();

const searchKey = new PluginKey('tsRecordSearch');
const TYPED = /^\[\[([^[\]\n￼]{0,120})$/;

export const recordSearchOpen = $inputRule(() => new InputRule(/\[\[$/, (state, match, start, end) => (
    state.tr.insertText('[[', start, end).setMeta(searchKey, { from: start })
)));

/**
 * While a search is open, arrows and Enter go to onRecordKey (true takes the key) and Escape ends it, keeping the
 * text. Ctrl K (Cmd K) calls onRecordDialog. Both run before Crepe's own keys, which would otherwise split the block on
 * Enter.
 *
 * @param {{ onRecordQuery?: (query: ?{ term: string, from: number, to: number }) => void, onRecordKey?: (key: string) => boolean, onRecordDialog?: () => void }} hooks
 */
export function recordSearch(hooks) {
    return $prose(() => new Plugin({
        key: searchKey,
        state: {
            init: () => null,
            apply: (tr, from) => {
                const meta = tr.getMeta(searchKey);
                if (meta !== undefined) return meta.from;

                return from === null ? null : tr.mapping.map(from);
            },
        },
        props: {
            handleDOMEvents: {
                keydown: (view, event) => {
                    let taken = false;
                    if ((event.ctrlKey || event.metaKey) && !event.shiftKey && !event.altKey && event.key.toLowerCase() === 'k') {
                        hooks.onRecordDialog?.();
                        taken = true;
                    } else if (currentQuery(view.state) && event.key === 'Escape') {
                        view.dispatch(view.state.tr.setMeta(searchKey, { from: null }));
                        taken = true;
                    } else if (currentQuery(view.state) && ['ArrowDown', 'ArrowUp', 'Enter'].includes(event.key)) {
                        taken = hooks.onRecordKey?.(event.key) === true;
                    }
                    if (taken) event.preventDefault();

                    return taken;
                },
            },
        },
        view: () => {
            let last = null;

            return {
                update: (view) => {
                    const query = currentQuery(view.state);
                    if (JSON.stringify(query) === JSON.stringify(last)) return;
                    last = query;
                    hooks.onRecordQuery?.(query);
                },
            };
        },
    }));
}

function currentQuery(state) {
    const from = searchKey.getState(state);
    const { empty, head, $head } = state.selection;
    if (from === null || !empty || head < from + 2 || $head.start() > from) return null;
    const match = TYPED.exec(state.doc.textBetween(from, head, '\n', '￼'));

    return match ? { term: match[1], from, to: head } : null;
}

export function insertReference(ctx, view, name, range) {
    const node = referenceSchema.type(ctx).create({ name });
    const tr = range ? view.state.tr.replaceWith(range.from, range.to, node) : view.state.tr.replaceSelectionWith(node, false);
    view.dispatch(tr.setMeta(searchKey, { from: null }).scrollIntoView());
    view.focus();
}
