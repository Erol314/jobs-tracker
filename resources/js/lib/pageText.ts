/**
 * What Clippy gets to read of a page when he only talks: its words, its hints, and what its fields are. Never what was
 * typed into a field, which may be a password or a key; and nothing inside data-private.
 *
 * These words may come from job boards and emails. So they go only to the part of him that talks, never to the one that
 * writes scripts: that one gets the outline (pageOutline.ts).
 */
const MOST = 10_000;
/** Long texts, such as a job ad, are cut shorter before anything else is left out. */
const CLIPS = [Infinity, 2000, 600, 200];
const MANY_OPTIONS = 12;

const LEAVE_OUT = ['SCRIPT', 'STYLE', 'TEMPLATE', 'NOSCRIPT', 'IFRAME', 'SVG'];
/** Clippy himself, and the bar at the top: the page's title is sent along. */
const NOT_PAGE = ['clippy', 'taskbar', 'page-header', 'activity-row'];
/** These stand within a line of text. Any other element starts a new one. */
const INLINE =
    'A ABBR B BUTTON CODE EM I KBD LABEL S SMALL SPAN STRONG SUB SUP TIME U'.split(
        ' ',
    );
const ELEMENT = 1;
const TEXT = 3;

/** The part of a node that is needed here. */
export type Readable = {
    nodeType: number;
    nodeValue: string | null;
    childNodes: ArrayLike<Readable>;
    tagName?: string;
    getAttribute?: (name: string) => string | null;
    checkVisibility?: (options?: CheckVisibilityOptions) => boolean;
    type?: string;
    value?: string;
    checked?: boolean;
    disabled?: boolean;
    required?: boolean;
    options?: ArrayLike<{ text: string; selected: boolean }>;
};

const squish = (text: string) => text.replace(/\s+/g, ' ').trim();
const quoted = (text: string | null | undefined) =>
    text ? ` “${squish(text)}”` : '';

/** [text field “Name”: filled, required, example “Ada”], [x] for a tick, [choice: Remote, of: On site, Remote] */
const fieldOf = (el: Readable, tag: string): string | null => {
    if (!['INPUT', 'TEXTAREA', 'SELECT'].includes(tag)) return null;
    const type = el.type ?? 'text';
    if (type === 'hidden') return '';
    if (type === 'checkbox' || type === 'radio') {
        return el.checked ? '[x]' : '[ ]';
    }
    const name = quoted(el.getAttribute?.('aria-label'));
    const more = [
        el.required && 'required',
        el.disabled && 'cannot be changed now',
    ].filter(Boolean);
    if (tag === 'SELECT') {
        const options = Array.from(el.options ?? []);
        const chosen = options
            .filter((o) => o.selected)
            .map((o) => squish(o.text));
        const all =
            options.length > MANY_OPTIONS
                ? `one of ${options.length}`
                : `of: ${options.map((o) => squish(o.text)).join(', ')}`;

        return `[choice${name}: ${[chosen.join(', ') || 'none', all, ...more].join(', ')}]`;
    }
    const example = el.getAttribute?.('placeholder');
    const kind = tag === 'TEXTAREA' ? 'text' : type;
    if (example) more.push(`example${quoted(example)}`);

    return `[${kind} field${name}: ${[el.value ? 'filled' : 'empty', ...more].join(', ')}]`;
};

const stateOf = (el: Readable) => {
    for (const name of ['aria-checked', 'aria-pressed', 'aria-selected']) {
        const value = el.getAttribute?.(name);
        if (value === 'true') return ': on';
        if (value === 'false') return ': off';
    }

    return '';
};

export const textOf = (root: Readable): string => {
    let blocks: string[] = [];
    let line = '';
    const flush = () => {
        if (squish(line)) blocks.push(squish(line));
        line = '';
    };
    const readAll = (nodes: ArrayLike<Readable>) =>
        Array.from(nodes).forEach(read);
    /** The words inside an element, on one line. */
    const wordsIn = (el: Readable) => {
        const outside = { blocks, line };
        [blocks, line] = [[], ''];
        readAll(el.childNodes);
        flush();
        const words = blocks.join(' ');
        ({ blocks, line } = outside);

        return words;
    };

    function read(node: Readable) {
        if (node.nodeType === TEXT) line += node.nodeValue ?? '';
        if (node.nodeType !== ELEMENT) return;
        const tag = (node.tagName ?? '').toUpperCase();
        const get = (name: string) => squish(node.getAttribute?.(name) ?? '');
        if (
            LEAVE_OUT.includes(tag) ||
            NOT_PAGE.includes(get('data-slot')) ||
            node.getAttribute?.('data-private') != null ||
            node.checkVisibility?.({ visibilityProperty: true }) === false
        ) {
            return;
        }
        const tick = node.type === 'checkbox' || node.type === 'radio';
        const inline = INLINE.includes(tag) || tick; // beside its label
        if (!inline) flush();
        const hint = get('data-hint') || get('title');
        const field = fieldOf(node, tag);
        if (field !== null) {
            line += ` ${field} `;
        } else if (tag === 'BUTTON' || hint) {
            // One with only an icon says what it does in its label.
            const words = wordsIn(node) || get('aria-label');
            const said =
                tag === 'BUTTON' ? `[button: ${words}${stateOf(node)}]` : words;
            line += ` ${said} `;
            if (hint && hint !== words) line += `(hint: ${hint}) `;
        } else {
            line += ' ';
            readAll(node.childNodes);
            line += ' ';
        }
        if (!inline) flush();
    }
    read(root);
    flush();

    let text = '';
    for (const clip of CLIPS) {
        text = blocks
            .map((b) => (b.length > clip ? `${b.slice(0, clip)}…` : b))
            .join('\n');
        if (text.length <= MOST) return text;
    }

    return `${text.slice(0, MOST)}…`;
};
