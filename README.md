# Jobs Tracker

[![tests](https://github.com/Erol314/jobs-tracker/actions/workflows/tests.yml/badge.svg)](https://github.com/Erol314/jobs-tracker/actions/workflows/tests.yml)

A self-hosted job search app that sorts postings by **whether a company can actually hire you**, not only by
keywords, and then tracks each job on a board from inbox to offer.

Job boards filter on tags such as "remote" or "Europe". The facts that decide whether you can be hired are usually
written only in the description: "must be authorized to work in the EU", "contractors welcome", "hiring through
Deel", "office in Berlin, two days a week". Jobs Tracker fetches postings, reads each one with Claude, compares it
with your situation and your CV, and puts the jobs you can really get at the top.

![How Jobs Tracker works: fetch from job boards, filter cheaply, ask Claude whether the company can hire you, score the fit against your CV, track it on a board](docs/images/how-it-works.svg)

How the parts fit together, with diagrams of each flow: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).

## What it does

- **Fetches jobs** from Himalayas, Remotive, Remote OK, Arbeitnow, 4dayweek.io, Jobicy, We Work Remotely and the
  monthly Hacker News "Who is hiring?" thread every six hours, and from the public job boards of companies hiring
  through Greenhouse, Ashby and Lever (a shipped list of about 5,400 companies, plus any you add by board address),
  Workable and Rippling (the companies you add), or takes a job you add by URL or pasted text. When another board
  shows a job from a company on no list, the app looks for that company's board and reads it too
  (`ATS_LEARN_COMPANIES=false` turns this off). On Himalayas it first asks for the jobs open to your country of
  residence, so the few that can hire you are not lost among the rest. Each job page shows the description formatted,
  as the company laid it out, with the original text one click away. Its "Open posting" link goes to the best place to
  apply: the company's own job board when the job was seen there, before the board that found it. When a board such as
  Himalayas would refuse you at its Apply button (its country label leaves yours out) and there is nowhere else to go,
  the job page says so and links to a search for the company's own posting. In the background the app looks for that
  posting itself, on the company's own board, a few jobs at a time.
- **Filters cheaply first.** Must-have and must-not keywords, the countries a remote job is limited to, and for a
  hybrid or on-site job whether you can get to its office are all checked before any AI call. You say where you take
  which work in one table on the Job profile: for example remote, hybrid or on-site within your commute, remote only
  elsewhere in your country and abroad. Working hours are
  checked after the AI has read them from the posting. Remote jobs limited to countries you can't work from are not
  stored. A job that only mentions your keyword in its description, on a board that returns every trade, is not sent
  to the AI. Jobs that fail are auto-skipped with the reason shown, never deleted, and can be restored. A company you
  block from one of its jobs is never processed again: its new jobs are not stored, so they cost no AI call.
- **Asks Claude the hard question:** given where you live, your citizenships and how you can be hired (local
  employee, contractor/B2B, employer-of-record), can this company hire you for this role? The answer is a structured
  verdict (eligible, likely, unclear or not eligible) with a quote from the posting as evidence. A remote job limited
  to other countries (that your target regions or "anywhere else" let in) is kept only when it hires in a way you
  ticked, such as contractors, or when the company is known to hire in your country. When the posting doesn't say
  how it hires, the job is kept, marked "ask them" (or skipped, if you choose so on the Job profile).
- **Compares the job's level with yours** on one ladder (student, junior, mid, senior, lead or staff, principal or
  architect). A job more steps above or below your level than you reach (one each way by default) is skipped; one
  above, within reach, is kept and marked "stretch role". People-manager roles are skipped unless you take them.
- **Compares the languages a job requires with yours** (CEFR level or native). A required language you don't list,
  or a level two steps above yours, skips the job; one step above, or "fluent" when yours is below C1, keeps it with
  a note such as "German C1?". A language that is only a plus never skips a job.
- **Checks pay and the kind of job.** A job whose stated top pay (per month, or per year divided by 12) is below your
  minimum, in your currency, is skipped; other currencies and hourly rates are left alone. Part-time jobs and
  internships are skipped unless you tick them. A required security clearance or citizens-only hiring you don't meet
  counts as not eligible.
- **Computes a fit score you can check.** Claude lists every requirement in the posting and matches each one against
  your CV. The score comes from fixed weights in [`FitScore`](app/Assessment/FitScore.php) (must, important,
  nice to have; strong, partial, none), so every job is scored by the same rule and the breakdown is shown line by
  line.
- **Knows when a verdict is out of date.** Each verdict remembers the CV and profile it was made with. After you
  upload a new CV or change your profile, the board offers to check the jobs in the Inbox and To apply again, and
  says how many checks that is before anything is spent.
- **Remembers companies.** When a posting states a company-wide rule ("we hire contractors in any country"), it is
  stored as a fact about that company and used for its later postings.
- **Tracks applications** on a board (Inbox, To apply, Applied, Interviewing, Offer, Closed) with a timeline per job:
  notes, files, which CV version was sent, and when. Each column's ⓘ says what it means. A job can also be at a step
  inside its stage (screening call, test task, technical or final interview, references; an offer received or being
  negotiated), and a closed job says why: hired, offer declined, rejected, ghosted, withdrawn, posting closed or not
  interested.
- **Searches the board** as you type: company, title or place, forgiving a typo, and words of three or more letters
  in the job description too (the card then shows the matching piece). Or criteria such as `fit:>70`,
  `source:himalayas`, `has:reply` or `-elig:not_eligible`, also from filter buttons. Press `/` to start.
- **Watches Gmail for replies** (optional, read-only). Every hour it looks for mail naming a company you applied to.
  Claude says which application each email is about and what it is: a rejection, an interview invite, a test task,
  an offer. The reply goes on the job's timeline with a suggested stage change, which you accept with one click.
- **Moves jobs for you** (Settings → Automation). Each rule is Off, Suggest or Auto, and you can change its numbers:
  an eligible job with fit ≥ 70 goes to To apply, logging "CV sent" or a "thanks for applying" email moves it to
  Applied, an interview, offer or rejection email suggests the next stage, and once a day jobs left 30 days in the
  Inbox or 21 days in Applied without a reply are suggested for Closed. An automatic move is written on the timeline
  and can be undone from the card. A rule never puts a job back where you moved it from, and never takes a job out of
  Interviewing or Offer by itself.
- **Reads your CV** (PDF, DOCX, ODT, Markdown or text), keeps versions, and extracts skills, languages and domains
  for matching. If Claude can't read it, the CV page says why and reads it again on a click.
- **Writes cover letters** from the job page, with your notes, in the posting's language or one you pick. Claude
  writes from the posting, your CV and the requirements the check found, and may only claim what your CV shows:
  each claim comes with the CV line behind it, and requirements your CV lacks are listed instead of glossed over.
  Paste a letter of your own in the job profile and new letters follow its voice. Edit, copy or download the result.
- **Shows what Claude costs, and stops it on request.** The side panel shows the estimated spend today and this
  month, counted from every call. The Usage page breaks it down per day, per action, per model and per job board,
  with the cost of each eligible job a board brought in, and lists the latest calls. One button pauses all AI use,
  including a Claude Code run already going; what you ask for meanwhile waits and starts when you resume. Set a
  daily or monthly budget and AI use pauses by itself when it is spent (a daily pause lifts the next day). The app
  reads Anthropic's prices from its price page every day; set your own in Settings › AI spend if you need to. In API
  mode, jobs found on the boards can be checked through Anthropic's Batch API at about half the price, back within
  24 hours (Settings › Claude); jobs you add by hand are still checked at once.
- **Looks the way you like:** light, dark or following your system, and themes such as High Contrast (held to WCAG
  AAA), Solarized, a neon Synthwave sunset, Windows 95, Neo-Brutalism, a green-screen Terminal, Frosted Glass or Liquid
  Glass (the glass ones over a background picture of your choice), each shown as a preview in Settings → Appearance. A
  theme is one folder of CSS, downloaded only if you pick it.

## Two ways to run the assessments

| Mode            | How it works                                                                                                                                                                                          | Cost                                                    |
| --------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------- |
| **Claude API**  | A queued job sends each posting to the API with your key (stored encrypted). Haiku by default; one click re-checks a job with Opus. Structured outputs guarantee the answer matches the JSON schema.  | Pay per use, about a tenth of a cent per job with Haiku |
| **Claude Code** | Jobs wait in a queue. The app is also an [MCP](https://modelcontextprotocol.io) server, so a Claude Code session lists the waiting jobs, judges them by the same rules and submits the verdicts back. | Covered by your Claude subscription                     |

## Tech stack

- **Backend:** Laravel 13, PHP 8.5, SQLite, database queue, Laravel Fortify (passwords, 2FA and passkeys),
  `laravel/mcp`, the Anthropic PHP SDK, Valinor (checks job-board and Gmail JSON against typed classes)
- **Frontend:** Vue 3 with Inertia, TypeScript, Tailwind CSS, shadcn-vue components, Wayfinder typed routes
- **Quality:** Pest (700+ tests), PHPStan/Larastan at the highest level (10) with bleedingEdge, strict-rules,
  deprecation rules and two shipmonk rules (the tests at level 5), cognitive-complexity limits, Pint, `vue-tsc`, oxlint
  (type-aware rules plus complexity and size limits), and GitHub Actions running all of them on every push, plus a
  weekly audit of the PHP and npm packages for security advisories

```
app/
  Discovery/    job board clients, keyword and location pre-filters
  Assessment/   prompt, JSON schema, Claude gateway, fit score, result recording
  Location/     cities, regions, distance and timezone checks
  Cv/           CV text extraction and structured CV details
  Mcp/          MCP server, tools and prompts for Claude Code
```

The full map, with a diagram for each flow, is in [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).

## Getting started

Requirements: PHP 8.5+, Composer, Node 24+ (26 recommended: `nvm use` reads `.nvmrc`).

```bash
git clone https://github.com/Erol314/jobs-tracker.git
cd jobs-tracker
composer setup                         # installs dependencies, creates .env and the SQLite database, builds assets
php artisan app:create-owner you@example.com --name="Your Name"   # leave the password empty to use codes only
composer dev                           # web server, queue worker and Vite
```

Open http://localhost:8000 and sign in with your email: the 6-digit code is in the window where `composer dev` runs,
until you [let the app send email](#getting-the-codes-by-email). Then:

1. **Job profile:** where you live, citizenships, how you can be hired, where you take remote, hybrid or on-site
   work, keywords.
2. **CV:** upload your CV.
3. **Settings → Claude:** choose the API mode (paste a key) or Claude Code mode.
4. **Sources:** enable job boards, or add a job by hand.

For Claude Code mode, register the MCP server once:

```bash
claude mcp add jobs-tracker -- php /path/to/jobs-tracker/artisan mcp:start jobs-tracker
```

To fetch jobs and check Gmail on a schedule, run Laravel's scheduler (`php artisan schedule:work`, or a cron entry for
`schedule:run`). This app has a single owner per install: public registration is disabled.

### Updating

After each `git pull`, run `composer update-app`: it installs new dependencies, runs new migrations and rebuilds the
assets. Don't run `composer setup` again: it would replace the app key in `.env`.

### Signing in

- **With a code** (the default once the app can send email). Enter your email, type in the 6 digits. A code works once, for 10 minutes, in the
  browser that asked for it, and is given up after 5 wrong tries. You stay signed in until you sign out.
- **With your password**, if you have one: "Use your password instead" on the sign-in page. Until the app can send
  email, the page opens with the password, and a code (shown in the terminal) is one click away. Without a password
  (an empty one in `app:create-owner`), codes are the way in; Settings → Security can set one later.
- **With a passkey** (fingerprint, face or PIN): add one under Settings → Security. The button appears once you have.

Two-factor codes, when switched on, are asked after a code as well. Other addresses than the owner's get no code, but
the page looks the same for them.

### Getting the codes by email

Fill in the `MAIL_` lines of `.env` with the outgoing (SMTP) server of your mail provider, then start `composer dev`
again. For Gmail, make an [app password](https://myaccount.google.com/apppasswords) (it needs 2-Step Verification):

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=you@gmail.com
MAIL_PASSWORD="the app password"
MAIL_FROM_ADDRESS="you@gmail.com"
```

If email ever stops working, sign in with your password or passkey if you have one, or set `MAIL_MAILER=log` and start
the app again: the code is then back in that window, and at the end of `storage/logs/laravel.log`.

### Watching Gmail for replies

Optional. Gmail has no setting that lets another app read your mail: Google allows it only through an OAuth client,
an app identity you create in a Google Cloud project and then allow to read your mail. The project is free and needs
no billing account. Because the client is yours and only you use it, Google does not review it. Setup takes about 10
minutes, once. **Settings → Email** walks you through it one step at a time, with links straight into your project
and Copy buttons for every value.

1. **Create a project** in the [Google Cloud console](https://console.cloud.google.com/projectcreate), signed in with
   the Gmail account to watch. Any name works.
2. **Turn on the Gmail API** for it:
   [Gmail API](https://console.cloud.google.com/apis/library/gmail.googleapis.com) → Enable.
3. **Describe the app** in [Google Auth Platform](https://console.cloud.google.com/auth/overview) (older consoles:
   "OAuth consent screen"):
    - Get started: an app name, your address as support and contact email, audience **External**.
    - Data Access → Add or remove scopes: `https://www.googleapis.com/auth/gmail.readonly` only.
    - Audience → Test users → **Add users**: the Gmail address you will connect. Leave the status at "Testing":
      publishing needs a home page and privacy policy URL, which a personal install does not have. In "Testing",
      Google ends the access after 7 days; Settings → Email then shows **Reconnect**, one click to renew it.
4. **Create the client:** Clients → Create client → type **Web application**. Under "Authorized redirect URIs", add
   the URI shown in **Settings → Email** (for example `http://localhost:8000/gmail/callback`). Paste the client ID
   and secret into Settings → Email and save.
5. **Connect Gmail.** Google warns that it "hasn't verified this app". That is expected for a personal app: choose
   Advanced → Go to … (unsafe), then allow read access.

What is read and kept:

- **Which mail:** only mail that names a company in Applied, Interviewing or Offer. Sent mail, chats, Promotions and
  Social are left out. When a company first reaches Applied, its mail is searched back to the job's posting date, or
  60 days when that is unknown; after that, each check looks only at mail since the last one. Notes in brackets and
  legal forms are dropped from the name first, so "Tailspin Travel d.o.o. (via a recruiter)" is searched as
  "Tailspin Travel".
- **Already read:** each message is stored once by its Gmail ID, and Claude sorts it once. Later checks skip it.
- **What is stored:** the sender, subject, date, Gmail's short preview, and Claude's verdict.
- **Email bodies:** fetched only while Claude reads them, and never stored.

A reply the check finds shows at once, before Claude reads it: on the Replies page, on its likely job (the one whose
company the sender or subject names), and as a badge on the board card. In Claude Code mode the app then starts
Claude Code on this computer to sort it, with your subscription; **Sort now** does the same, or type
`/mcp__jobs-tracker__check-replies` in Claude Code yourself. To remove
access, click **Disconnect**, or remove the app at <https://myaccount.google.com/permissions>.

### Mail providers

Gmail is the only provider so far. The rest of the feature (the hourly check, Claude's sorting, the MCP tools, the
Replies page) talks to the mailbox only through [`MailProvider`](app/Mail/MailProvider.php), so another provider
(Outlook through Microsoft Graph, or any mailbox over IMAP) plugs in without changing it. To add one:

1. Implement `MailProvider`: search (turn a `MailSearch` into the provider's own search), message metadata, plain-text
   body, revoke and a web link. Throw `MailAuthFailed` only when the owner has to reconnect.
2. Add it to [`MailProviders::ALL`](app/Mail/MailProviders.php) under a short key, which is stored with the account and
   each message.
3. Add its connect flow (a controller that creates the `MailAccount`) and its setup steps on Settings → Email, as
   [`GmailConnectionController`](app/Http/Controllers/GmailConnectionController.php) and
   [`GmailSetupWizard`](resources/js/components/GmailSetupWizard.vue) do for Gmail.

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
