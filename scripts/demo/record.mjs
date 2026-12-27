#!/usr/bin/env node
// Records a demo video of one scenario against the demo database (sample data only, never the owner's).
//
//   node scripts/demo/record.mjs <scenario> [--label=after] [--no-reset]
//
// 1. php artisan demo:reset (unless --no-reset), 2. serves the app on http://127.0.0.1:8001 with DB_CONNECTION=demo
// (or reuses one already there), 3. logs in as the demo user, 4. runs scripts/demo/scenarios/<scenario>.mjs with
// captions and a visible cursor, 5. writes storage/app/demo-videos/<scenario>-<label>-<time>.mp4 (git-ignored) and a
// .results.md with the scenario's checks. Exits 1 when a check fails. Needs the assets: `npm run dev` or `npm run build`.
import { execFileSync, spawn } from 'node:child_process';
import {
    existsSync,
    mkdirSync,
    readdirSync,
    rmSync,
    writeFileSync,
} from 'node:fs';
import { homedir, tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { chromium } from 'playwright';

const ROOT = resolve(import.meta.dirname, '../..');
const BASE = 'http://127.0.0.1:8001';
const DEMO_ENV = {
    ...process.env,
    DB_CONNECTION: 'demo',
    APP_URL: BASE,
    // Own cookie, so a demo login never replaces the session of the real app in the same browser.
    SESSION_COOKIE: 'jobs_tracker_demo_session',
};
const EMAIL = 'demo@example.test';
const PASSWORD = 'demo-password';

const args = process.argv.slice(2);
const scenario = args.find((a) => !a.startsWith('--'));
const label = args.find((a) => a.startsWith('--label='))?.slice(8) ?? 'after';
if (!scenario) {
    const list = readdirSync(join(ROOT, 'scripts/demo/scenarios')).map((f) =>
        f.replace(/\.mjs$/, ''),
    );
    console.error(
        `Usage: node scripts/demo/record.mjs <scenario> [--label=after] [--no-reset]\nScenarios: ${list.join(', ')}`,
    );
    process.exit(2);
}
if (
    !existsSync(join(ROOT, 'public/hot')) &&
    !existsSync(join(ROOT, 'public/build/manifest.json'))
) {
    console.error('No assets: run `npm run dev` (or `npm run build`) first.');
    process.exit(2);
}

const artisan = (...a) =>
    execFileSync('php', ['artisan', ...a], {
        cwd: ROOT,
        env: DEMO_ENV,
        encoding: 'utf8',
    });
// Reads the demo database: "check the data, not only the screen".
const php = (expression) =>
    JSON.parse(
        artisan('tinker', '--execute', `echo json_encode(${expression});`)
            .trim()
            .split('\n')
            .pop(),
    );

if (!args.includes('--no-reset')) {
    artisan('demo:reset');
}

const up = async () => {
    try {
        return (await fetch(`${BASE}/login`)).ok;
    } catch {
        return false;
    }
};
let server = null;
if (!(await up())) {
    server = spawn(
        'php',
        ['artisan', 'serve', '--host=127.0.0.1', '--port=8001', '--no-reload'],
        {
            cwd: ROOT,
            env: DEMO_ENV,
            stdio: 'ignore',
        },
    );
    for (let i = 0; i < 50 && !(await up()); i++) {
        await new Promise((r) => setTimeout(r, 200));
    }
}

// Playwright's own browser when installed (`npx playwright install chromium`), else the newest one in its cache.
const launch = async () => {
    try {
        return await chromium.launch();
    } catch (error) {
        const cache = join(homedir(), '.cache/ms-playwright');
        const found = existsSync(cache)
            ? readdirSync(cache)
                  .filter((d) => /^chromium-\d+$/.test(d))
                  .sort((a, b) => Number(b.slice(9)) - Number(a.slice(9)))
                  .map((d) => join(cache, d, 'chrome-linux64/chrome'))
                  .find(existsSync)
            : undefined;
        if (!found) {
            throw error;
        }
        return chromium.launch({ executablePath: found });
    }
};

const size = { width: 1280, height: 800 };
const rawDir = join(tmpdir(), `demo-video-${process.pid}`);
const browser = await launch();
const context = await browser.newContext({
    baseURL: BASE,
    viewport: size,
    recordVideo: { dir: rawDir, size },
});
// Headless videos show no mouse: draw a cursor that follows it and pulses on click.
await context.addInitScript(() => {
    addEventListener('DOMContentLoaded', () => {
        const dot = document.createElement('div');
        dot.style.cssText =
            'position:fixed;z-index:2147483647;width:18px;height:18px;margin:-9px 0 0 -9px;border-radius:50%;' +
            'background:rgba(239,68,68,.45);border:2px solid rgba(185,28,28,.9);pointer-events:none;transition:transform .1s;left:-50px';
        document.body.append(dot);
        addEventListener(
            'mousemove',
            (e) =>
                Object.assign(dot.style, {
                    left: `${e.clientX}px`,
                    top: `${e.clientY}px`,
                }),
            true,
        );
        addEventListener(
            'mousedown',
            () => (dot.style.transform = 'scale(1.6)'),
            true,
        );
        addEventListener('mouseup', () => (dot.style.transform = ''), true);
    });
});
const page = await context.newPage();

const results = [];
const helpers = {
    page,
    php,
    pause: (ms = 1200) => page.waitForTimeout(ms),
    typeSlowly: (text) => page.keyboard.type(text, { delay: 140 }),
    // A caption bar at the bottom of the video; it stays until the next one.
    caption: async (text, ms = 1500) => {
        await page.evaluate((t) => {
            let bar = document.getElementById('demo-caption');
            if (!bar) {
                bar = document.createElement('div');
                bar.id = 'demo-caption';
                bar.style.cssText =
                    'position:fixed;z-index:2147483646;left:50%;bottom:24px;transform:translateX(-50%);max-width:80%;' +
                    'padding:10px 18px;border-radius:10px;background:rgba(15,23,42,.88);color:#fff;font:500 18px/1.4 system-ui;' +
                    'text-align:center;pointer-events:none';
                document.body.append(bar);
            }
            bar.textContent = t;
        }, text);
        await page.waitForTimeout(ms);
    },
    check: (name, ok, detail = '') => {
        results.push({ name, ok: Boolean(ok), detail });
        console.log(
            `${ok ? 'ok  ' : 'FAIL'} ${name}${detail ? ` (${detail})` : ''}`,
        );
    },
};

let failure = null;
try {
    await page.goto('/login');
    await page.click('text=Use your password instead');
    await page.fill('input[name=email]', EMAIL);
    await page.fill('input[name=password]', PASSWORD);
    await page.click('button[type=submit]');
    await page.waitForURL((u) => !u.pathname.startsWith('/login'));
    const { default: run } = await import(
        join(ROOT, 'scripts/demo/scenarios', `${scenario}.mjs`)
    );
    await run(helpers);
} catch (error) {
    failure = error;
    helpers.check(
        'scenario ran to the end',
        false,
        error.message.split('\n')[0],
    );
}
const raw = await page.video()?.path();
await context.close();
await browser.close();
server?.kill();

const outDir = join(ROOT, 'storage/app/demo-videos');
mkdirSync(outDir, { recursive: true });
const stamp = new Date()
    .toISOString()
    .slice(0, 16)
    .replace(/[-:]/g, '')
    .replace('T', '-');
const base = join(outDir, `${scenario}-${label}-${stamp}`);
let video = `${base}.webm`;
try {
    execFileSync('ffmpeg', [
        '-loglevel',
        'error',
        '-y',
        '-i',
        raw,
        '-c:v',
        'libx264',
        '-crf',
        '26',
        '-pix_fmt',
        'yuv420p',
        '-movflags',
        '+faststart',
        `${base}.mp4`,
    ]);
    video = `${base}.mp4`;
} catch {
    execFileSync('cp', [raw, video]);
}
rmSync(rawDir, { recursive: true, force: true });

const passed = results.every((r) => r.ok);
writeFileSync(
    `${base}.results.md`,
    `# ${scenario} (${label})\n\nVideo: ${video.slice(ROOT.length + 1)}\n\n` +
        results
            .map(
                (r) =>
                    `- ${r.ok ? '✅' : '❌'} ${r.name}${r.detail ? `: ${r.detail}` : ''}`,
            )
            .join('\n') +
        '\n',
);
console.log(
    `\n${passed ? 'All checks passed.' : 'Some checks FAILED.'}\nVideo: ${video}\nResults: ${base}.results.md`,
);
if (failure) {
    console.error(failure);
}
process.exit(passed ? 0 : 1);
