// Step `prune`: keep ui-changes/ small by moving old pages of merged branches to the trash.
import { existsSync, readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { sh } from './feature.mjs';

/** How many pages prune keeps: $UI_CHANGES_KEEP, default 15; 0 turns it off. Exits on anything else. */
export function keepCount() {
    const keep = Number(process.env.UI_CHANGES_KEEP || 15);
    if (!Number.isInteger(keep) || keep < 0) {
        console.error(
            `UI_CHANGES_KEEP must be a whole number, 0 or more (got "${process.env.UI_CHANGES_KEEP}")`,
        );
        process.exit(2);
    }
    return keep;
}

/**
 * Keep ui-changes/ to `keep` pages: every page whose branch has no merged PR (open, unpushed, or unknown), then the
 * most recently changed pages of merged branches; the rest go to the trash. Nothing is removed when gh fails.
 */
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
                {
                    cwd: root,
                    stdio: ['ignore', 'pipe', 'ignore'],
                },
            ),
        );
    } catch {
        console.log('prune: gh failed, nothing removed');
        return;
    }
    const merged = new Set(
        prs.filter((p) => p.state === 'MERGED').map((p) => p.headRefName),
    );
    for (const p of prs) if (p.state === 'OPEN') merged.delete(p.headRefName);

    const pages = [];
    for (const name of readdirSync(pagesDir)) {
        const dir = join(pagesDir, name);
        if (!existsSync(join(dir, 'spec.mjs'))) continue;
        // spec.branch for pages without after.json or shot on a detached HEAD, else the branch after.json was shot on
        const spec = (await import(pathToFileURL(join(dir, 'spec.mjs')).href))
            .default;
        const after = join(dir, 'after.json');
        const ref = existsSync(after)
            ? JSON.parse(readFileSync(after, 'utf8')).ref?.split(' ')[0]
            : null;
        const branch = spec.branch ?? (ref === 'HEAD' ? null : ref);
        const changed = Math.max(
            ...readdirSync(dir, { recursive: true }).map(
                (f) => statSync(join(dir, f)).mtimeMs,
            ),
        );
        pages.push({ name, dir, done: merged.has(branch), changed });
    }
    const open = pages.filter((p) => !p.done).length;
    if (open > keep)
        console.log(
            `prune: ${open} pages of unmerged branches, more than ${keep}; keeping them all`,
        );
    const old = pages
        .filter((p) => p.done)
        .sort((x, y) => y.changed - x.changed)
        .slice(Math.max(keep - open, 0));
    for (const p of old) {
        if (!dryRun) sh('gio', ['trash', p.dir]);
        console.log(
            `${dryRun ? 'would trash' : 'trashed'} ui-changes/${p.name}`,
        );
    }
}
