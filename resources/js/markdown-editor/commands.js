import { EditorSelection } from '@codemirror/state';

export const DIAGRAMS = [
    {
        label: 'Network',
        body: 'flowchart LR\n  ISP[Internet] --> FW[Firewall]\n  FW --> SW[Core switch]\n  SW --> AP[Access points]\n  SW --> SRV[Servers]',
    },
    {
        label: 'Process',
        body: 'flowchart TD\n  A[New hire request] --> B{Laptop in stock?}\n  B -->|Yes| C[Image and assign]\n  B -->|No| D[Order from vendor]\n  D --> C',
    },
    {
        label: 'Sequence',
        body: 'sequenceDiagram\n  User->>VPN: Connect\n  VPN->>Entra: Check sign in\n  Entra-->>VPN: Approved\n  VPN-->>User: Connected',
    },
];

const TABLE = '| Column | Column |\n| --- | --- |\n| Text | Text |\n';

function wrap(view, marker) {
    const { state } = view;
    view.dispatch(state.changeByRange((range) => {
        const before = state.sliceDoc(range.from - marker.length, range.from);
        const after = state.sliceDoc(range.to, range.to + marker.length);
        if (before === marker && after === marker) {
            return {
                changes: [{ from: range.from - marker.length, to: range.from }, { from: range.to, to: range.to + marker.length }],
                range: EditorSelection.range(range.from - marker.length, range.to - marker.length),
            };
        }
        const text = state.sliceDoc(range.from, range.to);
        if (text.length >= marker.length * 2 && text.startsWith(marker) && text.endsWith(marker)) {
            return {
                changes: { from: range.from, to: range.to, insert: text.slice(marker.length, -marker.length) },
                range: EditorSelection.range(range.from, range.to - marker.length * 2),
            };
        }

        return {
            changes: [{ from: range.from, insert: marker }, { from: range.to, insert: marker }],
            range: EditorSelection.range(range.from + marker.length, range.to + marker.length),
        };
    }), { userEvent: 'input.format', scrollIntoView: true });
    view.focus();

    return true;
}

export function link(view, url = null) {
    const { state } = view;
    view.dispatch(state.changeByRange((range) => {
        const text = state.sliceDoc(range.from, range.to);
        if (url === null && /^https?:\/\/\S+$/.test(text)) {
            return { changes: { from: range.from, to: range.to, insert: `[](${text})` }, range: EditorSelection.cursor(range.from + 1) };
        }
        const label = text || 'text';
        const target = url ?? 'url';
        const insert = `[${label}](${target})`;
        const start = range.from + label.length + 3;

        return {
            changes: { from: range.from, to: range.to, insert },
            range: url !== null ? EditorSelection.cursor(range.from + insert.length) : text ? EditorSelection.range(start, start + target.length) : EditorSelection.range(range.from + 1, range.from + 1 + label.length),
        };
    }), { userEvent: 'input.format', scrollIntoView: true });
    view.focus();

    return true;
}

function selectedLines(state) {
    const lines = new Set();
    for (const range of state.selection.ranges) {
        for (let n = state.doc.lineAt(range.from).number; n <= state.doc.lineAt(range.to).number; n++) {
            lines.add(n);
        }
    }

    return [...lines].sort((a, b) => a - b).map((n) => state.doc.line(n));
}

const LIST_PREFIX = /^(\s*)(?:[-*+] \[[ xX]\] |[-*+] |\d+[.)] |> )/;

function prefixLines(view, kind) {
    const { state } = view;
    const lines = selectedLines(state).filter((line, i, all) => all.length === 1 || line.text.trim() !== '');
    const pattern = { bullets: /^(\s*)[-*+] (?!\[[ xX]\] )/, numbers: /^(\s*)\d+[.)] /, checklist: /^(\s*)[-*+] \[[ xX]\] /, quote: /^(\s*)> / }[kind];
    const removing = lines.every((line) => pattern.test(line.text));
    const changes = lines.map((line, i) => {
        const current = line.text.match(LIST_PREFIX);
        const indent = current ? current[1] : line.text.match(/^\s*/)[0];
        const from = line.from + indent.length;
        const to = line.from + (current ? current[0].length : indent.length);
        if (removing) {
            return { from, to };
        }
        const insert = { bullets: '- ', numbers: `${i + 1}. `, checklist: '- [ ] ', quote: '> ' }[kind];

        return { from, to, insert };
    });
    view.dispatch({ changes, userEvent: 'input.format', scrollIntoView: true });
    view.focus();

    return true;
}

function heading(view) {
    const { state } = view;
    const changes = selectedLines(state).map((line) => {
        const current = line.text.match(/^(#{1,6}) /);
        const level = current ? current[1].length : 0;
        const next = level === 0 ? '## ' : level === 2 ? '### ' : '';

        return { from: line.from, to: line.from + (current ? current[0].length : 0), insert: next };
    });
    view.dispatch({ changes, userEvent: 'input.format', scrollIntoView: true });
    view.focus();

    return true;
}

export function insertBlock(view, block, cursor = null, select = 0) {
    const { state } = view;
    const line = state.doc.lineAt(state.selection.main.head);
    const blank = line.text.trim() === '';
    const from = blank ? line.from : line.to;
    const to = line.to;
    const lead = !blank ? '\n\n' : line.number > 1 && state.doc.line(line.number - 1).text.trim() !== '' ? '\n' : '';
    view.dispatch({
        changes: { from, to, insert: lead + block },
        selection: EditorSelection.range(from + lead.length + (cursor ?? block.length), from + lead.length + (cursor ?? block.length) + select),
        userEvent: 'input',
        scrollIntoView: true,
    });
    view.focus();

    return true;
}

function codeBlock(view) {
    const { state } = view;
    const range = state.selection.main;
    if (!range.empty) {
        const from = state.doc.lineAt(range.from).from;
        const to = state.doc.lineAt(range.to).to;
        view.dispatch({ changes: [{ from, insert: '```\n' }, { from: to, insert: '\n```' }], selection: EditorSelection.cursor(from + 3), userEvent: 'input.format' });
        view.focus();

        return true;
    }

    return insertBlock(view, '```\n\n```\n', 4);
}

export function insertDiagram(view, label) {
    const example = DIAGRAMS.find((d) => d.label === label) ?? DIAGRAMS[0];

    return insertBlock(view, '```mermaid\n' + example.body + '\n```\n');
}

export function insertReference(view, name, from = null, to = null) {
    const range = view.state.selection.main;
    const start = from ?? range.from;
    let end = to ?? range.to;
    if (view.state.sliceDoc(end, end + 2) === ']]') {
        end += 2;
    }
    const insert = `[[${name}]]`;
    view.dispatch({ changes: { from: start, to: end, insert }, selection: EditorSelection.cursor(start + insert.length), userEvent: 'input.complete', scrollIntoView: true });
    view.focus();

    return true;
}

export function insertText(view, text) {
    view.dispatch(view.state.replaceSelection(text), { userEvent: 'input.paste', scrollIntoView: true });
    view.focus();

    return true;
}

export const COMMANDS = {
    bold: (view) => wrap(view, '**'),
    italic: (view) => wrap(view, '_'),
    strike: (view) => wrap(view, '~~'),
    link: (view) => link(view),
    heading,
    quote: (view) => prefixLines(view, 'quote'),
    code: codeBlock,
    bullets: (view) => prefixLines(view, 'bullets'),
    numbers: (view) => prefixLines(view, 'numbers'),
    checklist: (view) => prefixLines(view, 'checklist'),
    table: (view) => insertBlock(view, TABLE, 2, 6),
};

// Tab and Shift Tab move a list item in and out. Anywhere else they leave the editor as usual, so the keyboard is
// never trapped in it.
export function indentList(view, out = false) {
    const lines = selectedLines(view.state);
    if (!lines.every((line) => LIST_PREFIX.test(line.text) && !/^\s*> /.test(line.text))) {
        return false;
    }
    const changes = [];
    for (const line of lines) {
        if (!out) {
            changes.push({ from: line.from, insert: '  ' });
        } else {
            const spaces = line.text.match(/^ {1,2}|^\t/);
            if (spaces) changes.push({ from: line.from, to: line.from + spaces[0].length });
        }
    }
    if (changes.length) view.dispatch({ changes, userEvent: out ? 'delete.dedent' : 'input.indent' });

    return true;
}
