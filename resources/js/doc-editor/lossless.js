// Crepe's serializer rewrites what it writes (table padding, bullet markers, blank lines, escapes), so a page opened
// and saved would change everywhere. A top level block still as it was parsed is written back as its exact text, with
// the original spacing around it; only blocks that were edited or added go through the serializer.

// Which editor node each kind of top level Markdown block becomes, to check the two line up one to one.
const FITS = {
    paragraph: ['paragraph'],
    heading: ['heading'],
    list: ['bullet_list', 'ordered_list'],
    code: ['code_block'],
    blockquote: ['blockquote'],
    table: ['table'],
    thematicBreak: ['hr'],
    html: ['paragraph', 'html'],
};

const isEmptyParagraph = (node) => node.type.name === 'paragraph' && node.childCount === 0;

function children(doc) {
    const nodes = [];
    doc.forEach((node) => nodes.push(node));

    return nodes;
}

// The blocks are null when the parsed blocks and the document do not line up: then only an untouched page is kept.
export function baseline(source, tree, doc) {
    const blocks = tree.children;
    const nodes = children(doc);
    // The editor keeps an empty paragraph at the end to type into; it was never in the source.
    while (nodes.length > blocks.length && isEmptyParagraph(nodes.at(-1))) nodes.pop();
    const lined = nodes.length === blocks.length
        && blocks.every((block, i) => FITS[block.type]?.includes(nodes[i].type.name) && block.position);

    return {
        source,
        doc,
        blocks: lined ? blocks.map((block, i) => ({ node: nodes[i], start: block.position.start.offset, end: block.position.end.offset })) : null,
    };
}

function align(original, current) {
    const match = new Array(current.length).fill(-1);
    let head = 0;
    while (head < original.length && head < current.length && original[head].eq(current[head])) match[head] = head++;
    let tail = 0;
    while (tail < original.length - head && tail < current.length - head && original[original.length - 1 - tail].eq(current[current.length - 1 - tail])) {
        match[current.length - 1 - tail] = original.length - 1 - tail;
        tail++;
    }
    const a = original.slice(head, original.length - tail);
    const b = current.slice(head, current.length - tail);
    const table = Array.from({ length: a.length + 1 }, () => new Array(b.length + 1).fill(0));
    for (let i = a.length - 1; i >= 0; i--) {
        for (let j = b.length - 1; j >= 0; j--) {
            table[i][j] = a[i].eq(b[j]) ? table[i + 1][j + 1] + 1 : Math.max(table[i + 1][j], table[i][j + 1]);
        }
    }
    for (let i = 0, j = 0; i < a.length && j < b.length;) {
        if (a[i].eq(b[j])) {
            match[head + j] = head + i;
            i++;
            j++;
        } else if (table[i + 1][j] >= table[i][j + 1]) {
            i++;
        } else {
            j++;
        }
    }

    return match;
}

export function write(base, doc, serialize) {
    if (doc.eq(base.doc)) return base.source;
    if (!base.blocks?.length) return serialize(children(doc));

    const { source, blocks } = base;
    const current = children(doc);
    const match = align(blocks.map((block) => block.node), current);

    const segments = [];
    for (let j = 0; j < current.length; j++) {
        if (match[j] >= 0) {
            segments.push({ block: match[j] });
        } else if (segments.at(-1)?.run) {
            segments.at(-1).run.push(current[j]);
        } else {
            segments.push({ run: [current[j]] });
        }
    }
    const written = segments
        .map((segment) => (segment.run ? { ...segment, text: serialize(segment.run).replace(/\n+$/, '') } : segment))
        .filter((segment) => !segment.run || segment.text.trim() !== '');

    // The original spacing before block i, where it still separates two blocks safely: a blank line always does, and a
    // single line break does after a heading. Beside an edit anything else gets a blank line.
    const gapBefore = (i) => (i > 0 && i < blocks.length ? source.slice(blocks[i - 1].end, blocks[i].start) : '\n\n');
    const safe = (gap, before) => (gap.includes('\n\n') || before?.type.name === 'heading' ? gap : '\n\n');

    if (!written.length) return '';
    let out = '';
    let previous = null;
    written.forEach((segment, k) => {
        if (segment.run) {
            if (k > 0) out += safe(gapBefore(previous.block + 1), blocks[previous.block].node);
            out += segment.text;
        } else {
            const i = segment.block;
            if (k === 0) {
                out += i === 0 ? source.slice(0, blocks[0].start) : '';
            } else if (previous.run) {
                out += safe(gapBefore(i), previous.run.at(-1));
            } else {
                out += previous.block === i - 1 ? gapBefore(i) : safe(gapBefore(i), blocks[previous.block].node);
            }
            out += source.slice(blocks[i].start, blocks[i].end);
        }
        previous = segment;
    });
    const last = written.at(-1);

    return out + (last && !last.run && last.block === blocks.length - 1 ? source.slice(blocks.at(-1).end) : '\n');
}
