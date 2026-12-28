// What every part of the kit shares: running a command, the repo it runs from, the cache, and the page being made.
import { execFileSync } from 'node:child_process';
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
    return { root, name, dir, spec, base: spec.base ?? 'origin/main' };
}
