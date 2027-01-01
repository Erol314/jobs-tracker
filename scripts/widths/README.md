# Page widths

`npm run widths` opens every page of the app at 320, 360, 390, 414, 768 and 1024 px wide in the default theme, and
every theme at 320 px, and fails when something sticks out past the right edge: the page scrolls sideways, a box
runs past the edge, or a line of text that may not wrap runs out of its box. Parts that scroll sideways on purpose
(the board's lanes) and text cut with "…" on purpose (`truncate`) don't count. In each theme it also checks the rules of the theme's look, from
its `rules.json` (square corners in Windows 95, monospace text in Terminal...; `resources/js/themes/README.md`,
"Rules of the look"). It runs in CI (`widths` job in
`.github/workflows/tests.yml`); on a failure, the screenshots are the job's `widths-report` artifact.

- `npm run widths -- replies`: only the pages whose address contains `replies`.
- Output: each failure with the page, width and theme, the outermost part that sticks out, and the part inside it
  that causes it. `widths-report/<n>.png` shows it, outlined in red (git-ignored).
- Pages: `pages.json`. A new page goes in `pages`; a GET route that is no page (a file, JSON, a redirect) goes in
  `skip` with why. `tests/Feature/WidthCheckPagesTest.php` fails while a route is in neither.
- Data: the demo database (`demo:reset`, then the `replies` state), started as the ui-changes kit does
  (`scripts/ui-changes/lib/server.mjs`). Never the real database.

Usual fixes: a `grid` without `grid-cols-1` sizes its column to its widest child, so add `grid-cols-1`; a flex child
holding long text needs `min-w-0`; a row of buttons needs `flex-wrap`; a button with a long label needs
`h-auto whitespace-normal` (Button never wraps and never shrinks by default). A theme that makes text wider (capitals,
a monospace font) fixes its own buttons in its `theme.css`.
