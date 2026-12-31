// Draws the preset wallpapers (public/wallpapers/<id>/) as SVG: our own drawings, so no picture licences. Each has a
// light file (day) and a dark one (night), already blurred and kept inside the wallpaper contract
// (resources/wallpapers/contract.json): every colour channel at least lightFloor in a light file and at most
// darkCeiling in a dark one, so text on a see-through theme over any wallpaper is as readable as the contrast test
// assumes. Run `node scripts/wallpapers/build.mjs` after changing a drawing; wallpapers.test.ts checks the files are
// up to date.
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '../..');
const contract = JSON.parse(
    readFileSync(join(ROOT, 'resources/wallpapers/contract.json'), 'utf8'),
);

const W = 1600;
const H = 900;
const PAD = 120; // drawn past the edges, so the blur doesn't fade them out
const BLUR = 18;

/** A small seeded random generator (mulberry32): the same drawing every run. */
function random(seed) {
    let a = seed;
    return () => {
        a = (a + 0x6d2b79f5) | 0;
        let t = Math.imul(a ^ (a >>> 15), 1 | a);
        t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
}

export const channels = (hex) =>
    [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255);

/**
 * The feComponentTransfer that keeps the drawing inside the contract, from the colours it uses (a blur only mixes
 * colours, so no pixel goes beyond them): a light file is lifted just enough that its darkest channel reaches the
 * floor, a dark one dimmed just enough that its brightest reaches the ceiling.
 */
export function clamp(colours, mode) {
    const all = colours.flatMap(channels);
    if (mode === 'light') {
        const low = Math.min(...all);
        const lift =
            low >= contract.lightFloor
                ? 0
                : (contract.lightFloor - low) / (1 - low);
        return { slope: 1 - lift, intercept: lift };
    }
    const high = Math.max(...all);
    return {
        slope: high <= contract.darkCeiling ? 1 : contract.darkCeiling / high,
        intercept: 0,
    };
}

const round = (n) => Number(n.toFixed(4));

/** Ridge lines across the picture: a few sine waves per layer, seeded. */
function ridge(rand, base, amp) {
    const ph = [rand() * 6.28, rand() * 6.28, rand() * 6.28];
    const fr = [1.2 + rand() * 2, 1.2 + rand() * 2];
    return (x) =>
        H *
        (base +
            amp *
                (0.6 * Math.sin(fr[0] * 6.28 * (x / W) + ph[0]) +
                    0.3 * Math.sin(fr[1] * 6.28 * (x / W) + ph[1]) +
                    0.12 * Math.sin(13 * (x / W) + ph[2])));
}

function points(line) {
    const pts = [];
    for (let x = -PAD; x <= W + PAD; x += 16) pts.push([x, line(x)]);
    return pts;
}

const path = (pts) =>
    `M${-PAD} ${H + PAD} ${pts.map(([x, y]) => `L${x} ${y.toFixed(1)}`).join(' ')} L${W + PAD} ${H + PAD} Z`;

/**
 * One landscape: a sky, a glow (sun or moon), then layers of land, far to near, each with a lit and a shaded colour
 * and optional ripple lines along its ridge.
 */
export function landscape({ seed, sky, glow, layers, ripples }) {
    const rand = random(seed);
    const defs = [
        `<linearGradient id="sky" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${sky[0]}"/><stop offset=".6" stop-color="${sky[1]}"/></linearGradient>`,
        `<radialGradient id="glow" cx="${glow.x}" cy="${glow.y}" r="${glow.r}"><stop offset="0" stop-color="${glow.colour}"/><stop offset="1" stop-color="${glow.colour}" stop-opacity="0"/></radialGradient>`,
    ];
    const shapes = [
        `<rect x="${-PAD}" y="${-PAD}" width="${W + 2 * PAD}" height="${H + 2 * PAD}" fill="url(#sky)"/>`,
        `<rect x="${-PAD}" y="${-PAD}" width="${W + 2 * PAD}" height="${H + 2 * PAD}" fill="url(#glow)"/>`,
    ];
    layers.forEach(([base, amp, lit, shade], i) => {
        defs.push(
            `<linearGradient id="l${i}" x1="0" y1="0" x2="1" y2=".35"><stop offset="0" stop-color="${shade}"/><stop offset=".45" stop-color="${lit}"/><stop offset=".7" stop-color="${shade}"/><stop offset="1" stop-color="${lit}"/></linearGradient>`,
        );
        const pts = points(ridge(rand, base, amp));
        shapes.push(`<path d="${path(pts)}" fill="url(#l${i})"/>`);
        for (let r = 1; ripples && r <= 6; r++) {
            const off = r * (16 + i * 4);
            const line = pts
                .filter((_, k) => k % 2 === 0)
                .map(
                    ([x, y]) =>
                        `${x} ${(y + off + 6 * Math.sin(x / 37 + r)).toFixed(1)}`,
                )
                .join(' L');
            shapes.push(
                `<path d="M${line}" fill="none" stroke="${shade}" stroke-opacity=".3" stroke-width="2"/>`,
            );
        }
    });
    const colours = [
        ...sky,
        glow.colour,
        ...layers.flatMap(([, , lit, shade]) => [lit, shade]),
    ];
    return { defs, shapes, colours };
}

function svg(drawing, mode) {
    const { slope, intercept } = clamp(drawing.colours, mode);
    const transfer = ['R', 'G', 'B']
        .map(
            (c) =>
                `<feFunc${c} type="linear" slope="${round(slope)}" intercept="${round(intercept)}"/>`,
        )
        .join('');
    return [
        `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${W} ${H}" preserveAspectRatio="xMidYMid slice">`,
        '<defs>',
        ...drawing.defs,
        `<filter id="frost" x="${-PAD}" y="${-PAD}" width="${W + 2 * PAD}" height="${H + 2 * PAD}" filterUnits="userSpaceOnUse" color-interpolation-filters="sRGB"><feGaussianBlur stdDeviation="${BLUR}"/><feComponentTransfer>${transfer}</feComponentTransfer></filter>`,
        '</defs>',
        '<g filter="url(#frost)">',
        ...drawing.shapes,
        '</g>',
        '</svg>',
        '',
    ].join('\n');
}

/** The presets: id, label, then the day (light) and night (dark) drawings. */
export const PRESETS = [
    {
        id: 'dunes',
        label: 'Dunes',
        light: {
            seed: 7,
            sky: ['#3470c4', '#bed6ec'],
            glow: { x: 0.78, y: 0.26, r: 0.3, colour: '#fff6dc' },
            ripples: true,
            layers: [
                [0.5, 0.035, '#d6a06e', '#965f3c'],
                [0.6, 0.05, '#e2ac76', '#a06842'],
                [0.7, 0.06, '#e8b680', '#a87048'],
                [0.82, 0.07, '#eec08c', '#b2784e'],
                [0.94, 0.08, '#f2c896', '#ba8054'],
            ],
        },
        dark: {
            seed: 7,
            sky: ['#0e1433', '#3a3262'],
            glow: { x: 0.78, y: 0.2, r: 0.12, colour: '#5a566e' },
            ripples: true,
            layers: [
                [0.5, 0.035, '#4d4366', '#2e2640'],
                [0.6, 0.05, '#564a6e', '#322a46'],
                [0.7, 0.06, '#5c5074', '#362d4a'],
                [0.82, 0.07, '#62567a', '#3a3050'],
                [0.94, 0.08, '#685c80', '#3e3454'],
            ],
        },
    },
    {
        id: 'hills',
        label: 'Hills',
        light: {
            seed: 21,
            sky: ['#5a9be0', '#dcebf5'],
            glow: { x: 0.2, y: 0.22, r: 0.28, colour: '#fffbe6' },
            ripples: false,
            layers: [
                [0.52, 0.04, '#9cc4a8', '#6f9c86'],
                [0.62, 0.05, '#8cc07a', '#5e9a5c'],
                [0.72, 0.06, '#a6cf6e', '#6fa24c'],
                [0.84, 0.06, '#b8d872', '#7cae4e'],
                [0.95, 0.07, '#c6e07c', '#88b656'],
            ],
        },
        dark: {
            seed: 21,
            sky: ['#081a2e', '#1f3a52'],
            glow: { x: 0.2, y: 0.18, r: 0.12, colour: '#4e5c68' },
            ripples: false,
            layers: [
                [0.52, 0.04, '#25404a', '#16282f'],
                [0.62, 0.05, '#223f36', '#142620'],
                [0.72, 0.06, '#28462e', '#172a1c'],
                [0.84, 0.06, '#2c4c30', '#1a2e1e'],
                [0.95, 0.07, '#30522f', '#1d321e'],
            ],
        },
    },
];

/** Every preset's files, by path from the repo root. */
export function build() {
    const files = {};
    for (const preset of PRESETS) {
        const dir = `public/wallpapers/${preset.id}`;
        files[`${dir}/wallpaper.json`] =
            `${JSON.stringify({ label: preset.label }, null, 4)}\n`;
        for (const mode of ['light', 'dark']) {
            files[`${dir}/${mode}.svg`] = svg(landscape(preset[mode]), mode);
        }
    }
    return files;
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    for (const [file, text] of Object.entries(build())) {
        mkdirSync(dirname(join(ROOT, file)), { recursive: true });
        writeFileSync(join(ROOT, file), text);
        console.log(`${file}  ${(text.length / 1024).toFixed(1)} KB`);
    }
}
