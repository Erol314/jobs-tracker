#!/usr/bin/env node
// Before/after screenshots of a UI change on the demo database, with numbered marks, a text report and one contact
// sheet. See scripts/ui-changes/README.md.
//
//   node scripts/ui-changes/capture.mjs <feature> [step] [side]
//
// <feature> is ui-changes/<feature>/spec.mjs in the repo you run it from (any worktree). Steps:
//   all (default)  before + after + report + contact sheet + index.html
//   check [side]   load every shot and find every mark, no screenshots (side: after (default), before, both)
//   before | after shoot one side;  report | build  rebuild report.md / contact.png / index.html from what is there
//   clean          remove the cached "before" worktrees of this repo
//   prune [--dry-run]  trash old pages of merged branches, keeping $UI_CHANGES_KEEP (default 15, 0 = off); also runs
//                  after every page build
// "before" runs in its own worktree of the spec's base (default origin/main), cached per commit, so the current tree
// can be dirty and the live app is never touched. Every side gets its own free port and its own demo database.
// Exit code 1 when a page fails or a mark is missing; report.md says what was found instead.
import { execFileSync, spawn } from 'node:child_process';
import {
    copyFileSync,
    cpSync,
    existsSync,
    lstatSync,
    mkdirSync,
    readdirSync,
    readFileSync,
    realpathSync,
    rmSync,
    statSync,
    symlinkSync,
    unlinkSync,
    writeFileSync,
} from 'node:fs';
import { createServer } from 'node:net';
import { homedir } from 'node:os';
import { basename, join } from 'node:path';
import { pathToFileURL } from 'node:url';

const sh = (cmd, args, opts = {}) =>
    (execFileSync(cmd, args, { encoding: 'utf8', ...opts }) ?? '').trim();
const ROOT = sh('git', ['rev-parse', '--show-toplevel']);
const { chromium, selectors } = await import(
    pathToFileURL(join(ROOT, 'node_modules/playwright/index.mjs')).href
);
// This app marks elements with data-test="…": page.getByTestId('verdict') finds them.
selectors.setTestIdAttribute('data-test');

/** Playwright's own browser, or the newest Chromium installed for another Playwright version. */
async function launch() {
    try {
        return await chromium.launch();
    } catch (error) {
        const cache = join(homedir(), '.cache/ms-playwright');
        const dir = existsSync(cache)
            ? readdirSync(cache)
                  .filter((d) => /^chromium-\d+$/.test(d))
                  .sort((x, y) => Number(x.slice(9)) - Number(y.slice(9)))
                  .pop()
            : null;
        if (!dir) throw error;
        return chromium.launch({
            executablePath: join(cache, dir, 'chrome-linux64/chrome'),
            args: ['--headless=new'],
        });
    }
}
const EMAIL = 'demo@example.test';
const PASSWORD = 'demo-password';
const CACHE = join(
    process.env.XDG_CACHE_HOME ?? join(homedir(), '.cache'),
    'ui-changes',
);

const [feature, step = 'all', sideArg = 'after'] = process.argv.slice(2);
if (!feature) {
    console.error(
        'Usage: node scripts/ui-changes/capture.mjs <feature> [step] [side], or prune [--dry-run]; see the header',
    );
    process.exit(2);
}

// How many pages prune keeps; 0 turns it off.
const KEEP = Number(process.env.UI_CHANGES_KEEP || 15);
if (!Number.isInteger(KEEP) || KEEP < 0) {
    console.error(
        `UI_CHANGES_KEEP must be a whole number, 0 or more (got "${process.env.UI_CHANGES_KEEP}")`,
    );
    process.exit(2);
}

/**
 * Keep ui-changes/ to KEEP pages: every page whose branch has no merged PR (open, unpushed, or unknown), then the most
 * recently changed pages of merged branches; the rest go to the trash. Nothing is removed when gh fails.
 */
async function prune(dryRun) {
    if (KEEP === 0) return;
    const root = join(ROOT, 'ui-changes');
    let prs;
    try {
        prs = JSON.parse(
            sh(
                'gh',
                [
                    'pr',
                    'list',
                    '--state',
                    'all',
                    '--limit',
                    '1000',
                    '--json',
                    'headRefName,state',
                ],
                {
                    cwd: ROOT,
                    stdio: ['ignore', 'pipe', 'ignore'],
                },
            ),
        );
    } catch {
        console.log('prune: gh failed, nothing removed');
        return;
    }
    const merged = new Set(
        prs.filter((p) => p.state === 'MERGED').map((p) => p.headRefName),
    );
    for (const p of prs) if (p.state === 'OPEN') merged.delete(p.headRefName);

    const pages = [];
    for (const name of readdirSync(root)) {
        const dir = join(root, name);
        if (!existsSync(join(dir, 'spec.mjs'))) continue;
        // spec.branch for pages without after.json or shot on a detached HEAD, else the branch after.json was shot on
        const spec = (await import(pathToFileURL(join(dir, 'spec.mjs')).href))
            .default;
        const after = join(dir, 'after.json');
        const ref = existsSync(after)
            ? JSON.parse(readFileSync(after, 'utf8')).ref?.split(' ')[0]
            : null;
        const branch = spec.branch ?? (ref === 'HEAD' ? null : ref);
        const changed = Math.max(
            ...readdirSync(dir, { recursive: true }).map(
                (f) => statSync(join(dir, f)).mtimeMs,
            ),
        );
        pages.push({ name, dir, done: merged.has(branch), changed });
    }
    const open = pages.filter((p) => !p.done).length;
    if (open > KEEP)
        console.log(
            `prune: ${open} pages of unmerged branches, more than ${KEEP}; keeping them all`,
        );
    const old = pages
        .filter((p) => p.done)
        .sort((x, y) => y.changed - x.changed)
        .slice(Math.max(KEEP - open, 0));
    for (const p of old) {
        if (!dryRun) sh('gio', ['trash', p.dir]);
        console.log(
            `${dryRun ? 'would trash' : 'trashed'} ui-changes/${p.name}`,
        );
    }
}

if (feature === 'prune' || step === 'prune') {
    await prune(process.argv.includes('--dry-run'));
    process.exit(0);
}

if (feature === 'clean' || step === 'clean') {
    for (const line of sh('git', ['worktree', 'list', '--porcelain']).split(
        '\n',
    )) {
        const path = line.startsWith('worktree ') ? line.slice(9) : '';
        if (path.startsWith(CACHE)) {
            sh('git', ['worktree', 'remove', '--force', path]);
            console.log(`removed ${path}`);
        }
    }
    sh('git', ['worktree', 'prune']);
    process.exit(0);
}

const DIR = join(ROOT, 'ui-changes', feature);
const spec = (await import(pathToFileURL(join(DIR, 'spec.mjs')).href)).default;
const base = spec.base ?? 'origin/main';

if (step === 'pr') {
    const { prImages } = await import('./pr-images.mjs');
    console.log(prImages(DIR, spec));
    process.exit(0);
}

// ---------------------------------------------------------------- sides

const freePort = () =>
    new Promise((resolve) => {
        const s = createServer();
        s.listen(0, '127.0.0.1', () => {
            const { port } = s.address();
            s.close(() => resolve(port));
        });
    });

function link(from, to) {
    if (!existsSync(to)) symlinkSync(realpathSync(from), to);
}

/**
 * The "before" tree's vendor/: this tree's packages, linked one by one, but its own composer/ autoloader. A linked
 * vendor/ as a whole autoloads App\ from this tree's app/ (Composer resolves the link), so "before" would run the
 * branch's PHP against the base's database.
 */
function vendorFor(dir) {
    const vendor = join(dir, 'vendor');
    if (existsSync(vendor) && lstatSync(vendor).isSymbolicLink())
        unlinkSync(vendor); // left by an older kit
    if (existsSync(join(vendor, 'composer/autoload_real.php'))) return;
    const from = realpathSync(join(ROOT, 'vendor'));
    rmSync(vendor, { recursive: true, force: true });
    mkdirSync(vendor);
    for (const name of readdirSync(from)) {
        if (name !== 'composer' && name !== 'autoload.php')
            symlinkSync(join(from, name), join(vendor, name));
    }
    cpSync(join(from, 'composer'), join(vendor, 'composer'), {
        recursive: true,
    });
    copyFileSync(join(from, 'autoload.php'), join(vendor, 'autoload.php'));
    sh('composer', ['dump-autoload', '--quiet'], { cwd: dir });
}

/** The "before" tree: a cached worktree of the base commit, with node_modules linked, vendor/ shared and assets built. */
function beforeTree() {
    const sha = sh('git', ['rev-parse', base]);
    // Named after the main checkout, so every worktree of the repo shares the cache.
    const repo = basename(
        join(realpathSync(sh('git', ['rev-parse', '--git-common-dir'])), '..'),
    );
    const dir = join(CACHE, `${repo}-${sha.slice(0, 12)}`);
    const known = sh('git', ['worktree', 'list', '--porcelain']).includes(
        `worktree ${dir}\n`,
    );
    if (!known) {
        sh('git', ['worktree', 'prune']);
        rmSync(dir, { recursive: true, force: true });
        mkdirSync(CACHE, { recursive: true });
        sh('git', ['worktree', 'add', '--detach', dir, sha]);
    }
    link(join(ROOT, 'node_modules'), join(dir, 'node_modules'));
    vendorFor(dir);
    if (!existsSync(join(dir, '.env')))
        copyFileSync(join(ROOT, '.env'), join(dir, '.env'));
    if (!existsSync(join(dir, 'public/build/manifest.json'))) {
        console.log(`before: building assets of ${sha.slice(0, 7)}`);
        sh('npx', ['vp', 'build'], { cwd: dir, stdio: 'ignore' });
    }
    const lockDiffers =
        readFileSync(join(dir, 'composer.lock'), 'utf8') !==
        readFileSync(join(ROOT, 'composer.lock'), 'utf8');
    if (lockDiffers)
        console.warn(
            "before: composer.lock differs from this tree; it runs with this tree's vendor/",
        );
    return { dir, ref: `${base} ${sha.slice(0, 7)}` };
}

function afterTree() {
    // With a Vite dev server for this tree (public/hot) the pages use it; otherwise build the assets.
    if (!existsSync(join(ROOT, 'public/hot'))) {
        console.log('after: building assets');
        sh('npx', ['vp', 'build'], { cwd: ROOT, stdio: 'ignore' });
    }
    const dirty = sh('git', ['status', '--porcelain', '--untracked-files=no'])
        ? ' + uncommitted changes'
        : '';
    return {
        dir: ROOT,
        ref: `${sh('git', ['rev-parse', '--abbrev-ref', 'HEAD'])} ${sh('git', ['rev-parse', '--short', 'HEAD'])}${dirty}`,
    };
}

function sideEnv(dir, port) {
    return {
        ...process.env,
        DB_CONNECTION: 'demo',
        DEMO_DATABASE: join(dir, 'database/demo.sqlite'),
        APP_URL: `http://127.0.0.1:${port}`,
        SESSION_COOKIE: 'jobs_tracker_ui_changes_session',
    };
}

/** demo:reset, then the spec's named states; a base without demo:state gets them from this tree's code. */
function seed(dir, env) {
    const artisan = (cwd, ...a) =>
        sh('php', ['artisan', ...a], { cwd, env, stdio: 'pipe' });
    artisan(dir, 'demo:reset');
    if (!spec.seed?.length) return;
    try {
        artisan(dir, 'demo:state', ...spec.seed);
    } catch (error) {
        if (dir === ROOT) throw error;
        console.warn(
            "before: base has no demo:state for these states; adding them with this tree's code",
        );
        artisan(ROOT, 'demo:state', ...spec.seed);
    }
}

async function serve(dir, env, port) {
    const server = spawn(
        'php',
        [
            'artisan',
            'serve',
            '--host=127.0.0.1',
            `--port=${port}`,
            '--no-reload',
        ],
        { cwd: dir, env, stdio: 'ignore', detached: true },
    );
    for (let i = 0; i < 100; i++) {
        try {
            if ((await fetch(`http://127.0.0.1:${port}/login`)).ok) break;
        } catch {
            // not up yet
        }
        await new Promise((r) => setTimeout(r, 200));
    }
    return () => {
        try {
            if (server.pid) process.kill(-server.pid);
        } catch {
            // already gone
        }
    };
}

// ---------------------------------------------------------------- shots

const opt = (shot, side, key) => shot[side]?.[key] ?? shot[key];

async function login(browser, url) {
    const context = await browser.newContext({ baseURL: url });
    const page = await context.newPage();
    await page.goto('/login');
    const usePassword = page.getByRole('button', {
        name: 'Use your password instead',
    });
    if (await usePassword.isVisible()) await usePassword.click();
    await page.fill('input[name=email]', EMAIL);
    await page.fill('input[name=password]', PASSWORD);
    await page.click('button[type=submit]');
    await page.waitForURL((u) => !u.pathname.startsWith('/login'));
    const state = await context.storageState();
    await context.close();
    return state;
}

/** What is on the page instead, so a missing mark can be fixed in one try. */
const candidates = (page) =>
    page.evaluate(() => {
        const seen = (el) => {
            const r = el.getBoundingClientRect();
            return r.width > 0 && r.height > 0;
        };
        const text = (el) => el.textContent.trim().replace(/\s+/g, ' ');
        const pick = (sel, fn = text) => [
            ...new Set(
                [...document.querySelectorAll(sel)]
                    .filter(seen)
                    .map(fn)
                    .filter((t) => t && t.length < 60),
            ),
        ];
        return {
            'data-test': pick('[data-test]', (el) =>
                el.getAttribute('data-test'),
            ).slice(0, 25),
            buttons: pick('button, [role=button], a').slice(0, 25),
            badges: pick('[data-slot=badge]').slice(0, 15),
            headings: pick('h1, h2, h3').slice(0, 10),
        };
    });

const colours = (locator) =>
    locator.evaluate((el) => {
        const s = getComputedStyle(el);
        return {
            text: s.color,
            background: s.backgroundColor,
            border: s.borderColor,
        };
    });

async function drawMark(page, box, n, color) {
    await page.evaluate(
        ({ box, n, color }) => {
            const d = document.createElement('div');
            Object.assign(d.style, {
                position: 'absolute',
                left: `${box.x + window.scrollX - 4}px`,
                top: `${box.y + window.scrollY - 4}px`,
                width: `${box.width + 8}px`,
                height: `${box.height + 8}px`,
                border: `3px solid ${color}`,
                borderRadius: '8px',
                zIndex: 99999,
                pointerEvents: 'none',
                boxSizing: 'border-box',
            });
            const b = document.createElement('div');
            b.textContent = n;
            Object.assign(b.style, {
                position: 'absolute',
                left: '-14px',
                top: '-14px',
                width: '26px',
                height: '26px',
                borderRadius: '50%',
                background: color,
                color: 'white',
                font: 'bold 14px sans-serif',
                display: 'flex',
                alignItems: 'center',
                justifyContent: 'center',
            });
            d.appendChild(b);
            document.body.appendChild(d);
        },
        { box, n, color },
    );
}

// A tall viewport instead of fullPage: the app scrolls inside its own panel, and embedded PDF viewers go blank in
// stitched screenshots. Heights in vh are frozen first, or they would grow with the window.
const fitHeight = (page) =>
    page.evaluate(() => {
        const all = [...document.querySelectorAll('*')];
        for (const el of all) {
            if (
                /\bh-\[\d+vh\]|max-h-\[\d+vh\]/.test(
                    el.getAttribute('class') ?? '',
                )
            ) {
                el.style.height = `${el.getBoundingClientRect().height}px`;
                el.style.maxHeight = 'none';
            }
        }
        let most = document.documentElement.scrollHeight - window.innerHeight;
        for (const el of all) {
            const o = getComputedStyle(el).overflowY;
            if (
                (o === 'auto' || o === 'scroll') &&
                !el.closest('.docx-wrapper') &&
                !/vh\]/.test(el.getAttribute('class') ?? '')
            ) {
                most = Math.max(most, el.scrollHeight - el.clientHeight);
                el.scrollTop = 0;
            }
        }
        window.scrollTo(0, 0);
        return most;
    });

async function shoot(browser, url, state, side, shot, ctx, screenshots) {
    const s = shot[side];
    const out = { shot: shot.name, side, marks: [], errors: [] };
    const target = opt(shot, side, 'url');
    if (s === null || !target) return { ...out, skipped: true };
    const viewport = opt(shot, side, 'viewport') ?? {
        width: 1400,
        height: 900,
    };
    const context = await browser.newContext({
        baseURL: url,
        storageState: state,
        viewport,
    });
    const storage = {
        appearance: opt(shot, side, 'mode') ?? 'light',
        ...opt(shot, side, 'storage'),
    };
    await context.addCookies([
        { name: 'appearance', value: storage.appearance, url },
    ]);
    await context.addInitScript((pairs) => {
        for (const [k, v] of Object.entries(pairs)) localStorage.setItem(k, v);
    }, storage);
    const page = await context.newPage();
    page.on('console', (m) => {
        if (m.type() === 'error') out.errors.push(m.text().slice(0, 200));
    });
    page.on('pageerror', (e) => out.errors.push(e.message.slice(0, 200)));
    try {
        const response = await page.goto(
            typeof target === 'function' ? target(ctx) : target,
        );
        if (response && response.status() >= 400)
            out.errors.push(`HTTP ${response.status()} for ${page.url()}`);
        await page.waitForLoadState('networkidle');
        const act = opt(shot, side, 'act');
        if (act) await act(page, ctx);
        await page.waitForTimeout(800);
        if (screenshots) {
            const extra = await fitHeight(page);
            await page.setViewportSize({
                width: viewport.width,
                height: Math.min(viewport.height + Math.max(extra, 0), 5000),
            });
            await page.waitForTimeout(1500);
        }
        for (const m of s?.marks ?? []) {
            const mark = { n: m.n, title: m.title };
            try {
                const loc = m.on(page).first();
                await loc.waitFor({ state: 'visible', timeout: 3000 });
                mark.box = await loc.boundingBox();
                mark.colours = await colours(loc);
            } catch (error) {
                mark.missing = error.message.split('\n')[0].slice(0, 160);
            }
            out.marks.push(mark);
        }
        if (out.marks.some((m) => m.missing))
            out.candidates = await candidates(page);
        if (screenshots) {
            const color = side === 'before' ? '#d97706' : '#2563eb';
            for (const m of out.marks)
                if (m.box) await drawMark(page, m.box, m.n, color);
            await page.screenshot({
                path: join(DIR, `${side}-${shot.name}.png`),
            });
        }
    } catch (error) {
        out.errors.push(error.message.split('\n')[0].slice(0, 200));
    } finally {
        await context.close();
    }
    return out;
}

async function run(side, screenshots) {
    const tree = side === 'before' ? beforeTree() : afterTree();
    const port = await freePort();
    const env = sideEnv(tree.dir, port);
    const url = `http://127.0.0.1:${port}`;
    console.log(`${side}: ${tree.ref} on :${port}`);
    seed(tree.dir, env);
    const tinker = (php) =>
        sh('php', ['artisan', 'tinker', '--execute', php], {
            cwd: tree.dir,
            env,
        });
    const ctx = spec.setup
        ? spec.setup({ tinker, fixtures: join(DIR, 'fixtures'), side })
        : {};
    const stop = await serve(tree.dir, env, port);
    const results = [];
    try {
        const browser = await launch();
        const state = await login(browser, url);
        for (const shot of spec.shots) {
            const r = await shoot(
                browser,
                url,
                state,
                side,
                shot,
                ctx,
                screenshots,
            );
            const missing = r.marks.filter((m) => m.missing).length;
            console.log(
                `${r.skipped ? '–' : missing || r.errors.length ? '❌' : '✅'} ${side} ${shot.name}` +
                    (r.skipped
                        ? ' (not on this side)'
                        : `: ${r.marks.length - missing}/${r.marks.length} marks, ${r.errors.length} errors`),
            );
            results.push(r);
        }
        await browser.close();
    } finally {
        stop();
        spec.cleanup?.({ tinker, ctx, side });
    }
    const result = {
        side,
        ref: tree.ref,
        results,
        at: new Date().toISOString(),
    };
    if (screenshots)
        writeFileSync(
            join(DIR, `${side}.json`),
            JSON.stringify(result, null, 1),
        );
    return result;
}

// ---------------------------------------------------------------- report

const load = (side) => {
    const f = join(DIR, `${side}.json`);
    return existsSync(f) ? JSON.parse(readFileSync(f, 'utf8')) : null;
};

function problems(result) {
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

function report(sides) {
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
    writeFileSync(join(DIR, 'report.md'), lines.join('\n') + '\n');
    return count;
}

/** One small image with every before/after pair: the only picture a reviewer needs to open. */
async function contactSheet() {
    const esc = (s) => String(s).replace(/[&<>"]/g, '');
    const cell = (side, shot) =>
        existsSync(join(DIR, `${side}-${shot.name}.png`))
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
    const file = join(DIR, 'contact.html');
    writeFileSync(file, html);
    const browser = await launch();
    const page = await browser.newPage({
        viewport: { width: 900, height: 400 },
    });
    await page.goto(pathToFileURL(file).href);
    await page.screenshot({ path: join(DIR, 'contact.png'), fullPage: true });
    await browser.close();
    rmSync(file);
}

function build() {
    const esc = (s) =>
        String(s).replace(
            /[&<>"]/g,
            (c) =>
                ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c],
        );
    const ref = ({ file, find, label }) => {
        const lines = existsSync(join(ROOT, file))
            ? readFileSync(join(ROOT, file), 'utf8').split('\n')
            : [];
        const i = find ? lines.findIndex((l) => l.includes(find)) : 0;
        const line = Math.max(i, 0) + 1;
        return `<a href="vscode://file${join(ROOT, file)}:${line}">${esc(label ?? `${file}:${line}`)}</a>`;
    };
    const img = (side, shot) =>
        existsSync(join(DIR, `${side}-${shot.name}.png`))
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
    const rep = existsSync(join(DIR, 'report.md'))
        ? readFileSync(join(DIR, 'report.md'), 'utf8')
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
        .map((s) => load(s))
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
    writeFileSync(join(DIR, 'index.html'), html);
}

async function finish() {
    const sides = ['before', 'after'].map(load).filter(Boolean);
    const count = report(sides);
    await contactSheet();
    build();
    console.log(
        `\n${count ? `${count} problem(s)` : 'No problems'}. Report: ${join(DIR, 'report.md')}\nContact sheet: ${join(DIR, 'contact.png')}\nPage: ${join(DIR, 'index.html')}`,
    );
    return count;
}

// ---------------------------------------------------------------- main

let failed = 0;
if (step === 'check') {
    const sides = sideArg === 'both' ? ['before', 'after'] : [sideArg];
    for (const side of sides) {
        const result = await run(side, false);
        const lines = problems(result);
        failed += lines.filter((l) => l.startsWith('❌')).length;
        for (const l of lines) console.log(l);
    }
    console.log(
        failed
            ? `\n${failed} problem(s).`
            : '\nAll shots load and every mark is found.',
    );
} else {
    if (step === 'all' || step === 'before') await run('before', true);
    if (step === 'all' || step === 'after') await run('after', true);
    failed = await finish();
    await prune(false);
}
process.exit(failed ? 1 : 0);
