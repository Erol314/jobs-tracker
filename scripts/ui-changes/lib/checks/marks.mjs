// The spec's numbered marks: find each one, record its box and colours, draw it on the screenshot. A missing mark is
// a problem, listed with what is on the page instead.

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

const fmt = (c) =>
    c ? `text ${c.text}, background ${c.background}` : 'not found';

/** @type {import('./index.mjs').Check} */
export default {
    name: 'marks',

    async run(page, { shot, side }) {
        const marks = [];
        for (const m of shot[side]?.marks ?? []) {
            const mark = { n: m.n, title: m.title };
            try {
                const loc = m.on(page).first();
                await loc.waitFor({ state: 'visible', timeout: 3000 });
                mark.box = await loc.boundingBox();
                mark.colours = await colours(loc);
            } catch (error) {
                mark.missing = error.message.split('\n')[0].slice(0, 160);
            }
            marks.push(mark);
        }
        return marks.some((m) => m.missing)
            ? { marks, candidates: await candidates(page) }
            : { marks };
    },

    async draw(page, result, side) {
        const color = side === 'before' ? '#d97706' : '#2563eb';
        for (const m of result.marks ?? [])
            if (m.box) await drawMark(page, m.box, m.n, color);
    },

    problems(result, side) {
        const lines = [];
        for (const m of (result.marks ?? []).filter((x) => x.missing))
            lines.push(
                `❌ ${side} ${result.shot}: mark ${m.n} "${m.title}" not found (${m.missing})`,
            );
        for (const [kind, list] of Object.entries(result.candidates ?? {}))
            if (list.length)
                lines.push(`   on the page, ${kind}: ${list.join(' | ')}`);
        return lines;
    },

    status(result) {
        const marks = result.marks ?? [];
        const found = marks.filter((m) => !m.missing).length;
        return `${found}/${marks.length} marks`;
    },

    section: {
        title: 'Marks',
        lines: (result, side) =>
            (result.marks ?? []).map(
                (m) =>
                    `- ${result.shot} ${side} #${m.n} ${m.title}: ${fmt(m.colours)}`,
            ),
    },
};
