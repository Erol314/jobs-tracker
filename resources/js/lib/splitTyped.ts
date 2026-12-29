/**
 * Splits what was typed or pasted into a keyword input at its commas: the parts before the last comma are finished
 * keywords, the text after it stays in the input.
 */
export const splitTyped = (text: string): { done: string[]; rest: string } => {
    const parts = text.split(',');
    const rest = parts.pop() ?? '';

    return {
        done: parts.map((p) => p.trim()).filter(Boolean),
        rest: rest.trimStart(),
    };
};
