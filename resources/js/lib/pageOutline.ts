/**
 * What Clippy gets to see of a page before changing it: the elements and their hooks, one per line. Never text: that
 * may come from job boards and emails, and what Clippy writes runs as a script.
 */
const MOST = 12_000;
const DEEPEST = 14;
const HOOKS = ['data-slot', 'data-test', 'role', 'type', 'name'];
const LEAVE_OUT = ['SCRIPT', 'STYLE', 'TEMPLATE', 'LINK', 'NOSCRIPT', 'IFRAME'];
/** Clippy himself, and what only shows while something is open. */
const NOT_PAGE = ['clippy', 'taskbar'];

/** The part of an element that is needed here. */
export type Outlined = {
    tagName: string;
    id: string;
    getAttribute: (name: string) => string | null;
    children: ArrayLike<Outlined>;
};

const describe = (el: Outlined): string => {
    const hooks = HOOKS.flatMap((name) => {
        const value = el.getAttribute(name);

        return value ? [`[${name}=${value.slice(0, 40)}]`] : [];
    });
    const id = el.id && !/\s/.test(el.id) ? `#${el.id.slice(0, 40)}` : '';
    const classes =
        id || hooks.length
            ? ''
            : (el.getAttribute('class') ?? '')
                  .split(/\s+/)
                  .filter(Boolean)
                  .slice(0, 5)
                  .map((c) => `.${c}`)
                  .join('');

    return el.tagName.toLowerCase() + id + hooks.join('') + classes;
};

export const outlineOf = (root: Outlined): string => {
    const lines: string[] = [];
    let size = 0;
    const add = (line: string) => {
        if (size + line.length + 1 > MOST) return false;
        lines.push(line);
        size += line.length + 1;

        return true;
    };

    const walk = (el: Outlined, depth: number): string => {
        const tag = el.tagName.toUpperCase();
        if (LEAVE_OUT.includes(tag)) return '';
        if (NOT_PAGE.includes(el.getAttribute('data-slot') ?? '')) return '';
        const line = '  '.repeat(depth) + describe(el);
        if (tag === 'SVG' || depth >= DEEPEST) return line;

        return [
            line,
            ...group(Array.from(el.children).map((c) => walk(c, depth + 1))),
        ].join('\n');
    };
    // Alike neighbours, such as the cards of a column, are described once.
    const group = (parts: string[]) => {
        const out: { text: string; times: number }[] = [];
        for (const text of parts.filter(Boolean)) {
            const last = out.at(-1);
            if (last?.text === text) last.times++;
            else out.push({ text, times: 1 });
        }

        return out.map(({ text, times }) =>
            times === 1 ? text : text.replace(/$/m, ` (${times} times)`),
        );
    };

    for (const line of walk(root, 0).split('\n')) {
        if (!add(line)) {
            lines.push('…');
            break;
        }
    }

    return lines.join('\n');
};
