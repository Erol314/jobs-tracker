import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vite-plus/test';
import { build, channels, clamp, landscape, PRESETS } from './build.mjs';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '../..');
const contract = JSON.parse(
    readFileSync(join(ROOT, 'resources/wallpapers/contract.json'), 'utf8'),
);
const files = build();

/** The linear map a file applies to every colour channel, as [slope, intercept]. */
const transfer = (svg) => {
    const m = svg.match(
        /<feFuncR type="linear" slope="([\d.]+)" intercept="([\d.]+)"/,
    );
    return [Number(m?.[1]), Number(m?.[2])];
};

describe('preset wallpapers', () => {
    it('are the files the generator draws (run node scripts/wallpapers/build.mjs)', () => {
        for (const [file, text] of Object.entries(files)) {
            expect(readFileSync(join(ROOT, file), 'utf8'), file).toBe(text);
        }
    });

    it('have a label, a light and a dark file each', () => {
        expect(new Set(PRESETS.map((p) => p.id)).size).toBe(PRESETS.length);
        for (const { id } of PRESETS) {
            for (const name of ['wallpaper.json', 'light.svg', 'dark.svg']) {
                expect(files).toHaveProperty(`public/wallpapers/${id}/${name}`);
            }
        }
    });

    it('stay inside the contract: no channel below the floor in light, above the ceiling in dark', () => {
        for (const preset of PRESETS) {
            for (const mode of ['light', 'dark']) {
                // A blur only mixes the drawing's colours, so its darkest and brightest channels bound every pixel.
                const all = landscape(preset[mode]).colours.flatMap(channels);
                const [slope, intercept] = transfer(
                    files[`public/wallpapers/${preset.id}/${mode}.svg`],
                );
                expect([slope, intercept]).toEqual(
                    Object.values(
                        clamp(landscape(preset[mode]).colours, mode),
                    ).map((n) => Number(n.toFixed(4))),
                );
                if (mode === 'light') {
                    expect(
                        Math.min(...all) * slope + intercept + 0.0005,
                    ).toBeGreaterThanOrEqual(contract.lightFloor);
                } else {
                    expect(
                        Math.max(...all) * slope + intercept - 0.0005,
                    ).toBeLessThanOrEqual(contract.darkCeiling);
                }
            }
        }
    });
});
