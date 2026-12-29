/** How Clippy feels, and what that does to his eyes and brows. The drawing itself is in ClippyArt.vue. */
export type Mood =
    | 'calm'
    | 'curious'
    | 'listening'
    | 'thinking'
    | 'working'
    | 'happy'
    | 'proud'
    | 'sad'
    | 'worried'
    | 'annoyed'
    | 'held'
    | 'scared'
    | 'dizzy'
    | 'sleepy'
    | 'asleep';

/** Every part is a number, so that one face can melt into the next. */
export type Face = {
    /** How far the upper lid is down, and the lower one up: 0 to 1. */
    lid: number;
    lower: number;
    /** Tilt of the lids and of the brows in degrees: inner ends down (cross) above 0, up (sad) below. */
    slant: number;
    tilt: number;
    /** How high the brows are, and how much higher the right one is. */
    brow: number;
    lift: number;
    /** Sizes of the pupils and of the eyes; 1 is normal. */
    pupil: number;
    wide: number;
    /** How far the loose end of the wire waves about, like an arm. */
    arm: number;
};

const CALM: Face = {
    lid: 0.12,
    lower: 0,
    slant: 0,
    tilt: 0,
    brow: 0,
    lift: 0,
    pupil: 1,
    wide: 1,
    arm: 0,
};
const face = (parts: Partial<Face>): Face => ({ ...CALM, ...parts });

export const FACES: Record<Mood, Face> = {
    calm: CALM,
    curious: face({ lid: 0, brow: 5, lift: 3, pupil: 1.15, wide: 1.06 }),
    listening: face({ lid: 0.04, brow: 4, tilt: -5, pupil: 1.08 }),
    thinking: face({ lid: 0.24, slant: 3, tilt: 5, lift: 9, brow: 1 }),
    working: face({ lid: 0.34, lower: 0.2, slant: 7, tilt: 9, brow: -2 }),
    happy: face({ lid: 0, lower: 0.46, brow: 7, tilt: -6, pupil: 1.2, arm: 1 }),
    proud: face({ lid: 0.42, lower: 0.3, brow: 5, tilt: -3, arm: 0.5 }),
    sad: face({ lid: 0.3, slant: -15, tilt: -18, brow: 1, pupil: 1.05 }),
    worried: face({ lid: 0.02, slant: -6, tilt: -15, brow: 5, pupil: 0.82 }),
    annoyed: face({ lid: 0.44, slant: 15, tilt: 18, brow: -4, pupil: 0.86 }),
    held: face({ lid: 0, brow: 6, tilt: -9, pupil: 0.88, wide: 1.07 }),
    scared: face({
        lid: 0,
        brow: 11,
        tilt: -13,
        pupil: 0.5,
        wide: 1.2,
        arm: 1,
    }),
    dizzy: face({ lid: 0.14, lower: 0.1, tilt: -8, lift: 6, wide: 1.08 }),
    sleepy: face({ lid: 0.6, lower: 0.08, brow: -1 }),
    asleep: face({ lid: 1, brow: -2, tilt: -4 }),
};

/** Where he looks by himself, from -1 to 1 each way; null: at the pointer. */
export const gazeOf = (
    mood: Mood,
    seconds: number,
): [number, number] | null => {
    switch (mood) {
        case 'thinking':
            return [0.55 + 0.25 * Math.sin(seconds * 1.1), -0.85];
        case 'working': {
            // Along a line and quickly back, as when reading.
            const line = (seconds * 0.9) % 1;

            return [
                line < 0.85 ? line / 0.425 - 1 : 1 - (line - 0.85) * 13,
                0.55,
            ];
        }
        case 'sad':
            return [0, 0.9];
        case 'proud':
            return [0.35, -0.4];
        default:
            return null;
    }
};

export type Situation = {
    /** Something that passes by itself: a hop of joy, a poke in the eye. */
    feeling: Mood | null;
    held: boolean;
    /** Dragged or thrown at speed. */
    fast: boolean;
    alarmed: boolean;
    paused: boolean;
    /** The answer he owes: none, being thought about, or a change to the page being written. */
    answer: 'thinking' | 'working' | null;
    typing: boolean;
    trouble: boolean;
    near: boolean;
    /** Seconds since the owner last did something. */
    still: number;
};

export const DOZE_AFTER = 90;
export const SLEEP_AFTER = 150;

/** One mood out of everything that goes on, the strongest first. */
export const moodFor = (s: Situation): Mood => {
    if (s.feeling === 'dizzy') return 'dizzy';
    if (s.fast) return 'scared';
    if (s.held) return 'held';
    if (s.alarmed) return 'scared';
    if (s.feeling) return s.feeling;
    if (s.answer) return s.answer;
    if (s.trouble) return 'worried';
    if (s.paused) return s.near ? 'sleepy' : 'asleep';
    if (s.typing) return 'listening';
    if (s.near) return 'curious';
    if (s.still > SLEEP_AFTER) return 'asleep';
    if (s.still > DOZE_AFTER) return 'sleepy';

    return 'calm';
};
