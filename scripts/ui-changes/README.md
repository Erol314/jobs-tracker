# UI changes: before / after screenshots

A page per UI change: the same screens on the base branch and on yours, numbered marks with notes and links to the code,
a text report and one small contact sheet. On the demo database only: never real data.

```sh
npm run ui-changes -- <feature>              # before + after + report + contact sheet + page
npm run ui-changes -- <feature> check        # quick: load every shot, find every mark, no screenshots
npm run ui-changes -- <feature> check before # the same on the base branch
npm run ui-changes -- <feature> after        # re-shoot only your side (then the page is rebuilt)
npm run ui-changes -- <feature> build        # only rebuild report.md, contact.png and index.html
npm run ui-changes -- <feature> pr           # screenshots to a secret gist, prints a PR body section
npm run ui-changes -- clean                  # remove the cached "before" worktrees
npm run ui-changes -- prune --dry-run        # list the pages prune would trash (without --dry-run: trash them)
```

`ui-changes/` keeps at most 15 pages: set `UI_CHANGES_KEEP=<n>` in your environment for another number, `0` to turn
it off. After every page build, `prune` moves the oldest pages of merged branches to the trash: pages of open PRs,
unpushed branches and branches it can't tell always stay, and the rest are the most recently changed merged ones. The
branch is the one in `after.json`, or the spec's `branch` when there is none. Nothing is removed when `gh` fails.
To get a page back: `gio trash --list`, then
`gio trash --restore 'trash:///<name>'`.

Output goes to `ui-changes/<feature>/` in the repo you run it from (git-ignored): `{before,after}-<shot>.png`,
`report.md`, `contact.png`, `index.html`. The exit code is 1 when a page fails or a mark is missing.

For a pull request, `pr` puts the full-size pairs in a new secret gist (not in the repo, so clones don't grow), with
each screen cropped to the area its marks cover (on both sides, the same area), and prints a "Before / after" section:
each shot's `description`, then per side its mark titles, numbered as on the screenshots, over the cropped screen; then
the full-size pairs in a collapsed block. A PR is read at about 900 px wide, too narrow for a whole screen or the
contact sheet. The crops go only to the gist: `ui-changes/<feature>/` is not changed. Paste the section into the PR
body after "What changes". It needs `gh` signed in with the `gist` scope (`gh auth refresh -s gist`). The images show
demo data only. A later run makes a new gist: replace the section rather than adding a second one.

How it runs:

- **Any worktree, dirty or not.** "after" is the tree you run it from, uncommitted changes included. "before" is a
  worktree of the spec's `base` (default `origin/main`) in `~/.cache/ui-changes/`, kept per commit (assets built once).
  Your checkout is never switched, so it's safe while the live app or another session uses it.
- Each side gets a free port and its own demo database (`database/demo.sqlite` of its tree): `demo:reset`, then the
  spec's `seed` states. A base without `demo:state` gets the states from this tree's code.
- Assets: the Vite dev server when this tree runs one (`public/hot`), otherwise `vp build`.

## Spec

`ui-changes/<feature>/spec.mjs`:

```js
export default {
    title: 'Verdict badges',
    summary: '<p>What changed and why, for the page.</p>', // HTML
    // base: 'origin/main',
    // branch: 'feat/verdict-badges', // for prune, only when after.json has no branch (detached HEAD)
    seed: ['checks'], // demo:state names, on both sides (php artisan demo:state --list)
    // themes: ['default', 'win95'],  // each shot once per theme (see "Themes" below); 'all' = default + every theme
    shots: [
        {
            name: 'board', // file names: before-board.png, after-board.png
            title: 'Board, dark',
            description: 'One line under the title.',
            url: '/board', // or (ctx) => `/jobs/${ctx.job}`
            mode: 'dark', // light (default) | dark
            // theme: 'solarized',                    // a theme's id (resources/js/themes/<id>); default: the app's own look
            storage: { 'sources-layout': 'overview' }, // localStorage before the page loads
            // viewport: { width: 1400, height: 900 },
            // fit: false,                               // keep the viewport: don't grow it to the page (sticky UI)
            // act: async (page, ctx) => {},             // clicks before the shot
            before: {
                marks: [
                    {
                        n: 1,
                        on: (p) => p.getByTestId('verdict'),
                        title: 'Old badge',
                        text: 'Why it matters.',
                    },
                ],
            },
            after: {
                marks: [
                    {
                        n: 1,
                        on: (p) => p.getByTestId('verdict'),
                        title: 'New badge',
                        text: '…',
                        code: [
                            {
                                file: 'resources/js/lib/stages.ts',
                                find: 'eligibilityClass',
                                label: 'stages.ts',
                            },
                        ],
                    },
                ],
            },
            // before: null → the screen is new; give `missing: 'Not on this screen before.'` instead
        },
    ],
    // setup({ tinker, fixtures, side }) { return ctx },  cleanup({ tinker, ctx, side }) {}
};
```

Any shot option (`url`, `mode`, `theme`, `storage`, `viewport`, `fit`, `act`) can also be set per side, inside
`before` / `after`.

### Themes

A change themes restyle (buttons, fields, cards, lanes, the header, dialogs) can look right in the app's own look and
wrong in a theme. Name the themes to look at in the spec's `themes`: every shot is then taken once per theme, as
`<name>-<id>`, titled "<title>, <theme's label>"; `'default'` is the app's own look. A theme with no look in the
shot's `mode` (Synthwave and Terminal are dark only) is shot in its own. Pick the themes whose `theme.css` touches what
changed (`grep` the `data-slot` names), plus `'default'`; `'all'` (9 looks) only for a change to the look of
everything. For one shot in one theme, set the shot's `theme` instead.

## What the app offers

**Demo data** (`demo:reset`): demo user, CV, profile; jobs at Northwind Payments (eligible), Contoso Logistics
(likely), Fabrikam Health (unclear, To apply), Tailspin Travel (eligible, Applied, an interview reply), Litware Media
(skipped: keyword), Woodgrove Bank (skipped: not eligible); a Gmail account with 3 replies.

**States** (`seed`, see `database/seeders/DemoStates.php`): `verdicts`, `checks` (one waiting, one failed), `waiting-checks` (two waiting for Claude Code),
`replies` (one of every kind), `source-error` (Remote OK failed), `empty-board`.

**Marks**: prefer `p.getByTestId('…')` (it reads `data-test`): `job-card`, `verdict`, `lane-<stage>` (`lane-inbox`,
`lane-to_apply`, …), `board-search`, `chip-<filter>`, `reply`, `reply-category`, `reply-badge`, `step-picker`,
`layout-picker`, `waiting-replies`, `mail-account`, `last-check-result`, `posting-description`,
`posting-view` (Formatted / Original switch), `posting-formatted`, `posting-original`. Otherwise `getByRole('button', { name })`
or `getByText`. A mark that isn't found lists what is on the page in `report.md`; add a `data-test` to the component
when a mark needs one.

**localStorage keys**: `appearance` (use `mode`), `sources-layout` (`cards` | `list` | `overview`),
`himalayas-key-not-now`, `gmail-setup-step`.

## Layout

`capture.mjs` only picks the step; each part of the work is a module in `lib/`, and every step gets the page as one
object (`loadFeature`: `root`, `name`, `dir`, `spec`, `base`) instead of shared settings.

| File                | What it does                                                         |
| ------------------- | -------------------------------------------------------------------- |
| `lib/feature.mjs`   | `sh`, the repo root, the cache folder, loading a page and its spec   |
| `lib/trees.mjs`     | the "before" worktree (vendor, assets) and the "after" tree; `clean` |
| `lib/server.mjs`    | free port, demo database and states, `php artisan serve`             |
| `lib/browser.mjs`   | Playwright, loaded only by the steps that need a browser             |
| `lib/shoot.mjs`     | login, each screen, the checks, screenshots; writes `<side>.json`    |
| `lib/checks/`       | what runs on every screen: `marks.mjs`, listed in `index.mjs`        |
| `lib/report.mjs`    | `report.md` and `contact.png` from `<side>.json`                     |
| `lib/page.mjs`      | `index.html`                                                         |
| `lib/pr-images.mjs` | step `pr`: the crops, the gist and the PR body section               |
| `lib/prune.mjs`     | step `prune`                                                         |

Tests: `lib/*.test.mjs` (the prune rule, the report, the PR section), run by `npm test` with the app's.

A check is an object with `name`, `run(page, { shot, side })` (its fields go into the screen's result), and optional
`draw` (before the screenshot), `problems` (lines; those starting with ❌ count as problems), `status` (for the console
line) and `section` (a `report.md` section); the type is in `lib/checks/index.mjs`. To add one, write a module like
`marks.mjs` and add it to the list there.

`before.json` / `after.json` are the link between shooting and every output: `{ side, ref, at, results }`, where
`ref` is the branch (or base) and short commit it was shot on, and each result is
`{ shot, side, skipped?, errors[] }` plus each check's fields: for marks,
`marks[{ n, title, box?, colours?, missing? }]` and `candidates` (what is on the page when a mark is missing).

## Gotchas

- Everything a spec's `setup` writes through `tinker` goes to that side's demo database and storage folder.
- When `composer.lock` differs between the sides, "before" runs with your `vendor/` (a warning says so).
- Playwright uses its own Chromium, or the newest one in `~/.cache/ms-playwright` when its version isn't installed.
