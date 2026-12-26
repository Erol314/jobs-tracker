# Greenhouse and Ashby Sources Implementation Plan

> **For agentic workers:** implement this plan task by task, in order. Steps use checkbox (`- [ ]`) syntax: tick each one when done.

**Next action:** built. Real-API runs on the demo database read about 470 Greenhouse and 570 Ashby companies per run and
found a "US only" parsing bug, now fixed. Left for the owner: the first run on the live database (Task 6, step 3).

**Goal:** Add Greenhouse and Ashby as job sources. The app reads the public job boards of a list of companies,
drops jobs the owner cannot work from where they are, and stores the rest like any other board's jobs.

**Architecture:** Greenhouse and Ashby have no search across companies, only one board per company. A new table
`ats_companies` holds the companies per provider: a default list shipped with the app (from JobSync, MIT) plus
companies the owner adds by board URL. A shared base class `CompanyBoard` implements `Board::fetch()`. Each run
it reads the companies that were read longest ago, a few at a time in parallel, until a time budget runs out.
`Greenhouse` and `Ashby` only build the URL and map the JSON. Today the place check only runs on what Claude read.
A new pre-check, `PlaceFilter`, runs in `Discovery` before storing and drops jobs whose place clearly does not fit.
It acts only on postings that say whether they are remote, hybrid or on-site, which the four existing boards do not.

**Tech Stack:** Laravel 13, Pest 4, Inertia 3 + Vue, Laravel `Http` client (`Http::pool`), SQLite.

**Spec:** this conversation's findings (no separate spec):

- Sampled 150 companies per provider. Remote software roles found: Greenhouse 211, Ashby 268.
- About half name the US or the Americas. Few name Europe. Almost none say worldwide.
- A bare "Remote" location usually means US-only.
- Default company lists: JobSync's `src/lib/scraper/{greenhouse,ashby}/companies.json`
  (2,421 and 1,860 entries of `{name, token}`, MIT, © 2024 gsync).
- Lever is left out: too few remote software jobs.

## Global Constraints

- Work on branch `feat/ats-sources` (from `origin/main`). Never commit to `main`. Never push. The owner opens the PR.
- Board keys are exactly `greenhouse` and `ashby`. Display names are `Greenhouse` and `Ashby`.
- API endpoints, all public with no key:
    - `https://boards-api.greenhouse.io/v1/boards/{token}/jobs?content=true`
    - `https://api.ashbyhq.com/posting-api/job-board/{token}`
- Requests use the existing polite client settings: user agent `jobs-tracker/1.0 (personal job search)`,
  30 s timeout, `Retry-After` honoured.
- Public repo. No personal details in code, tests or docs. Test profiles live in Serbia (`RS`, Belgrade, Novi Sad).
- `NOTICE.md` credits JobSync's company lists (MIT, with the license text) and the two logos.
- Markdown must pass `vp fmt`. `composer test` and `npm run check` must pass before each commit.
- PHP and front-end lines are 120 characters at most (`lines:check`).
- Screenshots come only from the demo database, never from `database.sqlite`.
- After adding the migration: back up `database.sqlite`, then run `php artisan migrate` on it.

## Review Focus

1. **A bare "Remote" location** (usually US-only in practice) passes the pre-check, and Claude judges eligibility.
   "Remote - US" is dropped for an owner in RS, and "Remote - Europe" is kept. Test in Task 1.
2. **US "City, ST" locations** ("San Francisco, CA") are read as US. An on-site US job is dropped for an RS owner
   who would not move there. Novi Sad on-site is kept when Belgrade with a 100 km radius is a place. Test in Task 1.
3. **A dead or renamed board** (HTTP 404) never fails the run. After 3 misses in a row it is marked gone and
   skipped. Test in Task 3.
4. **The same job seen on Himalayas, then on Greenhouse** becomes one job with an `also_seen` link, not two jobs.
   Company names match by slug. Test in Task 3.
5. **A run that hits the time budget** keeps what it read. The next run starts with the companies read longest
   ago, so the whole list cycles. Test in Task 3.

---

### Task 1: Read places from location text, and drop jobs whose place clearly does not fit

**Files:**

- Create: `app/Discovery/AtsLocation.php`, `app/Discovery/PlaceFilter.php`
- Modify: `app/Discovery/FoundPosting.php`, `app/Discovery/Discovery.php` (`discover()`, after the country filter)
- Test: `tests/Feature/AtsLocationTest.php` (needs the app for `resource_path`), `tests/Feature/PlaceFilterTest.php`

**Interfaces:**

- Produces, in `FoundPosting`: two new trailing constructor parameters.
    - `public ?string $workplace = null`: `'remote'|'hybrid'|'onsite'|null`, where null means the board doesn't say.
    - `public array $places = []`: `list<array{city: ?string, country: ?string}>`, where `country` is an ISO code.
- Produces `AtsLocation::parse(string ...$locations): array{workplace: string, places: list<array{city: ?string,
  country: ?string}>, regions: list<string>}`. Rules:
    - Split each string on `;`, `|`, `or` and `/`.
    - `workplace` is `remote` if any part matches `/\b(remote|anywhere|distributed|work from home)\b/i`, else `hybrid`
      if one matches `/\bhybrid\b/i`, else `onsite`.
    - Remove the remote and hybrid words, brackets and `-`, then split on commas.
    - Reading tokens from the last: `Countries::code()`, a US state code or name, or a Canadian province code gives the
      country. `Europe|EMEA|EU|EEA|Americas|North America|LATAM|APAC|Asia` goes into `regions`.
      `Worldwide|Global|Anywhere` adds nothing. The first token left over is the city.
- Produces `Countries::name(string $code): ?string`: the first name for that code in `countries.json`
  (`RS` gives `Serbia`). `Countries::code()` reads names only, not codes.
- Produces `AtsLocation::allowedCountries(array $parsed): ?array`: for a remote posting, the country names of its
  places (via `Countries::name()`) plus its regions. Null when it names neither, which means no limit.
- Produces `PlaceFilter::keeps(FoundPosting $p, Profile $profile): bool`. False only when provably not a fit:
    - `workplace` null or `remote`: always true. Remote limits are already handled by `allowedCountries`.
    - `hybrid` or `onsite`:
        - false when the mode is not in `$profile->work_modes`;
        - otherwise true when any place's country is in `$profile->workCountries()`, or `Cities::find(city, country)` is
          within `radius_km` (default 50) of one of `$profile->places`;
        - otherwise true when no place has a country, because Claude decides then;
        - otherwise false.

- [x] **Step 1: Write the failing tests**

```php
// tests/Unit/AtsLocationTest.php (uses Tests\TestCase for resource_path)
it('reads remote, regions and US states', function (string $in, string $workplace, array $countries, array $regions) {
    $r = AtsLocation::parse($in);
    expect($r['workplace'])->toBe($workplace)
        ->and(array_values(array_filter(array_column($r['places'], 'country'))))->toBe($countries)
        ->and($r['regions'])->toBe($regions);
})->with([
    ['Remote', 'remote', [], []],
    ['Remote - US', 'remote', ['US'], []],
    ['Remote (Europe)', 'remote', [], ['Europe']],
    ['World Wide - Remote', 'remote', [], []],
    ['San Francisco, CA', 'onsite', ['US'], []],
    ['Belgrade, Serbia; Remote, Germany', 'remote', ['RS', 'DE'], []],
    ['Toronto, ON', 'onsite', ['CA'], []],
    ['Washington, D.C. Metro - hybrid/remote', 'remote', ['US'], []],
]);

// tests/Feature/PlaceFilterTest.php: profile RS, places [Belgrade RS 100 km], work_modes ['remote', 'onsite']
it('keeps remote, near and unknown places and drops far ones', function () {
    expect(PlaceFilter::keeps(posting('remote', []), $profile))->toBeTrue()
        ->and(PlaceFilter::keeps(posting('onsite', [['city' => 'Novi Sad', 'country' => 'RS']]), $profile))->toBeTrue()
        ->and(PlaceFilter::keeps(posting('onsite', [['city' => 'San Francisco', 'country' => 'US']]), $profile))->toBeFalse()
        ->and(PlaceFilter::keeps(posting('hybrid', [['city' => 'Belgrade', 'country' => 'RS']]), $profile))->toBeFalse() // mode
        ->and(PlaceFilter::keeps(posting('onsite', [['city' => 'Nowhereville', 'country' => null]]), $profile))->toBeTrue()
        ->and(PlaceFilter::keeps(posting(null, []), $profile))->toBeTrue();
});

it('does not store postings whose place or remote limit rules the owner out', function () {
    // A fake Board returns four postings that match the keywords, built with AtsLocation::parse() and
    // AtsLocation::allowedCountries():
    // 'San Francisco, CA', 'Remote - US', 'Remote' and 'Remote (Europe)'.
    // Expected: Discovery::run() returns added 2, and only 'Remote' and 'Remote (Europe)' are stored.
});
```

- [x] **Step 2: Run them to make sure they fail**

Run: `php artisan test --filter='AtsLocation|PlaceFilter'`
Expected: FAIL, `Class "App\Discovery\AtsLocation" not found`.

- [x] **Step 3: Implement `AtsLocation`, `PlaceFilter` and the new `FoundPosting` fields.** In
      `Discovery::discover()`, add `array_filter($matched, fn ($p) => PlaceFilter::keeps($p, $profile))` right after the
      country filter. It is not stored, as for the country filter. Put the state codes and names in a `private const`.

- [x] **Step 4: Run the tests until they pass**

Run: `php artisan test --filter='AtsLocation|PlaceFilter|Discovery'`
Expected: PASS. The existing `DiscoveryTest` keeps passing, because existing boards have a null `workplace`.

- [x] **Step 5: Commit**

```bash
git add app/Discovery tests
git commit -m "feat(discovery): read places from location text and drop jobs whose place clearly does not fit"
```

### Task 2: Company lists per provider

**Files:**

- Create: migration `database/migrations/2026_12_26_100000_create_ats_companies_table.php`
- Create: model `app/Models/AtsCompany.php`
- Create: lists `resources/data/ats/greenhouse.json` and `resources/data/ats/ashby.json`, copied as-is from JobSync
- Create: helper `app/Discovery/AtsCompanies.php`
- Modify: `NOTICE.md`
- Test: `tests/Feature/AtsCompaniesTest.php`

**Interfaces:**

- Produces the table `ats_companies`:
    - `id`, `provider` (string 20), `token` (string 120), `name` (string 200)
    - `origin`: `'default'|'user'`
    - `enabled` (bool, default true), `last_fetched_at` (nullable datetime)
    - `misses` (unsigned small int, default 0), `gone_at` (nullable datetime), timestamps
    - `unique(provider, token)`
- Produces `AtsCompany` with casts and scope `due(string $provider)`. The scope returns rows that are enabled and
  not gone, ordered by `origin = 'user'` first, then `last_fetched_at` with nulls first, then ascending.
- Produces `AtsCompanies::syncDefaults(string $provider): int`. It runs `insertOrIgnore` on every list entry as
  `origin = 'default'` and returns how many rows were new. It never re-enables or changes an existing row, so a
  company the owner switched off stays off.

- [x] **Step 1: Write the failing tests:**
    - `it('adds the default list once and keeps the owner's choices')`: sync on `greenhouse` returns `count(json)`.
      Set one row `enabled = false` and sync again. The second sync returns 0 and the row is still disabled.
    - `it('lists user companies first, then the ones read longest ago')`: three rows with different
      `last_fetched_at` and origins, then `AtsCompany::due('greenhouse')->pluck('token')` gives the expected order.
      A gone row and a disabled row are missing.
- [x] **Step 2: Run them to make sure they fail.** Run: `php artisan test --filter=AtsCompanies`. Expected: FAIL,
      table missing.
- [x] **Step 3: Implement the migration, the model and the helper. Copy the two JSON files.** In `NOTICE.md`, add a
      section "JobSync company lists: MIT license" naming the files and "Copyright (c) 2024 gsync", with the MIT text.
- [x] **Step 4: Run the tests until they pass.** Also run `npx vp fmt NOTICE.md`.
- [x] **Step 5: Commit** with `feat(sources): company lists for Greenhouse and Ashby, from JobSync (MIT)`.

### Task 3: `CompanyBoard` base class and the Greenhouse board

**Files:**

- Create: `app/Discovery/Boards/CompanyBoard.php` (abstract), `app/Discovery/Boards/Greenhouse.php`
- Modify: `app/Discovery/Http.php` (add `public const USER_AGENT`, used by `client()` too)
- Modify: `app/Discovery/Boards.php` (add `Greenhouse::class` to `CLASSES`)
- Test: `tests/Feature/GreenhouseBoardTest.php`

**Interfaces:**

- Consumes: `AtsCompany::due()`, `AtsCompanies::syncDefaults()`, `AtsLocation::parse()`,
  `AtsLocation::allowedCountries()`, and the new `FoundPosting` fields.
- Produces `abstract class CompanyBoard implements Board`. Constants:
    - `POOL = 6`: companies read in parallel
    - `PAUSE = 1`: seconds between batches
    - `TIME_BUDGET = 150`
    - `MAX_AGE_DAYS = 60`: older postings are dropped
    - `GONE_AFTER = 3` misses
- `fetch()` works like this:
    1. Calls `syncDefaults($this->key())`.
    2. Takes `due()` in batches of `POOL` and reads each batch with `Http::pool`.
    3. Sends progress as "Reading {name} ({i} of {n})", with the fraction `i / n`.
    4. On 200: maps the JSON, sets `last_fetched_at = now()` and `misses = 0`.
    5. On 404: adds 1 to `misses`, and sets `gone_at = now()` once misses reach `GONE_AFTER`.
    6. On other errors or timeouts: logs a warning and moves on. The company is not marked read.
    7. Stops at `TIME_BUDGET`.
    8. Throws `RuntimeException` only when every request in the run failed.
- Subclasses implement:
    - `protected function endpoint(string $token): string`
    - `protected function postings(array $json, AtsCompany $company): array`, returning `list<FoundPosting>`
    - `public static function tokenFromInput(string $input): ?string`, which accepts a board URL or a bare token
- Greenhouse mapping:
    - `externalId` is `(string) id`, `url` is `absolute_url`, `title` is `title`
    - `company` is `company_name ?? $company->name`
    - `location` is `location.name`
    - `description` is `Html::toText(html_entity_decode(content))`
    - `postedAt` is `first_published ?? updated_at`
    - `workplace`, `places` and `allowedCountries` come from `AtsLocation` on `location.name` and each `offices[].name`
- Greenhouse `homepage()` is `https://www.greenhouse.com/job-board`.
- `tokenFromInput` accepts `boards.greenhouse.io/{t}`, `job-boards.greenhouse.io/{t}[/jobs/…]` and
  `boards-api.greenhouse.io/v1/boards/{t}`. A bare token must match `^[a-z0-9-]+$`.

- [x] **Step 1: Write the failing tests.** Use `Http::fake` on `boards-api.greenhouse.io/*` with a small fixture
      built in the test, and `Sleep::fake(syncWithCarbon: true)`.
    - `it('maps a Greenhouse posting')`: check the fields above, `workplace` `remote`, and HTML entities decoded.
    - `it('drops postings older than 60 days')`.
    - `it('marks a board gone after three 404s and keeps going')`: one company returns 404 three runs in a row and
      ends up with `gone_at` set. The other company's job is stored each time and the run never fails.
    - `it('stops at the time budget and continues with the oldest-read companies next run')`: make each request advance
      time by 40 s through a fake callback. The first run reads 4 of 6 companies, and the second run starts with the 2
      unread ones.
    - `it('links the same job from Himalayas instead of adding it')`: store a Himalayas posting for company "Acme"
      titled "Senior Laravel Developer", then run Greenhouse with the same company and title. Expect one
      `JobPosting` whose `also_seen` includes the Greenhouse URL.
    - `it('reads a token from a board URL')`: a dataset of the URL forms above, plus `'https://example.com'` giving null.
- [x] **Step 2: Run them to make sure they fail.** Run: `php artisan test --filter=GreenhouseBoard`. Expected: FAIL,
      class missing.
- [x] **Step 3: Implement `CompanyBoard` and `Greenhouse`.** Register the board in `Boards::CLASSES`.
- [x] **Step 4: Run `php artisan test --filter='GreenhouseBoard|Discovery'` until it passes.**
- [x] **Step 5: Commit** with `feat(sources): Greenhouse company boards`.

### Task 4: Ashby board

**Files:**

- Create: `app/Discovery/Boards/Ashby.php`
- Modify: `app/Discovery/Boards.php`
- Test: `tests/Feature/AshbyBoardTest.php`

**Interfaces:**

- Consumes `CompanyBoard`.
- Ashby mapping:
    - `externalId` is `id`, `url` is `jobUrl`, `title` is `title`, `company` is `$company->name`
    - `location` is `location` plus `secondaryLocations[].location`, joined with `; `
    - `description` is `descriptionPlain`, falling back to `Html::toText(descriptionHtml)`
    - `postedAt` is `publishedAt`, and `tags` is `[department, employmentType]` without nulls
    - Jobs with `isListed === false` are skipped
- Ashby place rules:
    - `workplace` comes from `workplaceType`: `Remote` gives `remote`, `Hybrid` gives `hybrid`, `OnSite` gives `onsite`.
      When that is missing, `isRemote` gives `remote`, else the value parsed from the location text.
    - `places` comes from `AtsLocation` on the location strings. The country is `address.postalAddress.addressCountry`
      when present, run through `Countries::code()`.
- Ashby `homepage()` is `https://www.ashbyhq.com`. `tokenFromInput` accepts `jobs.ashbyhq.com/{t}[/…]` and
  `api.ashbyhq.com/posting-api/job-board/{t}`. Tokens may hold dots, spaces encoded as `%20`, and mixed case: store
  the token decoded and as given.

- [x] **Step 1: Write the failing tests:**
    - `it('maps an Ashby posting')`: `workplaceType` `Remote` and a secondary location.
    - `it('skips unlisted jobs')`.
    - `it('uses the structured country over the location text')`: location `Belgrade`, `addressCountry` `Serbia`,
      gives `places[0]['country']` equal to `RS`.
    - `it('reads a token from a board URL')`.
- [x] **Step 2: Run `php artisan test --filter=AshbyBoard` and expect it to FAIL.**
- [x] **Step 3: Implement `Ashby` and register it in `Boards::CLASSES`.**
- [x] **Step 4: Run `php artisan test --filter='AshbyBoard|Discovery'` until it passes.**
- [x] **Step 5: Commit** with `feat(sources): Ashby company boards`.

### Task 5: Manage companies from the Sources page

**Files:**

- Create: controller `app/Http/Controllers/AtsCompanyController.php`
- Create: page `resources/js/pages/Sources/Companies.vue`
- Create: link component `resources/js/components/sources/CompanyCount.vue`
- Create: logos `public/images/sources/greenhouse.png` and `public/images/sources/ashby.png`, from each company's
  own site (their sites serve PNG icons)
- Modify: `app/Http/Controllers/SourceController.php`, adding a `companies` prop per board
- Modify: `routes/web.php`
- Modify: `resources/js/components/sources/{SourcesCards,SourcesList,SourcesOverview}.vue`, replacing the
  "Coming next" line with "Coming next: company career pages on Lever."
- Modify: `resources/js/components/sources/BoardLogo.vue`, `NOTICE.md` (the logos sentence)
- Test: `tests/Feature/AtsCompanyControllerTest.php`

**Interfaces:**

- Produces the routes, behind `auth`:
    - `GET sources/{board}/companies` named `sources.companies.index`. Query `q` and `page`, 50 per page.
    - `POST sources/{board}/companies` named `sources.companies.store`. Body `{input: string}`.
    - `PATCH sources/{board}/companies/{company}` named `sources.companies.update`. Body `{enabled: bool}`.
    - A `{board}` that is not a `CompanyBoard` returns 404.
- `store` behaviour:
    1. Reads the token with `tokenFromInput`. If it gets none, the validation error is "Paste the company's
       Greenhouse board address, such as https://job-boards.greenhouse.io/acme." (Ashby: `https://jobs.ashbyhq.com/acme`).
    2. Makes one GET to the endpoint. On 404 the error is "No {Name} job board at that address."
    3. Upserts with `origin = 'user'`, `enabled = true`, `gone_at = null`, `misses = 0`. The name comes from the
       input's company name when the API gives one (Greenhouse `company_name` of the first job), else the token.
- `SourceController@index` adds `companies` to each board: `{total, enabled, user}` for a `CompanyBoard`, null for the
  others.
- `CompanyCount.vue` takes `{ board: string; companies: { total: number; enabled: number; user: number } }`. It
  renders "{enabled} of {total} companies · Manage" and links to `sources.companies.index`.

- [x] **Step 1: Write the failing tests:**
    - `it('adds a company by board URL after checking it exists')`, with `Http::fake` returning 200.
    - `it('rejects an address that is not a board')`, giving the validation error on `input`.
    - `it('rejects a board that does not exist')`, from a faked 404.
    - `it('switches a company off and the next sync leaves it off')`.
    - `it('searches companies by name')`: the Inertia prop `companies.data` holds only matching names.
    - `it('shows company counts on the Sources page')`: `boards.*.companies` is set for greenhouse and ashby, null for
      remotive.
- [x] **Step 2: Run `php artisan test --filter=AtsCompanyController` and expect it to FAIL.**
- [x] **Step 3: Implement the controller and the routes.** The Vite Wayfinder plugin regenerates the route helpers
      in `resources/js/routes`; run `php artisan wayfinder:generate` when Vite is not running. Build the page with the existing `ui` components: search input,
      add form, a table of name, origin, last read and switch, and pagination. Add `CompanyCount` to the three layouts.
- [x] **Step 4: Run `composer test` and `npm run check` until both pass.** Open `/sources` and a companies page in
      the app running on the demo database, and look at all three layouts.
- [x] **Step 5: Commit** with `feat(sources): manage the Greenhouse and Ashby company lists from the Sources page`.

### Task 6: Docs, live database, final check

**Files:**

- Modify: `README.md` (line 19: the boards list, and how the company lists work in one sentence)
- Modify: `docs/ARCHITECTURE.md` (the boards in the diagram, and a paragraph on reading company boards in turn
  within a time budget and on the place pre-check)

- [x] **Step 1: Update the docs, then run `npx vp fmt README.md docs/ARCHITECTURE.md`.**
- [x] **Step 2: Back up the live database, then migrate it.** Run `cp database/database.sqlite
  database/database.sqlite.bak-$(date +%F)`, then `php artisan migrate`. Expected: the `ats_companies` migration
      runs.
- [ ] **Step 3: Ask the owner first, because this stores real jobs in the live tracker and queues Claude checks.**
      Then run each board once against the real APIs: `php artisan jobs:discover greenhouse --now`, then
      `php artisan jobs:discover ashby --now`. Expected: a few hundred companies read within the budget, no error, and
      the counts show on `/sources`. Note found, matched and added for the PR description.
- [x] **Step 4: Run `composer test` and `npm run check` until both pass.**
- [x] **Step 5: Commit** with `docs: Greenhouse and Ashby sources`. Then give the owner a summary for the PR. Do not
      push.
