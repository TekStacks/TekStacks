import { commandsCtx, editorViewCtx } from '@milkdown/kit/core';
import { clearTextInCurrentBlockCommand, codeBlockSchema } from '@milkdown/kit/preset/commonmark';
import { DIAGRAMS } from '../markdown-editor/commands.js';

const icon = (paths) => `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">${paths}</svg>`;
const ICONS = {
    Network: icon('<rect x="9" y="3" width="6" height="5" rx="1"/><rect x="3" y="16" width="6" height="5" rx="1"/><rect x="15" y="16" width="6" height="5" rx="1"/><path d="M12 8v4M6 16v-4h12v4"/>'),
    Process: icon('<rect x="3" y="9" width="6" height="6" rx="1"/><path d="M18 7l3 5-3 5-3-5z"/><path d="M9 12h6"/>'),
    Sequence: icon('<path d="M6 3v18M18 3v18M6 8h12l-3-2M18 15H6l3 2"/>'),
};

const slug = (label) => label.toLowerCase();

let mermaid = null;
let count = 0;

const load = () => (mermaid ??= import('mermaid').then(({ default: loaded }) => loaded));

// Text only, so the message is never markup.
function failure(error) {
    const message = document.createElement('p');
    message.className = 'ts-diagram-error';
    message.textContent = `This diagram has an error: ${error?.message ?? error}`;

    return message;
}

export function diagramPreview(language, content, applyPreview) {
    if (language?.toLowerCase() !== 'mermaid' || content.trim() === '') return null;

    const id = `ts-diagram-${++count}`;
    load()
        .then((loaded) => {
            // Strict, so a diagram cannot run script or load anything. Set before each diagram, since the page shares
            // the module and the theme may have changed.
            loaded.initialize({
                startOnLoad: false,
                securityLevel: 'strict',
                // A diagram it cannot read throws, with nothing of its own left on the page: the preview shows the
                // error.
                suppressErrorRendering: true,
                theme: document.documentElement.classList.contains('dark') ? 'dark' : 'default',
            });

            return loaded.render(id, content);
        })
        .then(({ svg }) => applyPreview(svg), (error) => applyPreview(failure(error)));

    return undefined;
}

export function insertDiagram(ctx, label) {
    const view = ctx.get(editorViewCtx);
    const { state } = view;
    const example = DIAGRAMS.find((diagram) => diagram.label === label) ?? DIAGRAMS[0];
    const block = codeBlockSchema.type(ctx).create({ language: 'mermaid' }, state.schema.text(example.body));
    const { $to } = state.selection;
    let tr;
    if ($to.depth === 0) {
        tr = state.tr.insert($to.pos, block);
    } else if ($to.parent.isTextblock && $to.parent.content.size === 0) {
        tr = state.tr.replaceWith($to.before(), $to.after(), block);
    } else {
        tr = state.tr.insert($to.after(), block);
    }
    view.dispatch(tr.scrollIntoView());
    view.focus();
}

export function diagramMenu(builder) {
    const group = builder.addGroup('diagram', 'Diagram');
    DIAGRAMS.forEach(({ label }) => group.addItem(`diagram-${slug(label)}`, {
        label,
        icon: ICONS[label],
        onRun: (ctx) => {
            ctx.get(commandsCtx).call(clearTextInCurrentBlockCommand.key);
            insertDiagram(ctx, label);
        },
    }));
}

export function diagramToolbar(builder) {
    const group = builder.addGroup('diagram', 'Diagram');
    DIAGRAMS.forEach(({ label }) => group.addItem(`diagram-${slug(label)}`, {
        label: `${label} diagram`,
        icon: ICONS[label],
        active: () => false,
        onRun: (ctx) => insertDiagram(ctx, label),
    }));
}
