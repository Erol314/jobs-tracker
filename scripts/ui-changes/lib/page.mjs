// index.html: the before/after page, with each mark's notes, links to the code, the report and the changed files.
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { sh } from './feature.mjs';
import { load } from './report.mjs';

export function build(f) {
    const { root, dir, spec, base } = f;
    const esc = (s) =>
        String(s).replace(
            /[&<>"]/g,
            (c) =>
                ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c],
        );
    const ref = ({ file, find, label }) => {
        const lines = existsSync(join(root, file))
            ? readFileSync(join(root, file), 'utf8').split('\n')
            : [];
        const i = find ? lines.findIndex((l) => l.includes(find)) : 0;
        const line = Math.max(i, 0) + 1;
        return `<a href="vscode://file${join(root, file)}:${line}">${esc(label ?? `${file}:${line}`)}</a>`;
    };
    const img = (side, shot) =>
        existsSync(join(dir, `${side}-${shot.name}.png`))
            ? `<a href="${side}-${shot.name}.png" target="_blank"><img src="${side}-${shot.name}.png" alt="${side}"></a>`
            : `<div class="none">${esc(shot[side]?.missing ?? 'Not on this screen before.')}</div>`;
    const notes = (list, kind) =>
        (list ?? [])
            .map(
                (
                    m,
                ) => `<li><span class="n ${kind}">${m.n}</span><div><b>${esc(m.title)}</b><p>${esc(m.text ?? '')}</p>
        ${(m.code ?? []).length ? `<p class="code">${m.code.map(ref).join(' · ')}</p>` : ''}</div></li>`,
            )
            .join('');
    const range = `${base}...HEAD`;
    const stat = sh('git', [
        'diff',
        '--stat',
        range,
        '--',
        '.',
        ':!package-lock.json',
    ]);
    const files = sh('git', [
        'diff',
        '--name-status',
        range,
        '--',
        '.',
        ':!package-lock.json',
    ])
        .split('\n')
        .filter(Boolean)
        .map((l) => l.split('\t'))
        .map(
            ([s, f]) =>
                `<li><span class="st st-${s[0]}">${s[0] === 'A' ? 'new' : s[0] === 'D' ? 'deleted' : 'changed'}</span> ${s[0] === 'D' ? esc(f) : ref({ file: f, label: f })}</li>`,
        )
        .join('');
    const rep = existsSync(join(dir, 'report.md'))
        ? readFileSync(join(dir, 'report.md'), 'utf8')
        : '';
    const html = `<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>${esc(spec.title)} · before / after</title>
<style>
body{font:15px/1.5 system-ui,sans-serif;margin:0;background:#f6f5f2;color:#1c1b19}
main{max-width:1500px;margin:auto;padding:24px}
h1{margin:0}h2{margin:40px 0 4px}.meta{color:#666}
.pair{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-top:12px}
.col h3{margin:0 0 6px;font-size:14px;text-transform:uppercase;letter-spacing:.05em}
.before h3{color:#b45309}.after h3{color:#1d4ed8}
img{width:100%;border:1px solid #ddd;border-radius:8px;background:white}
.none{border:2px dashed #ccc;border-radius:8px;padding:40px;text-align:center;color:#888}
ul.notes{list-style:none;padding:0;margin:8px 0}ul.notes li{display:flex;gap:10px;margin:10px 0}
ul.notes p{margin:2px 0}.n{flex:none;width:26px;height:26px;border-radius:50%;color:white;font-weight:bold;
display:flex;align-items:center;justify-content:center}.n.before{background:#d97706}.n.after{background:#2563eb}
.code{font:13px ui-monospace,monospace}a{color:#1d4ed8}
.summary{background:white;border:1px solid #ddd;border-radius:8px;padding:12px 20px}
pre{background:white;border:1px solid #ddd;border-radius:8px;padding:12px;overflow:auto;font-size:13px}
.st{display:inline-block;width:62px;font-size:12px;font-weight:bold}.st-A{color:#15803d}.st-M{color:#b45309}.st-D{color:#b91c1c}
.files{list-style:none;padding:0;font:13px ui-monospace,monospace}
</style></head><body><main>
<h1>${esc(spec.title)}</h1>
<p class="meta">${['before', 'after']
        .map((s) => load(f, s))
        .filter(Boolean)
        .map((s) => `${s.side}: <b>${esc(s.ref)}</b>`)
        .join(' · ')} · demo data</p>
<div class="summary">${spec.summary ?? ''}</div>
${spec.shots
    .map(
        (s) => `
<h2>${esc(s.title)}</h2><p class="meta">${esc(s.description ?? '')}</p>
<div class="pair">
 <div class="col before"><h3>Before</h3>${img('before', s)}<ul class="notes">${notes(s.before?.marks, 'before')}</ul></div>
 <div class="col after"><h3>After</h3>${img('after', s)}<ul class="notes">${notes(s.after?.marks, 'after')}</ul></div>
</div>`,
    )
    .join('')}
<h2>Report</h2><pre>${esc(rep)}</pre>
<h2>Files</h2><ul class="files">${files}</ul>
<pre>${esc(stat)}</pre>
</main></body></html>`;
    writeFileSync(join(dir, 'index.html'), html);
}
