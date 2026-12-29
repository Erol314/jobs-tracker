import { describe, expect, it } from 'vitest';
import type { Body } from '@/lib/clippyMotion';
import {
    atRest,
    fly,
    isStill,
    pulledTo,
    shakeMeter,
    step,
    sway,
    wirePath,
} from '@/lib/clippyMotion';

const run = (body: Body, vx: number, vy: number, ms: number, frame = 16) => {
    for (let t = 0; t < ms; t += frame) {
        body = step(body, pulledTo(vx, vy), frame);
    }

    return body;
};

describe('Clippy in motion', () => {
    it('leans and trails behind the hand, and stretches when pulled up or down', () => {
        const right = run(atRest(), 1.2, 0, 600);
        const left = run(atRest(), -1.2, 0, 600);
        expect(right.lean).toBeGreaterThan(8);
        expect(right.bend).toBeLessThan(-10);
        expect(left.lean).toBeCloseTo(-right.lean);
        expect(run(atRest(), 0, 2, 600).stretch).toBeGreaterThan(1.1);
    });

    it('wobbles past the middle when let go, and then stands still', () => {
        let body = run(atRest(), 2, 0, 500);
        let lowest = 0;
        for (let t = 0; t < 3000; t += 16) {
            body = step(body, pulledTo(0, 0), 16);
            lowest = Math.min(lowest, body.lean);
        }
        expect(lowest).toBeLessThan(-1);
        expect(isStill(body)).toBe(true);
    });

    it('survives long frames', () => {
        const body = run(atRest(), 3, 3, 5000, 400);
        expect(Math.abs(body.lean)).toBeLessThan(120);
        expect(body.stretch).toBeLessThanOrEqual(1.5);
    });

    it('bends at the end that is free', () => {
        expect(sway(14, 20, true)).toBe(0);
        expect(sway(168, 20, true)).toBe(20);
        expect(sway(168, 20, false)).toBe(0);
        expect(wirePath(20, true)).not.toBe(wirePath(0, true));
        expect(wirePath(0, true, 1)).not.toContain('NaN');
    });

    it('flies on, bounces off an edge and stays in the room', () => {
        const room = { left: 0, top: 0, right: 500, bottom: 300 };
        let f = { x: 450, y: 100, vx: 2, vy: 0, hit: 0 };
        let hardest = 0;
        for (let i = 0; i < 200; i++) {
            f = fly(f, room, 16);
            hardest = Math.max(hardest, f.hit);
            expect(f.x).toBeLessThanOrEqual(500);
        }
        expect(hardest).toBeGreaterThan(1);
        expect(f.x).toBeLessThan(500);
        expect(Math.abs(f.vx)).toBeLessThan(0.01);
    });

    it('gets dizzy from shaking, not from one long pull', () => {
        const shaken = shakeMeter();
        const results = Array.from({ length: 8 }, (_, i) =>
            shaken(i % 2 ? 1 : -1, i * 100),
        );
        expect(results).toContain(true);
        const pulled = shakeMeter();
        expect(
            Array.from({ length: 30 }, (_, i) => pulled(1, i * 20)),
        ).not.toContain(true);
    });
});
