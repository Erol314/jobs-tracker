# Development workflow

How a change is built here, for people and for AI agents. The steps follow a generic feature workflow (spec, plan,
build, verify, video, hand-off); this file holds what is specific to this project.

## Branches

- `main` is protected: changes reach it only through a pull request, and the `ci` check must pass.
- One branch per change: `feat/...`, `fix/...`, `chore/...`, `docs/...`. Commit messages follow Conventional Commits.

## Checks

One command runs what the `ci` job runs:

```bash
composer ci:check   # line length, vp check (format + lint), vue-tsc, Pint, PHPStan (app 10, tests 5), Pest
```

CI also runs `npm run widths` beside it (about 1.5 min, needs `npx vp build` first): every page at 320–1024 px, and
every theme at 320 px, fails when something is cut off on the right or breaks a theme's `rules.json` (its look). Run it before pushing a layout change; see
`scripts/widths/README.md` for the usual fixes.

No line a branch adds to code may be over 120 characters (`composer lines:check`, which compares with `origin/main`).
Lines already on main don't count. The formatters don't wrap long strings, so split a long Tailwind class list into a
`:class` array and a long PHP call over several lines.

The lint is type-aware in `.ts` files (`vite.config.ts` lists the rules): no `any` may flow on, so give data from
`JSON.parse` or `response.json()` a type where it comes in. It does not read `.vue` files, which only vue-tsc checks;
a type that a `.ts` file needs goes in a `.ts` file (`resources/js/types/`), not in a component.

`noUncheckedIndexedAccess` is on, so `list[i]` and `record[key]` may be `undefined`. Handle that (a default, `?.`, an
early return) or shape the code so TypeScript sees the value exists (`for…of`, destructuring); a `!` needs a comment.

While working, the quicker parts:

```bash
php artisan test --compact --filter=SomeTest
vendor/bin/pint --dirty
vendor/bin/phpstan analyse
vendor/bin/phpstan analyse -c phpstan-tests.neon
npx vp check --fix
```

`composer dev` starts two queue workers that keep the code they started with. After changing a job, start it again:
a worker stopped with `queue:restart` does not come back by itself.

Tests check the data, not only the response: assert what was stored, not just the redirect or the toast.

PHPStan checks the tests at level 5 (`phpstan-tests.neon`, with Pest's plugin), not at the app's level 10: a null or a
wrong type in a test already fails it when it runs. It is there for what a run can't show, so give it something to
check: type the parameter of a callback that may never run (`fn (Request $req)` in Http fakes, the job class in
`Queue::assertPushed`), and type a helper's model attributes as `array<model-property<JobPosting>, mixed>` so a
misspelled column is caught.

## Docs that follow the code

A pull request that changes how the app works updates the docs in the same pull request, not in a later one:

- [`docs/ARCHITECTURE.md`](ARCHITECTURE.md) when it adds or changes a flow, a queued job or scheduled command, an
  outside service, a table, a state (stage, status, skip reason), or the folder where something lives. Its diagrams
  are Mermaid: check they still render, in the GitHub preview of the file or on mermaid.live.
- [`README.md`](../README.md) when a feature it describes changes.

A change that stays inside one class and changes none of these needs no doc change. Before opening the pull request,
read the diff against both files and say in the description which doc you updated, or why none needed it.

## Demo videos

A short video of a feature, recorded on **sample data only**. The app holds a real CV, salary and job history, so
never record or screenshot the main database. The demo database is separate: connection `demo`, file
`database/demo.sqlite`, filled by `php artisan demo:reset` (seeder: `database/seeders/DemoSeeder.php`).

```bash
npm run dev                                    # or npm run build: the demo server needs the assets
npm run demo -- keyword-autocomplete           # → storage/app/demo-videos/<scenario>-after-<time>.mp4
npm run demo -- keyword-autocomplete --label=before
```

`scripts/demo/record.mjs` resets the demo database, serves it on <http://127.0.0.1:8001> (its own session cookie, so
it never logs you out of the real app), logs in as the demo user, runs the scenario with captions and a visible
cursor, and writes the video and a `.results.md` with the scenario's checks. It exits with 1 when a check fails.

To look around the demo by hand: `php artisan demo:reset`, then
`DB_CONNECTION=demo SESSION_COOKIE=jobs_tracker_demo_session php artisan serve --host=127.0.0.1 --port=8001 --no-reload`,
and choose "Use your password instead": `demo@example.test` / `demo-password`.

### The public demo (demo mode)

The demo anyone can try runs with `DEMO_MODE=true` (see "The public demo" in
[ARCHITECTURE.md](ARCHITECTURE.md)): visitors are signed in as the demo user, the AI answers by rules instead of
Claude, and what would reach the internet, a key or the account is refused with a toast. Its data is the showcase:

```bash
php artisan demo:reset && php artisan demo:state showcase
DEMO_MODE=true DB_CONNECTION=demo SESSION_COOKIE=jobs_tracker_demo_session php artisan serve --port=8001 --no-reload
```

`tests/Feature/DemoPagesTest.php` opens every page that way in CI. A route that needs the internet, a secret or the
account goes in `App\Demo\Demo::REFUSED`.

The same demo runs in the browser, with no server (`demo-wasm/`, see ARCHITECTURE.md). Building it needs Docker with
buildx; the first build compiles PHP (about 20 minutes), later ones take a few. Then check it in a real browser:

```bash
demo-wasm/build.sh        # BUILDER=<your php-wasm-builder clone> to skip the pinned clone
node demo-wasm/check.mjs  # every page, a move, a re-check, a reload; exits 1 on a problem
python3 -m http.server -d demo-wasm/public 8790  # then open http://localhost:8790
```

A route or page that fails only there is often PHP that wants a program (`exec`, `proc_open`), the network, or Fibers,
none of which a tab has.

### Writing a scenario

A scenario is `scripts/demo/scenarios/<name>.mjs` exporting one async function. It receives:

| helper                    | what it does                                                        |
| ------------------------- | ------------------------------------------------------------------- |
| `page`                    | the Playwright page, already logged in; `page.goto('/job-profile')` |
| `caption(text, ms)`       | shows a caption bar until the next one, then waits `ms`             |
| `typeSlowly(text)`        | types at a speed a viewer can follow                                |
| `pause(ms)`               | waits, so the viewer can read the screen                            |
| `php(expression)`         | evaluates PHP against the demo database and returns it as JSON      |
| `check(name, ok, detail)` | records a result for the `.results.md`                              |

End every scenario with `check`s on the stored data through `php(...)`: the video shows the change, the checks prove it.
Keep videos under about a minute. Add sample data to `DemoSeeder` when a scenario needs it; it must stay made up.

Playwright uses its own Chromium when installed (`npx playwright install chromium`), otherwise the newest one in
`~/.cache/ms-playwright`. `ffmpeg` turns the recording into MP4; without it the video stays WebM.

### Sharing a video

Videos stay in `storage/app/demo-videos/` (git-ignored). To show one in a pull request, drag the MP4 into the PR
description on GitHub.
