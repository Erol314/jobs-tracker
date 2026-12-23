# Jobs Tracker

[![tests](https://github.com/Erol314/jobs-tracker/actions/workflows/tests.yml/badge.svg)](https://github.com/Erol314/jobs-tracker/actions/workflows/tests.yml)

A self-hosted job search app that sorts postings by **whether a company can actually hire you**, not only by
keywords, and then tracks each job on a board from inbox to offer.

Job boards filter on tags such as "remote" or "Europe". The facts that decide whether you can be hired are usually
written only in the description: "must be authorized to work in the EU", "contractors welcome", "hiring through
Deel", "office in Berlin, two days a week". Jobs Tracker fetches postings, reads each one with Claude, compares it
with your situation and your CV, and puts the jobs you can really get at the top.

## What it does

- **Fetches jobs** from Himalayas, Remotive, Remote OK and Arbeitnow every six hours, or takes a job you add by URL
  or pasted text.
- **Filters cheaply first.** Must-have and must-not keywords, the countries a remote job is limited to, work mode,
  commute distance and working-hours window are all checked before any AI call. Jobs that fail are auto-skipped with
  the reason shown, never deleted, and can be restored.
- **Asks Claude the hard question:** given where you live, your citizenships and how you can be hired (local
  employee, contractor/B2B, employer-of-record), can this company hire you for this role? The answer is a structured
  verdict (eligible, likely, unclear or not eligible) with a quote from the posting as evidence.
- **Computes a fit score you can check.** Claude lists every requirement in the posting and matches each one against
  your CV. The score comes from fixed weights in [`FitScore`](app/Assessment/FitScore.php) (must, important,
  nice to have; strong, partial, none), so every job is scored by the same rule and the breakdown is shown line by
  line.
- **Remembers companies.** When a posting states a company-wide rule ("we hire contractors in any country"), it is
  stored as a fact about that company and used for its later postings.
- **Tracks applications** on a board (Inbox, Shortlisted, Applied, In process, Offer, Closed) with a timeline per job:
  notes, files, which CV version was sent, and when.
- **Watches Gmail for replies** (optional, read-only). Every hour it looks for mail naming a company you applied to.
  Claude says which application each email is about and what it is: a rejection, an interview invite, a test task,
  an offer. The reply goes on the job's timeline with a suggested stage change, which you accept with one click.
- **Reads your CV** (PDF, DOCX, ODT, Markdown or text), keeps versions, and extracts skills, languages and domains
  for matching.

## Two ways to run the assessments

| Mode            | How it works                                                                                                                                                                                          | Cost                                                    |
| --------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------- |
| **Claude API**  | A queued job sends each posting to the API with your key (stored encrypted). Haiku by default; one click re-checks a job with Opus. Structured outputs guarantee the answer matches the JSON schema.  | Pay per use, about a tenth of a cent per job with Haiku |
| **Claude Code** | Jobs wait in a queue. The app is also an [MCP](https://modelcontextprotocol.io) server, so a Claude Code session lists the waiting jobs, judges them by the same rules and submits the verdicts back. | Covered by your Claude subscription                     |

## Tech stack

- **Backend:** Laravel 13, PHP 8.3, SQLite, database queue, Laravel Fortify (2FA and passkeys), `laravel/mcp`,
  the Anthropic PHP SDK
- **Frontend:** Vue 3 with Inertia, TypeScript, Tailwind CSS, shadcn-vue components, Wayfinder typed routes
- **Quality:** Pest (170+ tests), PHPStan/Larastan at level 7, Pint, `vue-tsc`, and GitHub Actions running all of
  them on every push

```
app/
  Discovery/    job board clients, keyword and location pre-filters
  Assessment/   prompt, JSON schema, Claude gateway, fit score, result recording
  Location/     cities, regions, distance and timezone checks
  Cv/           CV text extraction and structured CV details
  Mcp/          MCP server, tools and prompts for Claude Code
```

## Getting started

Requirements: PHP 8.3+, Composer, Node 22+.

```bash
git clone https://github.com/Erol314/jobs-tracker.git
cd jobs-tracker
composer setup                         # installs dependencies, creates .env and the SQLite database, builds assets
php artisan app:create-owner you@example.com --name="Your Name"
composer dev                           # web server, queue worker and Vite
```

Open http://localhost:8000, log in, then:

1. **Job profile:** where you live, citizenships, how you can be hired, work modes, keywords.
2. **CV:** upload your CV.
3. **Settings → Claude:** choose the API mode (paste a key) or Claude Code mode.
4. **Sources:** enable job boards, or add a job by hand.

For Claude Code mode, register the MCP server once:

```bash
claude mcp add jobs-tracker -- php /path/to/jobs-tracker/artisan mcp:start jobs-tracker
```

To fetch jobs and check Gmail on a schedule, run Laravel's scheduler (`php artisan schedule:work`, or a cron entry for
`schedule:run`). This app has a single owner per install: public registration is disabled.

### Watching Gmail for replies

Optional. The app reads Gmail through your own Google OAuth client, with read-only access.

1. In [Google Cloud](https://console.cloud.google.com), create a project and enable the **Gmail API**.
2. **OAuth consent screen:** choose External, add the scope `https://www.googleapis.com/auth/gmail.readonly` and
   your own address as a user, then **Publish app** so its status is "In production". While the status is
   "Testing", Google ends the access every 7 days. Google does not review an app that only you use. When you
   connect, it warns that the app is unverified: choose Advanced, then Go to … (unsafe).
3. **Credentials → Create credentials → OAuth client ID**, type Web application. Under Authorized redirect URIs, add
   the URI shown in **Settings → Email** (for example `http://localhost:8000/gmail/callback`).
4. Paste the client ID and secret in **Settings → Email**, save, then click **Connect Gmail**.

What is read and kept:

- **Which mail:** only mail received since your earliest active application (at most 60 days back) that names a
  company in Applied, In process or Offer. Sent mail, chats, Promotions and Social are left out.
- **What is stored:** the sender, subject, date, Gmail's short preview, and Claude's verdict.
- **Email bodies:** fetched only while Claude reads them, and never stored.

In Claude Code mode, the replies wait until you type `/mcp__jobs-tracker__check-replies` in Claude Code. To remove
access, click **Disconnect**, or remove the app at <https://myaccount.google.com/permissions>.

## Development

```bash
composer test        # Pint, PHPStan and the Pest suite
npm run check        # formatting and lint for the frontend
npm run types:check  # vue-tsc
npm run demo -- keyword-autocomplete   # demo video on sample data
```

Branches, checks and demo videos: [docs/WORKFLOW.md](docs/WORKFLOW.md).

Built with the help of Claude Code; the product design, decisions and review are mine.

## License

[PolyForm Noncommercial 1.0.0](LICENSE): free to use, change and share for any noncommercial purpose, including
running it for your own job search. Commercial use, such as selling it or offering it as a paid service, is not
allowed. Files from the Laravel starter kit stay under MIT; see [NOTICE.md](NOTICE.md).
