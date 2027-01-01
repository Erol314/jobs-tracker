// What every part of the kit shares: running a command, the repo it runs from, the cache, and the page being made.
import { execFileSync } from 'node:child_process';
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { homedir } from 'node:os';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';

/** Runs a command and returns its output, trimmed. */
export const sh = (cmd, args, opts = {}) =>
    // With stdio: 'ignore' there is no output and execFileSync returns null, though its types say string.
    (execFileSync(cmd, args, { encoding: 'utf8', ...opts }) || '').trim();

/** The tree the kit runs from (any worktree): its ui-changes/ holds the pages, and it is the "after" side. */
export const repoRoot = () => sh('git', ['rev-parse', '--show-toplevel']);

/** Where the cached "before" worktrees live. */
export const CACHE = join(
    process.env.XDG_CACHE_HOME ?? join(homedir(), '.cache'),
    'ui-changes',
);

/**
 * A page: ui-changes/<name>/ and its spec. Passed to every step, so no step depends on settings made elsewhere.
 * @returns {Promise<{ root: string, name: string, dir: string, spec: object, base: string }>}
 */
export async function loadFeature(root, name) {
    const dir = join(root, 'ui-changes', name);
    const spec = (await import(pathToFileURL(join(dir, 'spec.mjs')).href))
        .default;
    if (spec.themes)
        spec.shots = withThemes(spec.shots, spec.themes, themes(root));
    return { root, name, dir, spec, base: spec.base ?? 'origin/main' };
}

/** The app's themes: id -> { label, modes }, from resources/js/themes/<id>/theme.json. */
export function themes(root) {
    const dir = join(root, 'resources/js/themes');
    const all = {};
    for (const id of readdirSync(dir)) {
        const file = join(dir, id, 'theme.json');
        if (!existsSync(file)) continue;
        const { label = id, modes = ['light'] } = JSON.parse(
            readFileSync(file, 'utf8'),
        );
        all[id] = { label, modes };
    }
    return all;
}

/**
 * A spec's `themes` ('all', or ids with 'default' for the app's own look): each shot once per theme, named
 * <name>-<id> and titled "<title>, <label>" ("default look" for the app's own). A theme that has no look in the shot's mode (Synthwave is dark only)
 * is shot in its first one.
 */
export function withThemes(shots, wanted, known) {
    const ids = wanted === 'all' ? ['default', ...Object.keys(known)] : wanted;
    for (const id of ids)
        if (id !== 'default' && !known[id])
            throw new Error(
                `Unknown theme "${id}" in the spec; known: ${Object.keys(known).join(', ')}`,
            );
    return shots.flatMap((shot) =>
        ids.map((id) => {
            if (id === 'default')
                return {
                    ...shot,
                    name: `${shot.name}-default`,
                    title: `${shot.title}, default look`,
                };
            const { label, modes } = known[id];
            const mode = shot.mode ?? 'light';
            return {
                ...shot,
                name: `${shot.name}-${id}`,
                title: `${shot.title}, ${label}`,
                theme: id,
                mode: modes.includes(mode) ? mode : modes[0],
            };
        }),
    );
}
