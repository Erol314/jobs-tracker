// One side's shots: log in, open each screen, find the marks, draw them and take the screenshot; <side>.json is the
// result every output (report, page, PR section, prune) reads.
import { writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { launch } from './browser.mjs';
import { sh } from './feature.mjs';
import { freePort, seed, serve, sideEnv } from './server.mjs';
import { afterTree, beforeTree } from './trees.mjs';

const EMAIL = 'demo@example.test';
const PASSWORD = 'demo-password';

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

async function shoot(f, browser, url, state, side, shot, ctx, screenshots) {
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
                path: join(f.dir, `${side}-${shot.name}.png`),
            });
        }
    } catch (error) {
        out.errors.push(error.message.split('\n')[0].slice(0, 200));
    } finally {
        await context.close();
    }
    return out;
}

/** Shoots every screen of one side; with screenshots, also writes <side>.json. */
export async function run(f, side, screenshots) {
    const { spec } = f;
    const tree = side === 'before' ? beforeTree(f) : afterTree(f);
    const port = await freePort();
    const env = sideEnv(tree.dir, port);
    const url = `http://127.0.0.1:${port}`;
    console.log(`${side}: ${tree.ref} on :${port}`);
    seed(f, tree.dir, env);
    const tinker = (php) =>
        sh('php', ['artisan', 'tinker', '--execute', php], {
            cwd: tree.dir,
            env,
        });
    const ctx = spec.setup
        ? spec.setup({ tinker, fixtures: join(f.dir, 'fixtures'), side })
        : {};
    const stop = await serve(tree.dir, env, port);
    const results = [];
    try {
        const browser = await launch(f.root);
        const state = await login(browser, url);
        for (const shot of spec.shots) {
            const r = await shoot(
                f,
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
            join(f.dir, `${side}.json`),
            JSON.stringify(result, null, 1),
        );
    return result;
}
