# Architecture

How Jobs Tracker is built, in diagrams. Each one answers a single question, and each is followed by the places in
the code where that part lives. The diagrams are [Mermaid](https://mermaid.js.org), so GitHub draws them and they are
changed in the same pull request as the code they describe.

1. [The big picture](#1-the-big-picture): what talks to what
2. [From job board to Inbox](#2-from-job-board-to-inbox): how a posting is filtered and checked
3. [Two ways to ask Claude](#3-two-ways-to-ask-claude): API mode and Claude Code mode
4. [Replies from Gmail](#4-replies-from-gmail): how an email becomes a stage suggestion
5. [Life of a job](#5-life-of-a-job): the states a job and its check go through
6. [Data model](#6-data-model): the tables and how they connect

Then: [design decisions](#design-decisions) and [where things live](#where-things-live).

## 1. The big picture

Jobs Tracker is one Laravel app for one owner, run on their own computer. Everything slow (fetching boards, asking
Claude, reading mail) runs on the queue, so the web pages stay fast.

```mermaid
flowchart LR
    owner(["👤 Owner<br/>in the browser"]) --> ui

    subgraph app ["Jobs Tracker: Laravel + SQLite, on your machine"]
        ui["Web UI<br/>Vue 3 + Inertia"] --> core["Laravel app<br/>controllers + domain code"]
        core -- dispatches --> queue[["Queue worker"]]
        sched["Scheduler<br/>boards every 6 h<br/>mail every hour"] --> queue
        mcp["MCP server<br/>jobs-tracker"]
    end

    subgraph outside ["Outside the app"]
        boards["Job boards<br/>Himalayas · Remotive<br/>Remote OK · Arbeitnow<br/>4dayweek.io · Jobicy<br/>We Work Remotely · HN Who is hiring<br/>Greenhouse · Ashby · Lever<br/>Workable · Rippling"]
        gmail["Gmail<br/>read-only"]
        claudeApi["Claude API<br/>your API key"]
        claudeCode["Claude Code<br/>your subscription"]
    end

    queue -- fetch postings --> boards
    queue -- search + read mail --> gmail
    queue -- API mode --> claudeApi
    queue -- "Claude Code mode:<br/>starts it headless" --> claudeCode
    mcp <-. "MCP tools" .-> claudeCode

    classDef ext fill:#eef2ff,stroke:#6366f1,color:#1e1b4b
    class boards,claudeApi,claudeCode,gmail ext
```

| Part         | What it does                                                                                              |
| ------------ | --------------------------------------------------------------------------------------------------------- |
| Web UI       | Board, job pages, CV, job profile, replies, sources and settings. Vue pages served through Inertia.       |
| Laravel app  | Validates input, stores data, and decides what to queue. The domain code lives in folders by topic.       |
| Scheduler    | `jobs:discover` every 6 h, `mail:sync` hourly, `ai:batches` every 5 min (`routes/console.php`).           |
| Queue worker | Runs the slow work: one queued job per board fetch, per Claude check, per email, per CV read.             |
| MCP server   | Lets a Claude Code session read the waiting work and save verdicts, with the same rules as the API mode.  |
| SQLite       | All state: jobs, checks, companies, CVs, mail metadata, settings. Secrets (API key, OAuth) are encrypted. |

**Background activity.** Pages don't poll on their own. Every Inertia response carries the shared `activity` prop
([`BackgroundActivity`](../app/Activity/BackgroundActivity.php)): boards being fetched with their progress, checks
under way (not those held for the Batch API or by the daily limit), the CV being read, replies being sorted, and
`stalled` when work waits and no queue worker takes it. While that list is not empty, the layout asks `GET /activity`
(`useActivityPolling` in [`useActivity.ts`](../resources/js/composables/useActivity.ts)): every 2-3 seconds while a
bar moves, slower while nothing changes, once a minute when nothing runs (that catches work the scheduler starts), never while the tab is hidden. Its `version` is a hash of
what pages show (counts and last changes of checks, jobs, replies, CVs, boards and AI calls); when it changes, the
open page reloads its props (`useActivityReload`, held while a card is dragged), and the AI meter with them (`ai`). The bar at the top of every page and
the line in the header say what runs. A 401/419 answer says the owner is signed out.

## 2. From job board to Inbox

The checks run cheapest first, so Claude only sees postings that can matter. Postings in another trade, remote
jobs limited to countries the owner can neither work from nor target, and hybrid or on-site jobs in a place the owner
could not get to (by the same rules the place check applies after Claude reads a job) are not stored. Both read the
profile's "where × how" table ([`LocationRules`](../app/Location/LocationRules.php)): for each zone a job can be in
([`Zone`](../app/Location/Zone.php): within the commute of a place, elsewhere in the home country, a relocation
country, a target region, anywhere else), the work modes the owner takes there. Hybrid and on-site can't be ticked for
the last two. A remote job limited to countries is kept when one of them is in a row with remote ticked, or when
"anywhere else" has remote (`Profile::takesRemoteFrom`). A place whose zone can't be told (no country, or a city in
the home country with no place to measure from) is kept for Claude. The table reaches Claude as plain sentences
(`LocationRules::describe`), the same ones the profile page shows under it. Not storing them matters: a keyword
search or a company's full job board can return hundreds of those. Neither are jobs from a company the owner **blocked**
(from one of its jobs; the list, with Unblock, is on the Job profile page). Blocking also skips that company's jobs
still in the Inbox, drops their checks that have not started, and turns off its company board; jobs the owner already
moved on stay where they are. They are found again on a later run if the profile changes. A stored job that fails a check is
never deleted: it is **auto-skipped** with the reason shown, and the owner can restore it. A job the owner adds by
hand goes straight to Claude, because they already chose it.

Boards are read politely. Himalayas searches by keyword, so each search is read page by page, newest first, with a
1 s pause between requests, until a page brings nothing new or only old jobs (or 25 pages, or 3 minutes for the
run). A "too many requests" answer is retried once after the wait the server asks for; if it refuses again, the run
keeps what it already read. An optional free API key, added with a short wizard on the Sources page and
checked with Himalayas before it is saved, raises its limit. Himalayas also knows which countries each job can hire
from: when the profile has a country of residence, each keyword is first searched for jobs open to that country (a few
dozen, which a thousand other remote jobs would otherwise push past the page limit), then without a country. Himalayas'
Apply button refuses anyone without a work permit for the countries it lists for a job, and those lists are sometimes
narrower than the company's posting. So a board that gates applying (`GatesApply`) makes the job page warn when none of
the owner's countries is listed (`ApplyBlock`: residence, citizenships, the EU with EU work authorization). The job
page's "Open posting" and the board card's link icon take the best of the addresses the job was found at (`ApplyLinks`:
a company board, then a board that lets anyone apply, then a gating board; the finder first within a rank). When one of
them is free of the gate, the warning is one line saying "Open posting" goes there (and where the company's own posting
places the job, when `OwnPostings` found it); otherwise it offers a web search for the company's own posting.
`ats:learn` also looks for that company's own posting (`OwnPostings`, below), so some such jobs get a free link within a
few runs.
The schedule reads every board each `JobBoard::EVERY_HOURS` (6). "Fetch all now" on the Sources page leaves out the
boards read without an error within that time, so a press between two scheduled runs doesn't ask the same boards
again; a board's own "Fetch now" still reads it at any time.

Greenhouse, Ashby, Lever, Workable and Rippling have no search across companies: each company has its own public board. The app
keeps a list of companies per host (the default list comes from [JobSync](https://github.com/Gsync/jobsync), MIT; the
owner adds companies by board address and switches off the ones they never want). Each run reads the owner's companies
first, then the learned ones (below), then the ones read longest ago, six at a time with a 1 s pause, for at most 150 seconds, so the whole list is
read over several runs. Postings older than 60 days are left out. Greenhouse is read without descriptions (about 16
times less data), and only a job with a keyword in its title is then read in full. Lever has a second host for EU
companies (`jobs.eu.lever.co`); those are stored with an `eu:` token prefix. Workable ships no list (only the
companies the owner adds), and its board answer only says whether a job is remote: for a company with a non-remote job
whose title holds a keyword, its jobs API is asked once for hybrid or on-site. Rippling ships no list either, and its
board lists only titles: a job whose title holds a keyword is read from its own address, at most 15 a company. A board that answers "not found" three
runs in a row is marked gone. Their free-text locations ("Remote - US", "San Francisco, CA", "Remote (Europe)") are
read into remote, hybrid or on-site, countries and regions, which feed the two "not stored" checks above.

The lists also grow on their own. Every run of another board remembers, as a `company_leads` row
([`CompanyLeads`](../app/Discovery/CompanyLeads.php)), each new company in its fresh postings that are open to the owner
(keyword match or not): the name, one job title, the hints the board gives (4dayweek's company website, Jobicy's and
Himalayas' company slug) and any Greenhouse, Ashby, Lever, Workable or Rippling link in the text (HN posts often have one). Names
are compared without legal forms, so "TRM Labs Inc." and "trm labs" are one company; companies already on a list and
blocked ones are skipped. Half an hour after each run, `ats:learn` ([`LearnCompanies`](../app/Discovery/LearnCompanies.php))
looks up 20 waiting companies: a linked board is taken as it is; otherwise the hints, the name with dashes, the name
run together and a name like "Chess.com" without its web ending are tried on Greenhouse, Ashby, Lever and Rippling, and a board counts only if it lists the job the company was seen
with or gives the same company name (a common word can be another company's board). Workable is never guessed, only
followed from a link: it blocks an IP after a handful of requests, which would also stop its regular reading. A found
board becomes a "learned" company; a company already listed is left as it is. Each company is tried once. A host that
limits requests is left alone for the rest of the run, and a company that needed it waits for the next one.
The same command then takes 10 jobs a gating board won't let the owner apply to (`ApplyBlock`, nowhere else to go),
still in the Inbox or To apply ([`OwnPostings`](../app/Discovery/OwnPostings.php)). It finds the company's board (on
a list, a found lead, or the lookup above, then added as learned) and asks it for the job by title
(`CompanyBoard::find`: same words, else one related title, as `Duplicates` compares them). A match is added to the
job's `also_seen` with where that board places it, so "Open posting" goes there. The keyword and place filters of a
regular read don't apply: the job is already stored. Each job is looked up once (`own_posting_checked_at`).
`ATS_LEARN_COMPANIES=false` turns all of this off.

So boards are read in three ways. All three end in the same list of postings, which goes through the checks below.

```mermaid
flowchart TB
    subgraph search["Search by keyword: Himalayas"]
        K["Your keywords<br/>(up to 5)"] --> Q["Ask the board:<br/>jobs matching 'laravel'"]
        Q --> PG["Next page,<br/>newest first, 1 s pause"]
        PG --> ST{"Nothing new, only old jobs,<br/>25 pages or 3 min?"}
        ST -- no --> PG
    end
    subgraph feed["Whole feed: Remotive · Remote OK · Arbeitnow · 4dayweek.io · Jobicy · We Work Remotely · HN Who is hiring"]
        F["The board's latest jobs, all trades<br/>(4dayweek.io, Jobicy: engineering only;<br/>We Work Remotely: back-end and full-stack;<br/>HN: this month's thread, one post per company);<br/>Arbeitnow, 4dayweek.io, Jobicy page by page<br/>until jobs seen before, 1 s pause"]
    end
    subgraph company["Company by company: Greenhouse · Ashby · Lever · Workable · Rippling"]
        CL[("Company list<br/>2,421 / 1,860 / 1,160 / none by default<br/>+ ones you add")] --> DUE["Pick: yours first,<br/>then read longest ago"]
        DUE --> B6["Read 6 boards at once<br/>(every job each company has open),<br/>1 s pause"]
        B6 -. "Greenhouse: titles only;<br/>a keyword in the title?" .-> FULL["Read that job in full"]
        FULL -.-> LOC
        B6 --> R{"Board answered?"}
        R -- "not found" --> MISS["Miss counted;<br/>3 in a row = gone"]
        R -- yes --> LOC["Read location text:<br/>remote / hybrid / on-site,<br/>countries, regions"]
        B6 --> T{"150 s used?"}
        T -- no --> DUE
        T -- "yes: the rest<br/>wait for the next run" --> STOP["Stop"]
    end
    ST -- yes --> OUT["Postings, then<br/>keyword match and<br/>the checks below"]
    F --> OUT
    LOC --> OUT
    MISS -.-> CL
```

The difference that matters: a search asks the board for your keywords, so it brings few, relevant postings. A feed
or a company board brings everything, any trade, and the keyword match happens here; that is why most of what they
return is never stored. There, a keyword only in the description is usually a passing mention (a presales job at a
company whose SDKs include PHP), so such a job is filed as auto-skipped without a check; one named after the keyword
in its title or tags is checked. A company board is also only as wide as the company list: a company not on it is
never seen there, until another board shows one of its jobs and its board is learned.

A board's answer is checked against a small typed class per board while it is read
([Valinor](https://github.com/CuyZ/Valinor)). A broken optional field (tags, a date that is not a date) is dropped
and logged, and the posting is kept without it; a broken required field (id, title, link) leaves the posting out,
also logged. Either way the rest of the board is still read. An answer without a list of
postings counts as a failed read. From there on the code works with typed objects, not `array<string, mixed>`.

Descriptions are stored as text, so Claude and the board search read them as they are. Boards send HTML, which is
kept as Markdown (headings, bold, lists and links survive); `description_format` says which of the two a job has. A
job added by hand from a link reads the page's schema.org `JobPosting` (title, company, location, description),
which most career sites carry for search engines, or else the page's main content as Firefox's Reader View would
find it ([Readability](https://github.com/fivefilters/readability.php)); that is Markdown
too. Text pasted by hand stays plain text, like every description saved before Markdown was kept. The job page shows
either one formatted (plain text by guessing its headings and lists) with the original text one click away.

```mermaid
flowchart TD
    A["Job board"] --> B{"Mentions a<br/>must-have<br/>keyword?"}
    B -- no --> X1["Not stored<br/>(another trade)"]
    B -- yes --> L{"Remote job open<br/>to your countries?"}
    L -- "no: limited to<br/>other countries" --> X4["Not stored<br/>(found again if your<br/>countries change)"]
    L -- yes --> P{"Hybrid or on-site<br/>in a place you<br/>can get to?"}
    P -- "no: too far,<br/>or a mode you don't want" --> X5["Not stored"]
    P -- "yes, or remote,<br/>or not said" --> K{"Company<br/>blocked?"}
    K -- yes --> X6["Not stored"]
    K -- no --> C{"Seen<br/>before?"}
    C -- "same board id or URL" --> X2["Ignored"]
    C -- "same company + title<br/>on another board" --> X3["Link added to<br/>the existing job"]
    C -- new --> E{"Passes the<br/>cheap checks?"}
    E -- "no: must-not keyword,<br/>keyword only in the description*,<br/>company can't hire you" --> S1["Auto-skipped<br/>reason shown, restorable"]
    M["Added by hand<br/>URL or pasted text"] --> G
    E -- yes --> G["Claude reads the posting<br/>with your profile and CV"]
    G --> H["The app records<br/>eligibility + quote<br/>fit score<br/>work mode, distance, hours<br/>company hiring fact"]
    H --> I{"Hireable, in a<br/>place and hours<br/>that work?"}
    I -- no --> S2["Auto-skipped<br/>with the exact reason"]
    I -- yes --> J["📥 Inbox<br/>ranked by eligibility and fit"]

    classDef skip fill:#fef2f2,stroke:#ef4444,color:#7f1d1d
    classDef good fill:#ecfdf5,stroke:#10b981,color:#064e3b
    classDef claude fill:#fff7ed,stroke:#f97316,color:#7c2d12
    class X1,X2,X3,X4,X5,X6,S1,S2 skip
    class J good
    class G claude
```

\* On boards that return every trade. Himalayas searched by your keywords, so there a description match counts.

- Fetching, the keyword match, the duplicate check and the cheap checks:
  [`Discovery`](../app/Discovery/Discovery.php), with one client per board in
  [`app/Discovery/Boards`](../app/Discovery/Boards).
- The duplicate check: [`Duplicates`](../app/Discovery/Duplicates.php). A posting from the last 30 days is the same job
  when it has the same company and title, or a related title (one contains the other; text in brackets must agree)
  and mostly the same description (80% of the shorter one's word triples), whatever the company: boards add suffixes
  to titles, cut them off, or keep a company's old name. A duplicate is not stored; its link goes to the first job's
  `also_seen`.
- The keyword preview on the job profile: `GET /job-profile/keyword-preview`
  ([`KeywordPreviewController`](../app/Http/Controllers/KeywordPreviewController.php)) tries draft keywords on the
  jobs found in the last 30 days with the same `Keywords::mentionsAny`, in Discovery's order (no must-have: dropped;
  then a must-not: skipped). Postings dropped by the keyword match are not stored, so it can show what fewer keywords
  lose but not what a new must-have would add.
- Each board's JSON, as typed classes: [`app/Discovery/Json`](../app/Discovery/Json), checked while it is read by
  [`BoardJson`](../app/Discovery/BoardJson.php) with [`LooseJson`](../app/Support/LooseJson.php), which drops a
  broken optional field (logged) instead of the whole value.
- Boards read page by page (Arbeitnow, 4dayweek.io, Jobicy): one loop in [`PagedFeed`](../app/Discovery/PagedFeed.php)
  (pauses, refused pages, when to stop); each board gives it only how to ask for a page and read one posting.
- Descriptions: board HTML to Markdown in [`Html`](../app/Discovery/Html.php) (on
  [league/html-to-markdown](https://github.com/thephpleague/html-to-markdown), with `Posting*Converter` classes for
  headings, list items and links, and `LayoutTableConverter` for tables); a job page read from a link in
  [`PageFetcher`](../app/Ingest/PageFetcher.php); shown on the job page by
  [`PostingText`](../app/Ingest/PostingText.php) and
  [`PostingDescription.vue`](../resources/js/components/PostingDescription.vue).
- What Claude is asked, and the shape of its answer: [`PromptBuilder`](../app/Assessment/PromptBuilder.php) and
  [`AssessmentSchema`](../app/Assessment/AssessmentSchema.php).
- The answer as typed objects: [`Verdict`](../app/Assessment/Verdict/Verdict.php) and its parts in
  [`app/Assessment/Verdict`](../app/Assessment/Verdict), read from the API, from Claude Code, or from a stored row
  (`JobAssessment::verdict()`). The stored JSON keeps the schema's keys, which the job page reads.
- What happens with the answer: [`AssessmentRecorder`](../app/Assessment/AssessmentRecorder.php), which uses
  [`FitScore`](../app/Assessment/FitScore.php) and [`LocationCheck`](../app/Location/LocationCheck.php).
- A company-wide rule ("we hire contractors anywhere") is stored as a `CompanyHiringFact` and used for that company's
  later postings, both in the cheap checks and in the prompt.
- A remote job limited to countries the owner neither lives in nor moves to (let in by a target region or "anywhere
  else") is judged by [`HiringRouteRule`](../app/Location/HiringRouteRule.php), in the app, not by Claude: a
  contractor or employer-of-record route the posting offers and the owner ticked keeps Claude's verdict; employee
  only is skipped (`hiring_route`) unless a `CompanyHiringFact` says the company can hire in the owner's country; a
  posting that doesn't say is kept as **ask them** with eligibility `unclear` (the card shows a badge), or skipped
  when the owner unticks `profiles.ask_when_route_unsaid`. Claude's "not eligible" is lifted to `unclear` only when
  it flags the country limit as the only obstacle (`eligibility.only_country_limit`); its own verdict stays in the
  stored JSON, the rule's goes to `job_assessments.eligibility`.
- The job's level (Claude's `seniority`, read onto the ladder by [`Seniority`](../app/Assessment/Seniority.php),
  old free-text verdicts included) against the owner's: [`SeniorityRule`](../app/Assessment/SeniorityRule.php)
  skips it (`seniority`) beyond `profiles.seniority_reach_up` / `seniority_reach_down`, notes "stretch role" above
  within reach, and skips people-manager roles (`manages_people`) unless `takes_manager_roles`. It runs inside
  `LocationCheck`, so it shares its stored result (`data.location`, with `notes` for the card) and its re-apply.
- The languages the job requires (Claude's `languages_required`: language, a
  [`LanguageLevel`](../app/Assessment/LanguageLevel.php) or "fluent", required) against `profiles.languages` (rows of language and level):
  [`LanguageRule`](../app/Assessment/LanguageRule.php) skips it (`language`) for a required language the owner
  doesn't list or a level two steps above theirs, and notes one step above ("German C1?") or "fluent" over a level
  below C1. Old verdicts list names only and count as not required. Claude no longer weighs language in the verdict.
  Also inside `LocationCheck`, after the seniority rule.
- Pay and employment type, last: [`SalaryRule`](../app/Assessment/SalaryRule.php) skips (`salary`) when Claude's
  `salary.max` (a month, or a year / 12) is below `profiles.min_salary` in `profiles.salary_currency`; another
  currency or an hourly rate decides nothing. [`EmploymentTypeRule`](../app/Assessment/EmploymentTypeRule.php) skips
  (`employment_type`) a stated `employment_type` not in `profiles.employment_types` (default full-time, fixed-term,
  freelance project). Both inside `LocationCheck`, where the first rule that skips gives the reason.

## 3. Two ways to ask Claude

The owner picks a mode in Settings → Claude. Both modes build the same instructions and save the answer through the
same `AssessmentRecorder`, so a job gets the same verdict either way.

```mermaid
sequenceDiagram
    autonumber
    participant App as Jobs Tracker
    participant Q as Queue worker
    participant API as Claude API
    participant CC as Claude Code
    participant MCP as MCP server

    rect rgba(99, 102, 241, 0.08)
    Note over App,API: API mode: pay per use, your API key
    App->>Q: AssessJobPosting (status: queued)
    Q->>Q: daily limit, profile complete?
    Q->>API: prompt + JSON schema (structured output)
    API-->>Q: verdict, requirements, location facts
    Q->>App: AssessmentRecorder saves it
    end

    rect rgba(249, 115, 22, 0.08)
    Note over App,MCP: Claude Code mode: covered by your subscription
    App->>App: check waits (status: waiting)
    App->>Q: "Check now" (job, board or settings), or a job added by hand
    Q->>CC: claude -p, headless, only this app's MCP tools
    CC->>MCP: get-assessment-instructions
    CC->>MCP: list-waiting-jobs
    loop each waiting job
        CC->>MCP: submit-assessment
        MCP->>App: AssessmentRecorder saves it
    end
    end
```

In Claude Code mode the owner can also open their own Claude Code session and run the `check-jobs` prompt; it uses
the same tools. When the app starts Claude Code itself, it runs it in an empty folder with no shell, file or web
tools, because posting text is untrusted. The prompt goes in through standard input, not the command line: Windows
cuts a long command line off without saying so. On Windows the app also finds `claude.exe`, or the `claude.cmd` that
npm installs, under the user's profile folder. It checks at most 20 jobs per run (1-50 in Claude settings): more waiting
jobs get one queued run per batch, so no run outgrows Claude's context or time limit, a failed run loses only its
own batch, and a posting that hides instructions can sway only the jobs in its batch.

- API mode: [`AssessJobPosting`](../app/Jobs/AssessJobPosting.php) → [`LlmGateway`](../app/Ai/LlmGateway.php). Every
  API caller depends only on that interface and catches only `LlmException` and `AiPaused`. The container binds it to
  [`MeteredGateway`](../app/Ai/MeteredGateway.php), which checks the pause and the budgets before each call and writes
  the answer to the usage ledger, around [`AnthropicGateway`](../app/Ai/Providers/AnthropicGateway.php), the only class
  that calls the Claude API. The adapter maps Claude's stop reasons to one `AnswerStatus` (ok, refused, empty) and
  turns the SDK's errors into an `LlmException` with `ClaudeError`'s plain words. A second provider is a second
  adapter behind the same wrapper (issue #57).
  With `DEMO_MODE` on (`config('app.demo')`, the public demo), the wrapper holds
  [`DemoGateway`](../app/Demo/DemoGateway.php) instead: [`DemoAnswers`](../app/Demo/DemoAnswers.php) answers each
  task by simple rules over the same inputs (where the posting lets you work, which known technologies it names and
  the CV shows), marked as made up, with no network and no key. Pause, budgets and the ledger behave as with Claude.
- Claude Code mode: [`RunClaudeCodeCheck`](../app/Jobs/RunClaudeCodeCheck.php) →
  [`AgentCli`](../app/Ai/AgentCli.php), bound to [`ClaudeCodeCli`](../app/Assessment/ClaudeCodeCli.php), and the tools
  and prompts in [`app/Mcp`](../app/Mcp). The runs for replies and cover letters use the same interface. A runner
  checks the pause and writes the ledger itself, since only it can stop the program mid-run and read its usage.
- Choosing the mode and moving waiting work between modes: [`Assessments`](../app/Assessment/Assessments.php).

**Batch checks.** In API mode the owner can turn on "Cheaper, slower checks for found jobs"
(`app_settings.batch_checks`). Checks nobody waits for then go through Anthropic's Message Batches API at the batch
price (about half): jobs found on the boards, jobs a location rule brings back, bulk re-checks and waiting checks moved
to the API. A job added or re-checked by hand is still checked at once. `Assessments::queue(..., canWait: true)` holds
such a check (`job_assessments.in_batch`, status queued) instead of dispatching it.
[`BatchChecks`](../app/Assessment/BatchChecks.php) (it uses the Anthropic adapter directly: batches are an
Anthropic feature, not part of `LlmGateway`), run by `ai:batches` every five minutes, first reads the batches
sent (`job_assessments.batch_id`): an ended batch's answers are saved through the same `AssessmentRecorder` and the
ledger as `api_batch`, an errored request fails its check, and a cancelled or expired one is held for the next batch.
Then it sends the held checks as one batch once the newest is five minutes old, as many as the daily limit leaves. A
pause or a spent budget keeps checks held and cancels batches still running; turning the setting off sends the held
checks on their own. The board card says "in a batch" and the job page says the answer comes within 24 hours.

Cover letters, written on request from the job page, use the same two modes. In API mode
[`WriteCoverLetter`](../app/Jobs/WriteCoverLetter.php) calls the gateway; in Claude Code mode
[`RunClaudeCodeCoverLetter`](../app/Jobs/RunClaudeCodeCoverLetter.php) starts the same locked-down run with the
`write-cover-letters` prompt, which reads the letter with `list-waiting-cover-letters` and saves it with
`submit-cover-letter`. Both build the request with [`CoverLetterPrompt`](../app/CoverLetter/CoverLetterPrompt.php):
the posting, the CV, the requirements from the job's latest check, the owner's notes and, when set, a letter the
owner wrote, whose voice is matched. Both save through [`CoverLetters`](../app/CoverLetter/CoverLetters.php). Every
claim about the owner comes back with the CV fact behind it; anything the posting asks applicants to do is shown to
the owner, never done in the letter.

**Pausing AI use.** The owner can stop everything that spends tokens at once
([`AiUse`](../app/Assessment/AiUse.php), `app_settings.ai_paused_at`). While paused, `MeteredGateway` and `ClaudeCodeCli`
throw `AiPaused` instead of calling Claude, and a Claude Code run under way is stopped within a second. The jobs
catch it and leave their row as it was; the MCP tools that hand out work refuse, so the owner's own Claude Code
session stops too. What the owner asks for meanwhile (a new job, a re-check, a letter, sorting replies) is queued
as usual but not started. Resuming sends all held work out again: queued API work, the Claude Code runs that were
asked for (each with its own model, `job_assessments.run_model`), and CVs left unread or without keywords. A job
that finds its row already done does nothing, so work queued twice is paid for once.
The switch and the spend sit in the side panel ([`AiMeter`](../resources/js/components/AiMeter.vue), shared prop
`ai` from [`AiSpend`](../app/Usage/AiSpend.php): paused, and today's and this month's cost summed from `ai_calls`);
it asks for that prop again every 30 seconds, so background work shows up while the page stands still.

**Budgets.** Settings › AI spend holds a daily and a monthly limit in USD (`app_settings.ai_budget_day`,
`ai_budget_month`, empty = none). [`AiBudget`](../app/Usage/AiBudget.php) sums `ai_calls` before every call (in
`AiUse::ensureNotPaused()`) and after every recorded one, and pauses AI use when a budget is spent, with the reason in
`app_settings.ai_paused_reason` ([`PauseReason`](../app/Enums/PauseReason.php): owner, day_budget, month_budget).
Calls already under way finish, so a budget can be passed by those (a Claude Code run counts when it ends). A
scheduled check every five minutes lifts a daily pause on the next day, or turns it into a monthly one when the month
is spent too; a monthly pause waits for the owner. Resume is refused while a budget is spent; raising the budget in
the settings lifts its pause. The meter shows each budget as a bar and the reason for a pause.

**Prices.** The code holds no price: every one is in `model_prices`. The API does not give prices, so
[`AnthropicPrices`](../app/Usage/AnthropicPrices.php) reads them from the markdown version of Anthropic's price page
(`ai:prices`, asked every hour, reads once 23 hours have passed, so a computer asleep at the time catches up; also a
"Check prices now" button). It takes the first table by its column headings (input, 5-minute cache write, cache read,
output), names each model by the API's id ("Claude Opus 5.5" → `claude-opus-5-5`), and reads Haiku 5.5's second row
as its price for prompts over 100,000 tokens, and the Batch API table into `batch_input_usd` / `batch_output_usd`
(a batch call costs the price that counts with that share off, its cache tokens too; ledger `via` = `api_batch`).
What it read is checked first: a missing column, a price that breaks
the usual pattern (output below input, a cache read dearer than input) or a page listing under half the known models
leaves the prices as they were and stores the reason in `app_settings.prices_error`, shown in the settings. A price
that changed gets `changed_at`. The owner's own price (`own_*` columns, set in Settings › AI spend) wins over
Anthropic's; a long prompt still pays Anthropic's long-prompt price. A new price counts from then on: calls recorded
without any price get their cost from it, and priced calls keep what they cost then. The Usage page names models
without a price and warns when the prices have not been read for a week. The demo data and the tests read a saved
copy of the page, `database/data/anthropic-pricing.md` (left out of the formatter).

## 4. Replies from Gmail

Once a job is marked Applied, the app watches the mailbox for mail that names its company (from To apply already,
while the "application sent" rule is on). Only the headers and a short snippet are stored; the body is fetched again
for the one Claude call that reads it.

```mermaid
sequenceDiagram
    autonumber
    participant S as Scheduler (hourly)
    participant Sync as SyncMailbox
    participant G as Gmail (read-only)
    participant C as Claude (API or Claude Code)
    participant App as Jobs Tracker
    actor O as Owner

    S->>Sync: mail:sync
    Sync->>App: companies of jobs in (To apply,) Applied, Interviewing, Offer
    Sync->>G: search mail naming those companies since last check
    G-->>Sync: message ids
    Sync->>G: headers of the new ones
    Sync->>App: store sender, subject, snippet, likely job
    Sync->>C: sort the new replies
    G-->>C: the body, fetched for this call only (never stored)
    C-->>App: which application, and what it is:<br/>rejection, interview, test task, offer…
    App->>App: email added to the job's timeline,<br/>the stage rule decides: suggest, move or nothing
    O->>App: Replies page: accept or dismiss
    App->>App: on accept, the job moves stage
```

- The search and storage: [`SyncMailbox`](../app/Jobs/SyncMailbox.php) and [`MailSearch`](../app/Mail/MailSearch.php).
- Sorting: [`ClassifyReply`](../app/Jobs/ClassifyReply.php) in API mode, or
  [`RunClaudeCodeReplies`](../app/Jobs/RunClaudeCodeReplies.php) with the `list-waiting-replies` and
  `submit-reply-verdict` tools; both save through [`ReplyClassification`](../app/Mail/ReplyClassification.php).
- Which stage and step a reply points to, and which rule decides: [`ReplySuggestion`](../app/Mail/ReplySuggestion.php).
- Gmail sits behind the [`MailProvider`](../app/Mail/MailProvider.php) interface; nothing after the sync knows which
  provider is used. Gmail's answers are checked against the typed classes in
  [`app/Mail/Gmail/Json`](../app/Mail/Gmail/Json) by [`ApiJson`](../app/Support/ApiJson.php), the job boards'
  mapper; an answer in another shape fails the sync run with the reason, instead of storing empty fields.

## 5. Life of a job

A job has a **stage** on the board, which the owner moves (or accepts from a reply), and a **check** by Claude, which
runs in the background. Auto-skipped jobs keep their stage and are hidden from the board until the owner restores them
or moves them to an open stage; after that they are never auto-skipped again. Only a job still in the Inbox is
auto-skipped: a check that runs again on a job the owner already works on updates its verdict but leaves it on the
board. A job in To apply that a check rule put there (below) is not yet the owner's: when a new check would skip it,
the rule takes back its move and the job is skipped in the Inbox. While a check runs again, the card keeps its last verdict and says "checking again…". Each verdict keeps a hash of the
profile and CV it was made with ([`Profile::verdictHash()`](../app/Models/Profile.php)), so after a new CV the board
offers to check the outdated jobs in the Inbox and To apply again ([`Rechecks`](../app/Assessment/Rechecks.php)),
saying how many checks that is first. The diagram shows the usual path: the owner can move a job to any stage, from the board or from the job's own page.

**Stage rules** ([`StageRules`](../app/Board/StageRules.php), set in Settings → Automation) can make some moves
themselves; ⚡ marks them in the diagram. Each rule is Off, Suggest (a chip on the card, or on the reply) or Auto (the
move, a timeline entry naming the rule, and Undo on the card). A job remembers who set its stage
(`stage_set_by`: `owner` or `rule:<key>`) and where it was before, so a rule never puts a job back into a stage the
owner moved it out of, and Undo knows where to go. Rules only move forward or to Closed (except a check rule taking
back its own move, above; Undo then also ends the skip), never touch auto-skipped jobs, and never take a job out of Interviewing or Offer (a rejection or offer email there is only suggested). The
time rules run daily (`jobs:stage-rules`).

```mermaid
stateDiagram-v2
    direction LR
    [*] --> Inbox: found or added
    Inbox --> Skipped: fails a check
    Skipped --> Inbox: owner restores
    Skipped --> ToApply: owner moves it on
    Inbox --> ToApply: ⚡ eligible, fit ≥ 70<br/>⚡ likely, fit ≥ 80
    ToApply --> Skipped: ⚡ a new check fails it<br/>(only after a ⚡ move)
    ToApply --> Applied: ⚡ CV sent,<br/>"thanks for applying"
    Inbox --> Applied: ⚡ CV sent
    Applied --> Interviewing: ⚡ interview, test task
    Interviewing --> Offer: ⚡ offer
    Applied --> Closed: ⚡ rejected, ⚡ ghosted,<br/>withdrawn…
    Interviewing --> Closed
    Offer --> Closed: hired,<br/>offer declined
    Inbox --> Closed: ⚡ not interested (30 days)
    Closed --> [*]

    ToApply: To apply
    Skipped: Auto-skipped
    note right of Applied
        From here on, replies in Gmail
        are watched for this company
    end note
```

```mermaid
stateDiagram-v2
    direction LR
    [*] --> Queued: API mode
    [*] --> Waiting: Claude Code mode
    Waiting --> Queued: owner switches to API
    Queued --> Waiting: owner switches to Claude Code<br/>(not if already sent in a batch)
    Queued --> Done: Claude answered
    Queued --> Failed: API error, no key
    Waiting --> Done: verdict saved over MCP
    Waiting --> Waiting: run ended without a verdict,<br/>error shown, try again
    Done --> [*]
    Failed --> [*]
```

Each check is its own row: a re-check (for example with Opus) adds a new one, and the job shows the latest.

Stages: [`Stage`](../app/Enums/Stage.php) and [`ClosedReason`](../app/Enums/ClosedReason.php). Check states:
[`AssessmentStatus`](../app/Enums/AssessmentStatus.php). Skip reasons: [`SkipReason`](../app/Enums/SkipReason.php).

## 6. Data model

The main tables. `profiles` and `app_settings` hold one row each: the app has a single owner. `profiles.location_rules`
holds the "where × how" table as zone → work modes (a missing row reads as `LocationRules::DEFAULT`).

```mermaid
erDiagram
    COMPANIES ||--o{ JOB_POSTINGS : posts
    COMPANIES ||--o{ COMPANY_HIRING_FACTS : "known to"
    JOB_POSTINGS ||--o{ JOB_ASSESSMENTS : "checked by"
    JOB_POSTINGS ||--o{ JOB_EVENTS : "timeline"
    JOB_POSTINGS ||--o{ COVER_LETTERS : "letters for"
    CV_VERSIONS |o--o{ COVER_LETTERS : "written from"
    JOB_POSTINGS |o--o{ MAIL_MESSAGES : "replies about"
    JOB_POSTINGS |o--o{ COMPANY_HIRING_FACTS : "learned from"
    CV_VERSIONS |o--o{ JOB_EVENTS : "sent in"
    PROFILES }o--o| CV_VERSIONS : "active CV"
    MAIL_ACCOUNTS ||--o{ MAIL_MESSAGES : "found in"
    JOB_POSTINGS |o--o{ AI_CALLS : "tokens spent on"

    COMPANIES {
        string name
        string normalized_name
        datetime blocked_at "never process its jobs"
        string block_note
    }
    JOB_POSTINGS {
        string title
        string url
        string source "board or manual"
        text description
        string description_format "markdown or text"
        json allowed_countries
        string stage
        string stage_set_by "owner or rule:<key>"
        string suggested_stage "from a rule"
        string skip_reason
    }
    JOB_ASSESSMENTS {
        string model
        string status
        string eligibility
        int fit_score
        json data "full answer"
        string profile_hash "CV and profile it was judged with"
        bool in_batch "held for the Batch API"
        string batch_id "the batch it was sent in"
    }
    COMPANY_HIRING_FACTS {
        string country
        bool can_hire
        json routes "employee, contractor, EOR"
        text evidence
    }
    JOB_EVENTS {
        string type "note, stage, email, cv sent…"
        text body
        datetime occurred_at
    }
    COVER_LETTERS {
        string status "queued, waiting, done, failed"
        string language
        text generated_text "draft from Claude"
        text text "edited by the owner"
        json data "claims with CV evidence, gaps, posting asks"
    }
    CV_VERSIONS {
        string label
        text text
        json details "skills, languages, domains"
        text read_error "why Claude could not read it"
    }
    PROFILES {
        json citizenships
        json hiring_routes
        boolean ask_when_route_unsaid
        string seniority "a Seniority step"
        int seniority_reach_up
        json languages "rows: language, level"
        json employment_types "EmploymentType values taken"
        json must_have_keywords
        json places
        string timezone
        text cover_letter_sample
    }
    MAIL_ACCOUNTS {
        string provider
        string email
        text refresh_token "encrypted"
    }
    MAIL_MESSAGES {
        string subject
        string snippet
        string status
        string category
        string suggested_stage
        string suggested_step
    }
    ATS_COMPANIES {
        string provider "greenhouse, ashby, lever, workable or rippling"
        string token "the board's address"
        string name
        string origin "default or user"
        bool enabled
        datetime last_fetched_at
        int misses "not found in a row"
        datetime gone_at
    }
    AI_CALLS {
        string action "check, recheck, reply, cover_letter, cv_read, keywords"
        string via "api or claude_code"
        string model
        int input_tokens
        int output_tokens
        decimal cost_usd "estimate"
        int shared_by "parts of one call"
        string source "the job's board"
    }
```

`ats_companies` is the list of company boards Greenhouse, Ashby, Lever, Workable and Rippling are read from. It is
linked to nothing: a job found there is stored like any other, under its board, and matched to `companies` by name.
Its `origin` says where a row came from: `default` (the shipped list), `user` (added by board address) or `learned`
(found by `LearnCompanies`). `company_leads` holds the companies other boards showed that no list had, with `status`
pending, found (and the board it found) or missing; it is linked to nothing either. `job_postings.also_seen` lists the
other addresses of a job: `{source, url}` from other boards, plus `location` for the company's own posting.

`ai_calls` is the usage ledger: one row for every call to Claude, written in the two places that call it,
[`MeteredGateway`](../app/Ai/MeteredGateway.php) (API and batch answers, tokens from the answer, cost from
[`Prices::of()`](../app/Usage/Prices.php), a [`Price`](../app/Usage/Price.php) per model from `model_prices`, see
Prices above) and [`ClaudeCodeCli`](../app/Assessment/ClaudeCodeCli.php) (tokens and cost as Claude Code reports them). Each caller
says what the call is for with an [`AiTask`](../app/Usage/AiTask.php). A Claude Code run that checks several jobs
writes one row for each, splitting its tokens and cost evenly (`shared_by`), so sums per action and per board need no
other table. A check is a `recheck` when the job already had a finished verdict; a retry after a failed check is not. Checks the owner runs from their own Claude Code session through the MCP tools are not in it:
those tokens never reach the app.
The Usage page ([`UsageController`](../app/Http/Controllers/UsageController.php),
[`UsageReport`](../app/Usage/UsageReport.php)) sums it for a period: per day and action (the chart), per action, per
model and per board. A row of a shared run counts as `1/shared_by` call. The board table also counts the jobs checked
there whose latest verdict is eligible, for the cost of each eligible job.

`job_search` is the full-text index for board search: an SQLite FTS5 table (trigram tokenizer, so any part of a word,
without regard to case or accents) with one row per job, its rowid the job's id, holding the title, company name,
location and description. Triggers on `job_postings` and on company names keep it in step; nothing in the app writes
to it. The board filters its cards in the browser ([`boardSearch.ts`](../resources/js/lib/boardSearch.ts)). Plain
words of three or more letters also go to `GET /board/search`
([`BoardSearchController`](../app/Http/Controllers/BoardSearchController.php)), which returns the board jobs holding
all of them, each with a piece of its description; those jobs count as matching those words, and the card shows the
piece when the word is not in its title, company or location. Negated words and `key:value` clauses are checked only
in the browser, so `company:acme` never matches a description that names Acme.

Tables from the Laravel starter kit (users, passkeys, cache, queue) are left out.

## Design decisions

- **Cheap checks before Claude.** Keywords, duplicates, allowed countries and known company facts cost nothing, so
  they run first. A board run stores at most 30 new jobs, and only those that pass are sent to Claude.
- **Untrusted JSON is checked where it comes in.** PHPStan proves the code agrees with its types, but it cannot see
  what a board sends. Each posting is mapped to a typed class at the edge (Valinor), so a changed or broken API shows
  up as one logged, skipped posting instead of a crash or a wrong value further on. Gmail's answers are mapped the
  same way. Claude's assessment is mapped too, more leniently: every field is optional (Claude Code may send a key
  of the wrong type, and old stored verdicts differ), so a broken field is dropped and logged and the rest is kept;
  a missing eligibility verdict reads as unclear. PHPStan runs at its highest level, so no untyped value is used
  without a check.
- **Claude reads, the app decides.** Claude extracts facts (eligibility with a quote, each requirement, where and
  when the job is worked). The fit score and the location rule are computed by the app with fixed rules, so every
  job is judged the same way and a profile change applies at once.
- **Skip, never delete.** Every automatic decision on a stored job is visible with its reason and can be undone.
  Only postings that can never fit the current profile (another trade, a country list without yours) are not stored.
- **Posting and email text is untrusted.** It goes to Claude as data. Claude Code, when started by the app, gets only
  this app's MCP tools: no shell, files or web. On the job page a description is HTML built by league/commonmark from
  the stored text, with any HTML in the posting escaped, only http(s) and mailto links, and images shown as links
  (`PostingTextSafetyTest` runs known XSS payloads through every path).
- **Store as little mail as possible.** Read-only Gmail access, mail is searched only for companies applied to, and
  email bodies are never stored.
- **One owner, one machine.** SQLite and a database queue: nothing to host, and the data stays on the owner's
  computer.
- **No work on a database that misses a migration.** SQLite reads an unknown column name as a string, so code that
  needs a new column reads wrong data without an error. While a migration file has not run, pages, the app's own
  commands (`jobs:`, `mail:`, `ai:`) and queued jobs stop with "run `php artisan migrate`"
  ([`PendingMigrations`](../app/Support/PendingMigrations.php)); `migrate` and the other framework commands still run.
  Like Rails' CheckPending it asks the database only after the migrations folder changed (a stamp file keeps the
  folder's time), so a request pays a few microseconds; a database restored from an older backup is not noticed.
- **An emailed code instead of a password.** It proves the address, so it signs in without anything to remember
  ([`EmailCode`](../app/Auth/EmailCode.php)). Only a keyed hash is stored, tries are counted outside the session, and a
  stranger's address looks the same as the owner's.

- **Themes are folders, not code paths.** A theme (Settings → Appearance) is a folder in `resources/js/themes` with
  a `theme.json` and a `theme.css` that restyles the components through their colour variables and `data-slot`
  attributes. Each `theme.css` is built as a file of its own and sent only to those who picked that theme
  ([`Themes`](../app/Support/Themes.php) checks the `theme` cookie against the folders), so a theme costs the others
  nothing, and no file outside the folder names a theme (`themes.test.ts`).
- **Wallpapers are shown as they are; the tint keeps text readable.** A theme that shows pictures behind the app
  ("wallpaper": true) gets the Background picker; [`Wallpapers`](../app/Support/Wallpapers.php) reads the `wallpaper`
  cookie and puts the picture on `<html>` for the first paint: sharp, plus a blurred copy for panels that look frosted,
  so nothing big blurs live. Colours are not changed, so the theme's see-through colours are checked over black (light
  look) and white (dark look), the worst any picture can be (`themeContrast.test.ts`). An uploaded picture
  ([`WallpaperImage`](../app/Support/WallpaperImage.php)) is kept as one sharp WebP (at most 2560 px on its longest
  side) and a small blurred one (`storage/app/private/wallpapers/<user>/`), not the original. An upload from before
  this kept only pale blurred copies: Settings asks for it again.

## Where things live

```
app/
  Auth/         the owner's account and the emailed sign-in code
  Discovery/    job board clients, keyword and location pre-filters, duplicate check, HTML to Markdown,
                learned companies
  Ingest/       a job added by hand: reading its page; formatting a description for the job page
  Ai/           the AI interfaces (gateway, agent program), the metering wrapper, the provider adapters
  Demo/         the public demo (DEMO_MODE): what it turns off, the AI that answers by rules
  Assessment/   prompt, JSON schema, Claude Code runner, fit score, recording results, pause
  Location/     cities, regions, distance and time zone checks
  Cv/           CV text extraction, CV details and keyword suggestions
  CoverLetter/  cover letter prompt and answer schema, asking for a letter and saving it
  Mail/         mail provider interface, Gmail client, reply sorting and stage suggestions
  Mcp/          MCP server, tools and prompts for Claude Code
  Jobs/         queued work: discover, assess, classify reply, sync mailbox, write cover letter, run Claude Code
  Board/        stage rules: moves and suggestions made by Settings → Automation
  Enums/        stages, statuses, verdicts, skip reasons, stage rules
  Support/      helpers with no app dependencies: JSON reading, text, upload limits, pending migrations, themes
  Http/         controllers for the pages
resources/js/
  pages/        Board, Jobs, Cv, JobProfile, Replies, Sources, settings
  components/   shared Vue components (shadcn-vue)
  themes/       one folder per theme (theme.json + theme.css), see its README
routes/
  web.php, settings.php   pages
  console.php             schedule (boards, learned companies, mail, daily stage rules)
  ai.php                  MCP server
local/          optional and git-excluded: additions kept on one machine (see below)
```

**Local extensions.** `local/src/` autoloads as `Local\`. When it holds `Local\LocalServiceProvider`,
[`bootstrap/providers.php`](../bootstrap/providers.php) loads it, and it can add job boards with `Boards::extend()`.
They run, store and show on the Sources page like the built-in ones. Without that folder nothing changes.

**The public demo.** With `DEMO_MODE=true`, [`Demo`](../app/Demo/Demo.php) holds what changes, in one place:
[`DemoMode`](../app/Http/Middleware/DemoMode.php) (placed before the auth check) signs every visitor in as the one
user and refuses the routes that would fetch from the internet, change a key or mail settings, or change the account,
with a toast that says why; adding a job works with pasted text, not by fetching its link. Outbound HTTP is an error
(`Http::preventStrayRequests()`), the scheduled work that fetches is skipped, Claude Code is never looked for, and
the AI is [`DemoGateway`](../app/Demo/DemoGateway.php): `AppSetting::current()` reads as API mode with a key and no
batches, without saving that. Its data is `demo:reset` plus the `showcase` state
([`DemoShowcase`](../database/seeders/DemoShowcase.php)): the other pages' states and jobs in every stage, each
checked through `AssessJobPosting` by the demo's AI. Pages get a `demo` prop and show a banner.

### Which way dependencies point

`tests/Unit/ArchitectureTest.php` checks these on every run:

- `Enums/` and `Support/` use nothing else from `app/`: they are the bottom layer anything may use.
- `Models/` don't use `Jobs/`, `Http/`, `Console/`, `Mcp/` or `Providers/`. Code that queues work for a model lives
  on the job, such as `DiscoverJobs::queueFetch($board)`.
- Only `Http/` uses `Http/`, and nothing uses `Console/`: they are the top layer.
- Pest's `php` preset (no `dd`, `dump`, `var_dump`...) and `security` preset (no `eval`, `exec`, `unserialize`,
  `rand`...). `md5`/`sha1` are allowed in four classes that only build cache keys and stored fingerprints.

The other folders do call each other (a check queues a job, the job calls the check), so there is no rule between
them.
