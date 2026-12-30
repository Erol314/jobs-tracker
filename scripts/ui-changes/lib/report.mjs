// report.md and contact.png, from <side>.json.
import { existsSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { launch } from './browser.mjs';
import { checks } from './checks/index.mjs';

/** A side's result, as `run` wrote it, or null before that side is shot. */
export const load = ({ dir }, side) => {
    const f = join(dir, `${side}.json`);
    return existsSync(f) ? JSON.parse(readFileSync(f, 'utf8')) : null;
};

/** One line per problem (starting with ❌: page errors, then each check's), with hints from the checks. */
export function problems(result) {
    const lines = [];
    for (const r of result.results) {
        if (r.skipped) continue;
        for (const e of r.errors)
            lines.push(`❌ ${result.side} ${r.shot}: error: ${e}`);
        for (const check of checks)
            lines.push(...check.problems(r, result.side));
    }
    return lines;
}

/** Writes report.md; returns the number of problems. */
export function report({ dir, spec }, sides) {
    const lines = [`# ${spec.title}: ui-changes report`, ''];
    for (const s of sides) lines.push(`- ${s.side}: ${s.ref}`);
    lines.push('', '## Problems', '');
    const all = sides.flatMap(problems);
    const count = all.filter((l) => l.startsWith('❌')).length;
    lines.push(...(all.length ? all : ['None.']));
    for (const { section } of checks.filter((c) => c.section)) {
        lines.push('', `## ${section.title}`, '');
        for (const shot of spec.shots) {
            for (const s of sides) {
                const r = s.results.find((x) => x.shot === shot.name);
                if (r && !r.skipped) lines.push(...section.lines(r, s.side));
            }
        }
    }
    const [before, after] = ['before', 'after'].map((side) =>
        sides.find((s) => s.side === side),
    );
    for (const { compare } of checks.filter((c) => c.compare)) {
        lines.push('', `## ${compare.title}`, '');
        if (!before || !after) {
            lines.push('Needs both sides.');
            continue;
        }
        const found = spec.shots.flatMap((shot) => {
            const r = after.results.find((x) => x.shot === shot.name);
            if (!r || r.skipped) return [];
            const b = before.results.find((x) => x.shot === shot.name);
            return compare.lines(b && !b.skipped ? b : null, r);
        });
        lines.push(...(found.length ? found : ['None.']));
    }
    writeFileSync(join(dir, 'report.md'), lines.join('\n') + '\n');
    return count;
}

/** One small image with every before/after pair: the only picture a reviewer needs to open.
 * Shots are scaled to fit, not cropped, so marks low on a page stay in view. */
export async function contactSheet({ root, dir, spec }) {
    const esc = (s) => String(s).replace(/[&<>"]/g, '');
    const cell = (side, shot) =>
        existsSync(join(dir, `${side}-${shot.name}.png`))
            ? `<figure><figcaption>${side}</figcaption><img src="${side}-${shot.name}.png"></figure>`
            : `<figure><figcaption>${side}</figcaption>` +
              `<div class="none">${esc(shot.missing ?? `no ${side}`)}</div></figure>`;
    const rows = spec.shots
        .map(
            (s) =>
                `<h2>${esc(s.title)}</h2><div class="pair">${cell('before', s)}${cell('after', s)}</div>`,
        )
        .join('');
    const html = `<!DOCTYPE html><html><head><meta charset="utf-8"><style>
body{margin:8px;font:13px sans-serif;background:#fff}h2{font-size:13px;margin:8px 0 4px}
.pair{display:grid;grid-template-columns:1fr 1fr;gap:6px}
figure{margin:0}figcaption{font-size:11px;color:#666;text-transform:capitalize;margin-bottom:2px}
img{display:block;width:100%;max-height:420px;object-fit:contain;object-position:top;
  background:#f4f4f4;border:1px solid #ccc}
.none{height:260px;padding:0 16px;text-align:center;border:1px dashed #ccc;color:#999;
  display:flex;align-items:center;justify-content:center}
</style></head><body>${rows}</body></html>`;
    const file = join(dir, 'contact.html');
    writeFileSync(file, html);
    const browser = await launch(root);
    const page = await browser.newPage({
        viewport: { width: 900, height: 400 },
    });
    await page.goto(pathToFileURL(file).href);
    await page.screenshot({ path: join(dir, 'contact.png'), fullPage: true });
    await browser.close();
    rmSync(file);
}
