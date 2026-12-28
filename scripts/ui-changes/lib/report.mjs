// report.md and contact.png, from <side>.json.
import { existsSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { launch } from './browser.mjs';

/** A side's result, as `run` wrote it, or null before that side is shot. */
export const load = ({ dir }, side) => {
    const f = join(dir, `${side}.json`);
    return existsSync(f) ? JSON.parse(readFileSync(f, 'utf8')) : null;
};

/** One line per error and missing mark (starting with ❌), with what is on the page instead. */
export function problems(result) {
    const lines = [];
    for (const r of result.results) {
        for (const e of r.errors)
            lines.push(`❌ ${result.side} ${r.shot}: error: ${e}`);
        for (const m of r.marks.filter((x) => x.missing))
            lines.push(
                `❌ ${result.side} ${r.shot}: mark ${m.n} "${m.title}" not found (${m.missing})`,
            );
        if (r.candidates) {
            for (const [kind, list] of Object.entries(r.candidates))
                if (list.length)
                    lines.push(`   on the page, ${kind}: ${list.join(' | ')}`);
        }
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
    lines.push(...(all.length ? all : ['None.']), '', '## Marks', '');
    const fmt = (c) =>
        c ? `text ${c.text}, background ${c.background}` : 'not found';
    for (const shot of spec.shots) {
        for (const s of sides) {
            const r = s.results.find((x) => x.shot === shot.name);
            if (!r || r.skipped) continue;
            for (const m of r.marks)
                lines.push(
                    `- ${shot.name} ${s.side} #${m.n} ${m.title}: ${fmt(m.colours)}`,
                );
        }
    }
    writeFileSync(join(dir, 'report.md'), lines.join('\n') + '\n');
    return count;
}

/** One small image with every before/after pair: the only picture a reviewer needs to open. */
export async function contactSheet({ root, dir, spec }) {
    const esc = (s) => String(s).replace(/[&<>"]/g, '');
    const cell = (side, shot) =>
        existsSync(join(dir, `${side}-${shot.name}.png`))
            ? `<img src="${side}-${shot.name}.png">`
            : `<div class="none">no ${side}</div>`;
    const rows = spec.shots
        .map(
            (s) =>
                `<h2>${esc(s.title)}</h2><div class="pair">${cell('before', s)}${cell('after', s)}</div>`,
        )
        .join('');
    const html = `<!DOCTYPE html><html><head><meta charset="utf-8"><style>
body{margin:8px;font:13px sans-serif;background:#fff}h2{font-size:13px;margin:8px 0 4px}
.pair{display:grid;grid-template-columns:1fr 1fr;gap:6px}
img{width:100%;height:260px;object-fit:cover;object-position:top;border:1px solid #ccc}
.none{height:260px;border:1px dashed #ccc;color:#999;display:flex;align-items:center;justify-content:center}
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
