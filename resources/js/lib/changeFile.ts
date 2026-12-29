import type { PageChange } from '@/lib/pageApp';

/** A script of Clippy's in a file, to give to someone else; PageChangeController.php writes and saves it. */
export type SharedChange = Pick<
    PageChange,
    'title' | 'component' | 'overlay' | 'css' | 'js'
>;

const FORMAT = 'jobs-tracker-script';
const VERSION = 1;
/** Characters of code the app takes, as PageCoder::MAX_CODE says. */
const MOST = 60_000;

const code = (value: unknown) =>
    typeof value === 'string' && value.trim() ? value : null;

/** Reads such a file. Throws an Error that says to the owner what is wrong with it. */
export const readChange = (text: string): SharedChange => {
    let file: Record<string, unknown> | null = null;
    try {
        file = JSON.parse(text.replace(/^\uFEFF/, ''));
    } catch {
        // said below
    }
    if (file?.format !== FORMAT) {
        throw new Error('This is not a script exported from Jobs Tracker.');
    }
    if (file.version !== VERSION) {
        throw new Error('This script was made with a newer Jobs Tracker.');
    }
    const { title } = file;
    const component = file.component || null;
    const css = code(file.css);
    const js = code(file.js);
    if (
        typeof title !== 'string' ||
        !title.trim() ||
        (component !== null && typeof component !== 'string') ||
        (!css && !js)
    ) {
        throw new Error('This file is not complete. Ask for it again.');
    }
    if ((css?.length ?? 0) > MOST || (js?.length ?? 0) > MOST) {
        throw new Error('This script is too long for the app.');
    }

    return {
        title: title.trim().slice(0, 80),
        component,
        overlay: component === null && file.overlay === true,
        css,
        js,
    };
};
