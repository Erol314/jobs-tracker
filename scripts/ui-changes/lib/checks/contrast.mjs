// Text contrast, as the browser draws it: axe-core's color-contrast rule (WCAG 2 AA: 4.5:1, 3:1 for large text). It
// sees what the theme contrast test (resources/js/lib/themeContrast.test.ts) can't: see-through layers, opacity on
// text, text over images, two variables nobody listed as a pair. Reports only what the change adds: problems already
// on the base aren't its fault, and listing them would bury the new ones. Warnings only, never ❌: axe has false
// positives (overlays, gradients), and a check that blocks runs on those gets switched off.
import { AxeBuilder } from '@axe-core/playwright';

const clip = (s, n) => (s.length > n ? `${s.slice(0, n - 1)}…` : s);

/** One axe node as { selector, text, ... }, with the text it is about (read from the page). */
async function annotate(page, nodes, extra) {
    const selectors = nodes.map((n) => n.target.flat().join(' '));
    const texts = await page.evaluate(
        (sels) =>
            sels.map((s) =>
                (document.querySelector(s)?.textContent ?? '')
                    .trim()
                    .replace(/\s+/g, ' '),
            ),
        selectors,
    );
    return nodes.map((n, i) => ({
        selector: selectors[i],
        text: clip(texts[i] ?? '', 60),
        ...extra(n.any[0] ?? {}),
    }));
}

/**
 * The key that finds the same problem on both sides: its text and the last part of its selector without positions.
 * The full selector shifts when markup around it changes; the element and its words rarely do.
 */
export const keyOf = (p) =>
    `${p.text}|${(p.selector.split(/[\s>]+/).pop() ?? '').replace(/:nth-[\w-]+\([^)]*\)/g, '')}`;

/** The items of `list` that `other` doesn't have, counting duplicates (three equal badges before, four after: one). */
function minus(list, other) {
    const left = new Map();
    for (const p of other) left.set(keyOf(p), (left.get(keyOf(p)) ?? 0) + 1);
    return list.filter((p) => {
        const n = left.get(keyOf(p)) ?? 0;
        if (n) left.set(keyOf(p), n - 1);
        return !n;
    });
}

const name = (p) => (p.text ? `"${p.text}"` : 'text') + ` (${p.selector})`;

/**
 * Report lines for one screen: problems the change adds, text it adds that axe couldn't measure, problems it fixes,
 * and how many older ones remain. `before` is null for a screen that is new in the change.
 */
export function compareContrast(before, after) {
    if (!after.contrast) return [];
    const { shot } = after;
    const was = before?.contrast ?? { problems: [], unchecked: [] };
    const now = after.contrast;
    const added = minus(now.problems, was.problems);
    const unchecked = minus(now.unchecked, was.unchecked);
    const fixed = minus(was.problems, now.problems);
    const older = now.problems.length - added.length;
    return [
        ...added.map(
            (p) =>
                `- ${shot}: ⚠️ ${name(p)}: ${p.ratio}:1, needs ${p.needs}` +
                ` (text ${p.fg} on ${p.bg}, ${p.size})`,
        ),
        ...unchecked.map(
            (p) => `- ${shot}: couldn't check ${name(p)}: ${p.reason}`,
        ),
        ...fixed.map((p) => `- ${shot}: fixed ${name(p)}, was ${p.ratio}:1`),
        ...(older
            ? [`- ${shot}: ${older} older problem(s) on this screen`]
            : []),
    ];
}

/** @type {import('./index.mjs').Check} */
export default {
    name: 'contrast',

    async run(page) {
        const axe = await new AxeBuilder({ page })
            .withRules(['color-contrast'])
            .analyze();
        const nodes = (list) => list.flatMap((r) => r.nodes);
        return {
            contrast: {
                problems: await annotate(page, nodes(axe.violations), (d) => ({
                    ratio: d.data?.contrastRatio,
                    needs: d.data?.expectedContrastRatio,
                    fg: d.data?.fgColor,
                    bg: d.data?.bgColor,
                    size: `${d.data?.fontSize ?? '?'} ${d.data?.fontWeight ?? ''}`.trim(),
                })),
                unchecked: await annotate(page, nodes(axe.incomplete), (d) => ({
                    reason: clip(d.message ?? 'unknown', 120),
                })),
            },
        };
    },

    // Warnings come from `compare`, which sees both sides; one side alone can't tell new problems from old ones.
    problems: () => [],

    status(result) {
        const n = result.contrast?.problems.length ?? 0;
        return `${n} low-contrast text`;
    },

    compare: {
        title: 'Contrast (new problems only)',
        lines: compareContrast,
    },
};
