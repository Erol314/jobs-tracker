// One side's shots: log in, open each screen, run the checks (lib/checks/) and take the screenshot; <side>.json is
// the result every output (report, page, PR section, prune) reads.
import { writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { launch } from './browser.mjs';
import { checks } from './checks/index.mjs';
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
    // DEMO_MODE signs every visitor in by itself: /login leads to the board
    if (new URL(page.url()).pathname.startsWith('/login')) {
        await signIn(page);
    }
    const state = await context.storageState();
    await context.close();
    return state;
}

async function signIn(page) {
    const usePassword = page.getByRole('button', {
        name: 'Use your password instead',
    });
    if (await usePassword.isVisible()) await usePassword.click();
    await page.fill('input[name=email]', EMAIL);
    await page.fill('input[name=password]', PASSWORD);
    await page.click('button[type=submit]');
    await page.waitForURL((u) => !u.pathname.startsWith('/login'));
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
    const out = { shot: shot.name, side, errors: [] };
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
    const theme = opt(shot, side, 'theme');
    await context.addCookies([
        { name: 'appearance', value: storage.appearance, url },
        ...(theme ? [{ name: 'theme', value: theme, url }] : []),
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
        // fit: false keeps the window size, so sticky bars and other viewport-bound UI show where they stick.
        if (screenshots && opt(shot, side, 'fit') !== false) {
            const extra = await fitHeight(page);
            await page.setViewportSize({
                width: viewport.width,
                height: Math.min(viewport.height + Math.max(extra, 0), 5000),
            });
            await page.waitForTimeout(1500);
        }
        for (const check of checks)
            Object.assign(out, await check.run(page, { shot, side }));
        if (screenshots) {
            for (const check of checks) await check.draw?.(page, out, side);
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
            const failed =
                r.errors.length ||
                checks.some((c) =>
                    c.problems(r, side).some((l) => l.startsWith('❌')),
                );
            const status = [
                ...checks.map((c) => c.status?.(r)).filter(Boolean),
                `${r.errors.length} errors`,
            ].join(', ');
            console.log(
                `${r.skipped ? '–' : failed ? '❌' : '✅'} ${side} ${shot.name}` +
                    (r.skipped ? ' (not on this side)' : `: ${status}`),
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
