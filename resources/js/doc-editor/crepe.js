import { Crepe } from '@milkdown/crepe';
import { commandsCtx, editorViewCtx, remarkCtx, serializerCtx } from '@milkdown/kit/core';
import { uploadConfig } from '@milkdown/kit/plugin/upload';
import { clearTextInCurrentBlockCommand } from '@milkdown/kit/preset/commonmark';
import { $prose } from '@milkdown/kit/utils';
import { Fragment, Slice } from '@milkdown/kit/prose/model';
import { Plugin } from '@milkdown/kit/prose/state';
import { diagramMenu, diagramPreview, diagramToolbar } from './diagram.js';
import { baseline, write as writeMarkdown } from './lossless.js';
import { insertReference, recordSearch, recordSearchOpen, reference, referenceStringify } from './reference.js';

const RECORD_ICON = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M8 10a1.5 1.5 0 1 1 3 0 1.5 1.5 0 0 1-3 0Z"/><path fill-rule="evenodd" d="M4.5 2A1.5 1.5 0 0 0 3 3.5v13A1.5 1.5 0 0 0 4.5 18h11a1.5 1.5 0 0 0 1.5-1.5V7.621a1.5 1.5 0 0 0-.44-1.06l-4.12-4.122A1.5 1.5 0 0 0 11.378 2H4.5Zm5 5a3 3 0 1 0 1.524 5.585l1.196 1.195a.75.75 0 1 0 1.06-1.06l-1.195-1.196A3 3 0 0 0 9.5 7Z" clip-rule="evenodd"/></svg>';

/**
 * onChange gets the Markdown after every edit, never on load. onUpload keeps a dropped, pasted or picked file as an
 * attachment and says where it is, or gives null when it was refused. onRecordQuery gets { term, from, to } while a [[
 * is being typed, and null when it ends; onRecordKey gets the arrows and Enter while it is open. onRecordDialog is
 * Ctrl K.
 *
 * @param {{ root: HTMLElement, markdown: ?string, onChange?: (text: string) => void, onUpload?: (file: File) => Promise<?{ url: string, name: string, image: boolean }>, onRecordQuery?: (query: ?{ term: string, from: number, to: number }) => void, onRecordKey?: (key: string) => boolean, onRecordDialog?: () => void }} options
 * @returns {Promise<{ markdown: () => string, view: () => import('prosemirror-view').EditorView, attach: (files: File[]) => Promise<void>, insertReference: (name: string, range?: { from: number, to: number }) => void, destroy: () => Promise<void> }>}
 */
export async function createDocEditor({ root, markdown, onChange, onUpload, onRecordQuery, onRecordKey, onRecordDialog }) {
    const crepe = new Crepe({
        root,
        defaultValue: markdown ?? '',
        features: {
            // $ would start a formula, so a page with prices would change on its first save.
            [Crepe.Feature.Latex]: false,
            // Images are the page's attachments, written as plain ![name](url) like the Markdown field's.
            [Crepe.Feature.ImageBlock]: false,
            [Crepe.Feature.AI]: false,
            [Crepe.Feature.TopBar]: false,
        },
        featureConfigs: {
            [Crepe.Feature.CodeMirror]: { renderPreview: diagramPreview },
            [Crepe.Feature.Toolbar]: {
                buildToolbar: (builder) => {
                    builder.addGroup('record', 'Record').addItem('record', {
                        icon: RECORD_ICON,
                        label: 'Link to a record',
                        shortcut: 'Ctrl K',
                        ariaKeyshortcuts: 'Control+K',
                        active: () => false,
                        onRun: () => onRecordDialog?.(),
                    });
                    diagramToolbar(builder);
                },
            },
            [Crepe.Feature.BlockEdit]: {
                buildMenu: (builder) => {
                    builder.addGroup('record', 'Links').addItem('record', {
                        label: 'Link to a record',
                        icon: RECORD_ICON,
                        onRun: (ctx) => {
                            ctx.get(commandsCtx).call(clearTextInCurrentBlockCommand.key);
                            onRecordDialog?.();
                        },
                    });
                    diagramMenu(builder);
                },
            },
        },
    });

    let ready = false;
    let last = markdown ?? '';
    let base = null;
    let serialize = null;
    const view = () => crepe.editor.action((ctx) => ctx.get(editorViewCtx));
    const write = () => writeMarkdown(base, view().state.doc, serialize);
    const changes = $prose(() => new Plugin({
        view: () => ({
            update: (view, previous) => {
                // Plugins that tidy the document as it settles change nothing in the Markdown, so they are not edits.
                if (!ready || view.state.doc.eq(previous.doc)) return;
                const text = write();
                if (text !== last) onChange?.((last = text));
            },
        }),
    }));

    // A refused file inserts nothing; without onUpload nothing is kept in the page.
    const uploaded = async (files, schema) => {
        const nodes = [];
        for (const file of Array.from(files)) {
            const saved = file && onUpload ? await onUpload(file) : null;
            if (!saved) continue;
            if (nodes.length) nodes.push(schema.text(' '));
            nodes.push(saved.image
                ? schema.nodes.image.create({ src: saved.url, alt: saved.name })
                : schema.text(saved.name, [schema.marks.link.create({ href: saved.url })]));
        }

        return Fragment.fromArray(nodes);
    };
    const uploads = (ctx) => ctx.update(uploadConfig.key, (config) => ({ ...config, uploader: uploaded }));

    crepe.editor.config(referenceStringify).config(uploads).use(reference).use(recordSearchOpen).use(recordSearch({ onRecordQuery, onRecordKey, onRecordDialog })).use(changes);
    await crepe.create();
    crepe.editor.action((ctx) => {
        const serializer = ctx.get(serializerCtx);
        const doc = ctx.get(editorViewCtx).state.doc;
        serialize = (nodes) => serializer(doc.type.create(null, nodes));
        base = baseline(markdown ?? '', ctx.get(remarkCtx).parse(markdown ?? ''), doc);
    });
    ready = true;

    return {
        markdown: write,
        view,
        // jsdom and a hidden editor have no layout.
        cursorCoords: () => {
            try {
                return view().coordsAtPos(view().state.selection.head);
            } catch (e) {
                return { left: 16, bottom: 16 };
            }
        },
        insertReference: (name, range) => crepe.editor.action((ctx) => insertReference(ctx, view(), name, range)),
        attach: async (files) => {
            const fragment = await uploaded(files, view().state.schema);
            if (fragment.size && ready) view().dispatch(view().state.tr.replaceSelection(new Slice(fragment, 0, 0)).scrollIntoView());
        },
        destroy: async () => {
            ready = false;
            await crepe.destroy();
        },
    };
}
