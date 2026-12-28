// Step `prune`: keep ui-changes/ small by moving old pages of merged branches to the trash.
import { existsSync, readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { sh } from './feature.mjs';

/** $UI_CHANGES_KEEP as a page count: default 15 when unset or empty, 0 turns prune off; null when not valid. */
export function parseKeep(value) {
    const keep = Number(value || 15);
    return Number.isInteger(keep) && keep >= 0 ? keep : null;
}

/** How many pages prune keeps; exits when $UI_CHANGES_KEEP is not a whole number, 0 or more. */
export function keepCount() {
    const keep = parseKeep(process.env.UI_CHANGES_KEEP);
    if (keep === null) {
        console.error(
            `UI_CHANGES_KEEP must be a whole number, 0 or more (got "${process.env.UI_CHANGES_KEEP}")`,
        );
        process.exit(2);
    }
    return keep;
}

/** Branches with a merged PR and no open one: a branch reopened as a new PR is work in progress again. */
export function mergedBranches(prs) {
    const merged = new Set(
        prs.filter((p) => p.state === 'MERGED').map((p) => p.headRefName),
    );
    for (const p of prs) if (p.state === 'OPEN') merged.delete(p.headRefName);
    return merged;
}

/** The branch a page was shot on: the spec's `branch`, else after.json's; null for a detached HEAD or none. */
export function pageBranch(spec, after) {
    const ref = after?.ref?.split(' ')[0];
    return spec.branch ?? (ref && ref !== 'HEAD' ? ref : null);
}

/**
 * Which pages go, oldest first among the merged: every page of a branch not in `merged` stays, and the most recently
 * changed merged ones fill the rest of `keep`. Pages: `{ name, branch, changed }` (changed: newest file time).
 */
export function toTrash(pages, merged, keep) {
    if (keep === 0) return [];
    const done = pages.filter((p) => merged.has(p.branch));
    const open = pages.length - done.length;
    return done
        .sort((x, y) => y.changed - x.changed)
        .slice(Math.max(keep - open, 0));
}

/** Step `prune`: moves the pages `toTrash` picks to the trash. Nothing is removed when gh fails. */
export async function prune(root, keep, dryRun) {
    if (keep === 0) return;
    const pagesDir = join(root, 'ui-changes');
    let prs;
    try {
        prs = JSON.parse(
            sh(
                'gh',
                [
                    'pr',
                    'list',
                    '--state',
                    'all',
                    '--limit',
                    '1000',
                    '--json',
                    'headRefName,state',
                ],
                { cwd: root, stdio: ['ignore', 'pipe', 'ignore'] },
            ),
        );
    } catch {
        console.log('prune: gh failed, nothing removed');
        return;
    }
    const merged = mergedBranches(prs);
    const pages = [];
    for (const name of readdirSync(pagesDir)) {
        const dir = join(pagesDir, name);
        if (!existsSync(join(dir, 'spec.mjs'))) continue;
        const spec = (await import(pathToFileURL(join(dir, 'spec.mjs')).href))
            .default;
        const afterFile = join(dir, 'after.json');
        const after = existsSync(afterFile)
            ? JSON.parse(readFileSync(afterFile, 'utf8'))
            : null;
        const changed = Math.max(
            ...readdirSync(dir, { recursive: true }).map(
                (f) => statSync(join(dir, f)).mtimeMs,
            ),
        );
        pages.push({ name, dir, branch: pageBranch(spec, after), changed });
    }
    const open = pages.filter((p) => !merged.has(p.branch)).length;
    if (open > keep)
        console.log(
            `prune: ${open} pages of unmerged branches, more than ${keep}; keeping them all`,
        );
    for (const p of toTrash(pages, merged, keep)) {
        if (!dryRun) sh('gio', ['trash', p.dir]);
        console.log(
            `${dryRun ? 'would trash' : 'trashed'} ui-changes/${p.name}`,
        );
    }
}
