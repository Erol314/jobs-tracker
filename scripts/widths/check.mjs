// Every page at phone, tablet and laptop widths, and in every theme at 320 px: fails when something sticks out past
// the right edge of the screen (the page scrolls sideways, or a part of it is cut off). Sideways-scrolling parts,
// such as the board's lanes, may be wider. Demo database only. `npm run widths`; `npm run widths -- board` for the
// pages whose url contains "board". In each theme it also checks the rules of its look (resources/js/themes/<id>/
// rules.json). See scripts/widths/README.md.
import {
    existsSync,
    mkdirSync,
    readFileSync,
    readdirSync,
    rmSync,
} from 'node:fs';
import { join } from 'node:path';
import { launch } from '../ui-changes/lib/browser.mjs';
import { sh } from '../ui-changes/lib/feature.mjs';
import { freePort, seed, serve, sideEnv } from '../ui-changes/lib/server.mjs';

const root = join(import.meta.dirname, '../..');
const out = join(root, 'widths-report');
const { pages } = JSON.parse(
    readFileSync(join(import.meta.dirname, 'pages.json'), 'utf8'),
);
const only = process.argv[2];

// 320: WCAG reflow (also 400 % zoom on a laptop). 360, 390, 414: the common phones. 768, 1024: where the sidebar
// changes.
const WIDTHS = [320, 360, 390, 414, 768, 1024];
const THEME_WIDTH = 320;

const themes = readdirSync(join(root, 'resources/js/themes'), {
    withFileTypes: true,
})
    .filter((d) => d.isDirectory())
    .map((d) => {
        const manifest = JSON.parse(
            readFileSync(
                join(root, 'resources/js/themes', d.name, 'theme.json'),
                'utf8',
            ),
        );
        const rules = join(root, 'resources/js/themes', d.name, 'rules.json');
        return {
            id: d.name,
            modes: manifest.modes ?? ['light'],
            rules: existsSync(rules)
                ? JSON.parse(readFileSync(rules, 'utf8'))
                : [],
        };
    });

// What sticks out past the right edge, outermost first, skipping what scrolls sideways on purpose.
// A theme's rules.json: what every visible element must keep in that theme (its look), each broken one as
// "<rule>: <value> on <element>", a few per rule. See resources/js/themes/README.md, "Rules of the look".
function breaks(rules) {
    const found = [];
    const describe = (el) => {
        const slot = el.dataset.slot ? ` data-slot=${el.dataset.slot}` : '';
        const cls = (el.getAttribute('class') ?? '').slice(0, 60);
        const text = (el.textContent ?? '').trim().slice(0, 30);
        return `<${el.tagName.toLowerCase()}${slot} class="${cls}">${text ? ` "${text}"` : ''}`;
    };
    const visible = (el) => {
        const r = el.getBoundingClientRect();
        return (
            r.width > 0 &&
            r.height > 0 &&
            getComputedStyle(el).visibility !== 'hidden' &&
            !el.closest('.sr-only, [aria-hidden=true], [inert]')
        );
    };
    const clear = (colour) => /^(transparent|rgba\(.*, 0\))$/.test(colour);
    // Draws something of its own: a border, a background or a shadow, not only a wrapper.
    const box = (cs) =>
        parseFloat(cs.borderTopWidth) > 0 ||
        !clear(cs.backgroundColor) ||
        cs.backgroundImage !== 'none' ||
        cs.boxShadow !== 'none';
    const ownText = (el) =>
        [...el.childNodes].some(
            (n) => n.nodeType === 3 && n.textContent.trim(),
        );
    // Any colour function: "rgba(r, g, b, a)" or "oklch(l c h / a)"; none given is opaque.
    const alpha = (colour) => {
        const slash = colour.match(/\/\s*([\d.]+)(%?)\s*\)/);
        if (slash) return parseFloat(slash[1]) / (slash[2] ? 100 : 1);
        const parts = colour.match(/rgba\(([^)]+)\)/)?.[1].split(',');
        return parts?.length === 4 ? parseFloat(parts[3]) : 1;
    };
    // The largest blur of the box-shadow list (the third length of each shadow, 0 when there are two).
    const blur = (shadow) =>
        Math.max(
            0,
            ...shadow
                .split(/,(?![^(]*\))/)
                .map(
                    (s) =>
                        s
                            .replace(/rgba?\([^)]*\)|inset/g, '')
                            .match(/-?[\d.]+px/g) ?? [],
                )
                .map((lengths) => parseFloat(lengths[2] ?? '0')),
        );
    const checks = {
        is: (value, want) => value === want,
        matches: (value, want) => new RegExp(want, 'i').test(value),
        maxShadowBlur: (value, want) => value === 'none' || blur(value) <= want,
        solid: (value, want) => [0, 1].includes(alpha(value)) === want,
    };
    for (const rule of rules) {
        const [check, want] =
            Object.entries(rule).find(([k]) => k in checks) ?? [];
        const hits = [];
        const candidates =
            rule.on === 'text' || rule.on === 'boxes'
                ? document.body.querySelectorAll('*')
                : document.body.querySelectorAll(rule.on);
        for (const el of candidates) {
            if (!visible(el)) continue;
            if (rule.except?.some((sel) => el.closest(sel))) continue;
            const cs = getComputedStyle(el);
            if (rule.on === 'text' && !ownText(el)) continue;
            if (rule.on === 'boxes' && !box(cs)) continue;
            const value = (
                rule.pseudo ? getComputedStyle(el, rule.pseudo) : cs
            ).getPropertyValue(rule.css);
            if (checks[check](value, want)) continue;
            el.dataset.widthCut = '';
            hits.push(
                `${value.slice(0, 40)} on ${describe(el)}${rule.pseudo ?? ''}`,
            );
        }
        if (hits.length)
            found.push(
                `theme rule "${rule.rule}" broken ${hits.length}×: ${hits.slice(0, 3).join('; ')}`,
            );
    }
    return found;
}

function measure() {
    window.scrollTo(0, window.scrollY); // a page scrolled sideways would hide what sticks out
    const width = document.documentElement.clientWidth;
    const found = [];
    const sideways = document.documentElement.scrollWidth - width;
    if (sideways > 1) found.push(`the page scrolls sideways by ${sideways} px`);
    const scrolls = (el) => {
        for (let p = el.parentElement; p; p = p.parentElement) {
            const o = getComputedStyle(p).overflowX;
            if (o === 'auto' || o === 'scroll') return true;
        }
        return false;
    };
    const describe = (el) => {
        const slot = el.dataset.slot ? ` data-slot=${el.dataset.slot}` : '';
        const cls = (el.getAttribute('class') ?? '').slice(0, 60);
        const text = (el.textContent ?? '').trim().slice(0, 30);
        return `<${el.tagName.toLowerCase()}${slot} class="${cls}">${text ? ` "${text}"` : ''}`;
    };
    // Inside a box that cuts its text on purpose (truncate: "…"): the box itself is measured above.
    const clipped = (node) => {
        for (let p = node.parentElement; p; p = p.parentElement) {
            const o = getComputedStyle(p).overflowX;
            if (o === 'hidden' || o === 'clip') return true;
        }
        return false;
    };
    const reported = new Set();
    for (const el of document.body.querySelectorAll('*')) {
        const r = el.getBoundingClientRect();
        if (r.width === 0 || r.height === 0 || r.right <= width + 1) continue;
        const style = getComputedStyle(el);
        if (style.visibility === 'hidden' || style.position === 'fixed')
            continue;
        if (el.closest('.sr-only, [aria-hidden=true], [inert]')) continue;
        if (r.left >= width) continue; // parked off screen (a closed panel), not cut off
        if (scrolls(el)) continue;
        if ([...reported].some((p) => p.contains(el))) continue;
        reported.add(el);
        el.dataset.widthCut = '';
        // The cause is usually deeper: the innermost part that sticks out the most.
        let cause = el;
        for (const inner of el.querySelectorAll('*')) {
            const ir = inner.getBoundingClientRect();
            if (ir.width && ir.right >= cause.getBoundingClientRect().right - 1)
                cause = inner;
        }
        found.push(
            `${describe(el)} by ${Math.round(r.right - width)} px` +
                (cause === el ? '' : `, because of ${describe(cause)}`),
        );
    }
    // Text that runs out of its own box (a label that may not wrap) is not a box: measure its lines too.
    const walker = document.createTreeWalker(
        document.body,
        NodeFilter.SHOW_TEXT,
    );
    const range = document.createRange();
    for (let t = walker.nextNode(); t; t = walker.nextNode()) {
        const el = t.parentElement;
        if (
            !el ||
            !t.textContent.trim() ||
            el.closest('script, style, [data-width-cut]')
        )
            continue;
        range.selectNodeContents(t);
        const r = range.getBoundingClientRect();
        if (r.width === 0 || r.right <= width + 1 || r.left >= width) continue;
        const style = getComputedStyle(el);
        if (
            style.visibility === 'hidden' ||
            el.closest('.sr-only, [aria-hidden=true], [inert]')
        )
            continue;
        if (scrolls(t) || clipped(t)) continue;
        el.dataset.widthCut = '';
        found.push(
            `text "${t.textContent.trim().slice(0, 40)}" in ${describe(el)} by ${Math.round(r.right - width)} px`,
        );
    }
    return found;
}

const env = sideEnv(root, await freePort());
const port = new URL(env.APP_URL).port;
seed({ root, spec: { seed: ['replies'] } }, root, env);
const ids = JSON.parse(
    sh(
        'php',
        [
            'artisan',
            'tinker',
            '--execute',
            'echo json_encode(["job" => App\\Models\\JobPosting::query()->value("id"),' +
                ' "cv" => App\\Models\\CvVersion::query()->value("id")]);',
        ],
        { cwd: root, env, stdio: 'pipe' },
    )
        .toString()
        .trim()
        .split('\n')
        .pop(),
);
const stop = await serve(root, env, port);
const browser = await launch(root);
rmSync(out, { recursive: true, force: true });

const failures = [];
let loads = 0;

/** The demo user's signed-in session, for the other contexts. */
async function signIn() {
    const context = await browser.newContext({ baseURL: env.APP_URL });
    const page = await context.newPage();
    await page.goto('/login');
    const usePassword = page.getByRole('button', {
        name: 'Use your password instead',
    });
    if (await usePassword.isVisible()) await usePassword.click();
    await page.fill('input[name=email]', 'demo@example.test');
    await page.fill('input[name=password]', 'demo-password');
    await page.click('button[type=submit]');
    await page.waitForURL((u) => !u.pathname.startsWith('/login'));
    const state = await context.storageState();
    await context.close();
    return state;
}

/** A browser tab at the run's width, theme and light or dark look. */
async function open(run, storageState) {
    const context = await browser.newContext({
        baseURL: env.APP_URL,
        viewport: { width: run.width, height: 800 },
        storageState,
    });
    const cookie = (name, value) => ({
        name,
        value,
        domain: new URL(env.APP_URL).hostname,
        path: '/',
    });
    await context.addCookies([
        cookie('appearance', run.mode),
        ...(run.theme ? [cookie('theme', run.theme)] : []),
    ]);
    return { context, page: await context.newPage() };
}

/** Opens one page and measures it; on a failure, a screenshot with what is cut off in view and outlined in red. */
async function check(page, run, { url, layout }) {
    if (layout)
        await page.addInitScript(
            (l) => localStorage.setItem('sources-layout', l),
            layout,
        );
    const response = await page.goto(url);
    await page.evaluate(() => document.fonts.ready);
    loads++;
    const found =
        response && response.status() >= 400
            ? [`HTTP ${response.status()}`]
            : [
                  ...(await page.evaluate(measure)),
                  ...(await page.evaluate(breaks, run.rules ?? [])),
              ];
    if (!found.length) return;
    mkdirSync(out, { recursive: true });
    const file = `${failures.length + 1}.png`;
    await page.evaluate(() => {
        const cut = document.querySelectorAll('[data-width-cut]');
        cut.forEach((el) => (el.style.outline = '2px solid red'));
        cut[0]?.scrollIntoView({ block: 'center' });
    });
    await page.screenshot({ path: join(out, file) });
    const where = `${url}${layout ? ` (${layout})` : ''} at ${run.width} px${run.theme ? `, ${run.theme} (${run.mode})` : ''}`;
    failures.push({ where, found, file });
}

// Each page (each Sources layout), with the ids of the demo job and CV filled in.
const visits = pages
    .flatMap((p) =>
        (p.layouts ?? [null]).map((layout) => ({
            url: p.url.replace('{job}', ids.job).replace('{cv}', ids.cv),
            layout,
            guest: !!p.guest,
        })),
    )
    .filter((v) => !only || v.url.includes(only));
// The default theme at every width; each theme at 320 px in each of its looks, with the rules for that look.
const runs = [
    ...WIDTHS.map((width) => ({ width, theme: null, mode: 'light' })),
    ...themes.flatMap((t) =>
        t.modes.map((mode) => ({
            width: THEME_WIDTH,
            theme: t.id,
            mode,
            rules: t.rules.filter((r) => !r.mode || r.mode === mode),
        })),
    ),
];

try {
    const signedIn = await signIn();
    for (const run of runs) {
        for (const guest of [false, true]) {
            const { context, page } = await open(
                run,
                guest ? undefined : signedIn,
            );
            for (const v of visits.filter((x) => x.guest === guest))
                await check(page, run, v);
            await context.close();
        }
    }
} finally {
    await browser.close();
    stop();
}

for (const f of failures) {
    console.log(`❌ ${f.where} (widths-report/${f.file})`);
    for (const line of f.found.slice(0, 5)) console.log(`   ${line}`);
}
console.log(
    failures.length
        ? `${failures.length} of ${loads} page loads have something cut off or off-theme.`
        : `✅ ${loads} page loads, nothing sticks out, every theme keeps its look.`,
);
process.exit(failures.length ? 1 : 0);
