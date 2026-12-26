/**
 * Word stores bullets and symbols as private-use characters (U+F000-U+F0FF) of the Symbol and Wingdings fonts: its
 * default bullet is U+F0B7 in Symbol. docx-preview copies them as they are, so outside Windows, where those fonts are
 * missing, list bullets and symbols show as nothing. These are their Unicode equivalents.
 */
const SYMBOLS: Record<number, string> = {
    0xf0b7: '•', // Symbol: Word's default bullet
    0xf0a7: '▪', // Wingdings: small square
    0xf06e: '■', // Wingdings: square
    0xf06c: '●', // Wingdings: circle
    0xf071: '❑', // Wingdings: shadowed square
    0xf075: '◆', // Wingdings: diamond
    0xf076: '❖', // Wingdings: diamond with a cross
    0xf0d8: '➢', // Wingdings: arrowhead
    0xf0e8: '➔', // Wingdings: arrow
    0xf0fc: '✓', // Wingdings: check mark
    0xf0fe: '☑', // Wingdings: checked box
    0xf0a8: '◻', // Wingdings: empty square
    0xf02d: '−', // Symbol: minus
    0xf0de: '⇒', // Symbol: double arrow
};

const PRIVATE = /[\uF000-\uF0FF]/g;
const HAS_PRIVATE = /[\uF000-\uF0FF]/;

/** Replaces Symbol and Wingdings characters; any other one of that range becomes a plain bullet. */
export const fixSymbols = (text: string): string =>
    text.replace(PRIVATE, (c) => SYMBOLS[c.charCodeAt(0)] ?? '•');

/** Fixes what docx-preview drew in `root`: the list bullets (in its <style>) and inline symbols (w:sym spans). */
export function fixDocxSymbols(root: HTMLElement): void {
    for (const style of root.querySelectorAll('style')) {
        const text = style.textContent ?? '';
        if (HAS_PRIVATE.test(text)) style.textContent = fixSymbols(text);
    }
    for (const span of root.querySelectorAll<HTMLElement>('span')) {
        const text = span.textContent ?? '';
        if (span.childElementCount === 0 && HAS_PRIVATE.test(text)) {
            span.textContent = fixSymbols(text);
        }
    }
}
