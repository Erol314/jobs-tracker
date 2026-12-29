#!/usr/bin/env node
// Before/after screenshots of a UI change on the demo database, with numbered marks, a text report and one contact
// sheet. See scripts/ui-changes/README.md.
//
//   node scripts/ui-changes/capture.mjs <feature> [step] [side]
//
// <feature> is ui-changes/<feature>/spec.mjs in the repo you run it from (any worktree). Steps:
//   all (default)  before + after + report + contact sheet + index.html
//   check [side]   load every shot and find every mark, no screenshots (side: after (default), before, both)
//   before | after shoot one side;  report | build  rebuild report.md / contact.png / index.html from what is there
//   pr             screenshots, and crops around the marks, to a secret gist; prints a PR body section
//   clean          remove the cached "before" worktrees of this repo
//   prune [--dry-run]  trash old pages of merged branches, keeping $UI_CHANGES_KEEP (default 15, 0 = off); also runs
//                  after every page build
// "before" runs in its own worktree of the spec's base (default origin/main), cached per commit, so the current tree
// can be dirty and the live app is never touched. Every side gets its own free port and its own demo database.
// Exit code 1 when a page fails or a mark is missing; report.md says what was found instead.
//
// This file only picks the step; the work is in lib/ (see the README's "Layout").
import { join } from 'node:path';
import { loadFeature, repoRoot } from './lib/feature.mjs';
import { build } from './lib/page.mjs';
import { prImages } from './lib/pr-images.mjs';
import { keepCount, prune } from './lib/prune.mjs';
import { contactSheet, load, problems, report } from './lib/report.mjs';
import { run } from './lib/shoot.mjs';
import { clean } from './lib/trees.mjs';

const USAGE =
    'Usage: node scripts/ui-changes/capture.mjs <feature> [step] [side], or prune [--dry-run]; see the header';
const [feature, step = 'all', sideArg = 'after'] = process.argv.slice(2);
if (!feature) {
    console.error(USAGE);
    process.exit(2);
}
const root = repoRoot();
const keep = keepCount();

if (feature === 'prune' || step === 'prune') {
    await prune(root, keep, process.argv.includes('--dry-run'));
    process.exit(0);
}
if (feature === 'clean' || step === 'clean') {
    clean();
    process.exit(0);
}

const f = await loadFeature(root, feature);

/** Shoots the given sides, then rebuilds every output and prunes; returns the number of problems. */
async function shots(sides) {
    for (const side of sides) await run(f, side, true);
    const results = ['before', 'after'].map((s) => load(f, s)).filter(Boolean);
    const count = report(f, results);
    await contactSheet(f);
    build(f);
    console.log(
        `\n${count ? `${count} problem(s)` : 'No problems'}. Report: ${join(f.dir, 'report.md')}`,
    );
    console.log(`Contact sheet: ${join(f.dir, 'contact.png')}`);
    console.log(`Page: ${join(f.dir, 'index.html')}`);
    await prune(root, keep, false);
    return count;
}

/** Loads every shot and finds every mark, without screenshots; returns the number of problems. */
async function check(sides) {
    let failed = 0;
    for (const side of sides) {
        const lines = problems(await run(f, side, false));
        failed += lines.filter((l) => l.startsWith('❌')).length;
        for (const l of lines) console.log(l);
    }
    console.log(
        failed
            ? `\n${failed} problem(s).`
            : '\nAll shots load and every mark is found.',
    );
    return failed;
}

const steps = {
    all: () => shots(['before', 'after']),
    before: () => shots(['before']),
    after: () => shots(['after']),
    report: () => shots([]),
    build: () => shots([]),
    check: () => check(sideArg === 'both' ? ['before', 'after'] : [sideArg]),
    pr: async () => {
        console.log(await prImages(f));
        return 0;
    },
};
if (!steps[step]) {
    console.error(`Unknown step "${step}". ${USAGE}`);
    process.exit(2);
}
process.exit((await steps[step]()) ? 1 : 0);
