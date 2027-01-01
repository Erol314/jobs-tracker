import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vite-plus/test';
import { build, PRESETS } from './build.mjs';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '../..');
const files = build();

describe('preset wallpapers', () => {
    it('are the files the generator draws (run node scripts/wallpapers/build.mjs)', () => {
        for (const [file, text] of Object.entries(files)) {
            expect(readFileSync(join(ROOT, file), 'utf8'), file).toBe(text);
        }
    });

    it('have a label, a sharp light and dark drawing, and a blurred copy of each', () => {
        expect(new Set(PRESETS.map((p) => p.id)).size).toBe(PRESETS.length);
        for (const { id } of PRESETS) {
            const dir = `public/wallpapers/${id}`;
            expect(files).toHaveProperty(`${dir}/wallpaper.json`);
            for (const mode of ['light', 'dark']) {
                expect(files[`${dir}/${mode}.svg`]).not.toContain(
                    'feGaussianBlur',
                );
                expect(files[`${dir}/frost-${mode}.svg`]).toContain(
                    'feGaussianBlur',
                );
            }
        }
    });
});
