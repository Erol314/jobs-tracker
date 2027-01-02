<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Assessment\BatchChecks;
use App\Discovery\Boards\Greenhouse;
use App\Discovery\Boards\Himalayas;
use App\Discovery\Boards\Remotive;
use App\Enums\AiAction;
use App\Enums\AssessmentMode;
use App\Enums\AssessmentStatus;
use App\Enums\MailStatus;
use App\Enums\ReplyCategory;
use App\Enums\SkipReason;
use App\Mail\ReplyClassification;
use App\Models\AiCall;
use App\Models\AppSetting;
use App\Models\AtsCompany;
use App\Models\Company;
use App\Models\CvVersion;
use App\Models\JobAssessment;
use App\Models\JobBoard;
use App\Models\JobPosting;
use App\Models\MailMessage;
use App\Models\ModelPrice;
use App\Models\Profile;
use App\Usage\AiBudget;
use App\Usage\AiSpend;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Named sample states on top of the demo data, for screenshots and demo videos: `php artisan demo:state <name>`.
 * Each state finds the demo jobs by company, so it works on any demo database the seeder made.
 */
final class DemoStates
{
    /** Paragraphs of the demo cover letter: one line each, as Claude writes it. */
    private const LETTER_PARAGRAPHS = [
        'Dear Fabrikam Health team,',
        'Your Full-Stack Developer role asks for Laravel and Vue on a product people rely on every day, and that is '
            .'the work I have done for the last five years.',
        'At Example Software I build a multi-tenant B2B SaaS in Laravel 11 and Vue 3 with Inertia.js, including '
            .'invoicing and payment integrations that run on Redis queues. I have worked with PHP for nine years and '
            .'test with Pest.',
        'I live in Belgrade, so the hybrid setup works well for me. I would be glad to talk about how I can help your '
            .'team.',
        "Kind regards,\nDemo Developer",
    ];

    /** @var array<string, string> name => what it adds */
    public const STATES = [
        'verdicts' => "Claude's verdict on each demo job (the seeder adds it too)",
        'checks' => 'a check waiting for the queue worker and one that failed',
        'waiting-checks' => 'Claude Code mode with two checks waiting to be run',
        'replies' => 'one sorted reply of every kind',
        'source-error' => 'a job board whose last run failed',
        'empty-board' => 'no jobs at all',
        'new-cv' => 'a newer CV made active after the checks, so their verdicts are outdated',
        'cover-letter' => 'a cover letter Claude wrote for the job in To apply',
        'cv-read-error' => 'API mode, and a newer active CV that Claude could not read',
        'skipped-jobs' => 'fourteen more auto-skipped jobs, at least one for each common skip reason',
        'ai-spend' => 'twelve days of Claude calls, from three boards, for the side panel and the Usage page',
        'blocked-companies' => '18 companies blocked, two with notes: enough for the search box',
        'apply-blocked' => 'Himalayas jobs labelled Spain only: Northwind Payments is also on its own Greenhouse board '
            .'and on Remotive, Contoso Logistics is nowhere else',
        'batch-checks' => 'API mode with batch checks on: one check held for the next batch, one sent in a batch',
        'ai-budget' => 'ai-spend with budgets set, today\'s spent: AI use paused for the daily budget; '
            .'an own price for Sonnet 5.5 (on top of the saved copy of Anthropic\'s prices), a call from a model '
            .'with no price',
        'learned-companies' => 'three company boards learned from jobs on other boards, and one added by the owner',
        'stretch-role' => 'Tailspin Travel read as a lead role, one step above the demo owner: kept, noted '
            .'"stretch role"',
        'language-note' => 'Northwind Payments asks for English C2, one step above the demo owner\'s C1: kept, '
            .'noted "English C2?"',
        'ask-them' => 'Contoso Logistics remote in Poland only, not saying how it hires: kept, marked "ask them"',
        'showcase' => 'the public demo: replies, skipped jobs, learned companies, a letter, AI spend, and sixteen more '
            .'jobs in every stage, checked by the demo\'s AI (DemoShowcase)',
    ];

    public static function apply(string $name): void
    {
        match ($name) {
            'verdicts' => self::verdicts(),
            'checks' => self::checks(),
            'waiting-checks' => self::waitingChecks(),
            'replies' => self::replies(),
            'source-error' => self::sourceError(),
            'empty-board' => JobPosting::query()->delete(),
            'new-cv' => self::newCv(),
            'cover-letter' => self::coverLetter(),
            'cv-read-error' => self::cvReadError(),
            'skipped-jobs' => self::skippedJobs(),
            'ai-spend' => self::aiSpend(),
            'blocked-companies' => self::blockedCompanies(),
            'apply-blocked' => self::applyBlocked(),
            'ai-budget' => self::aiBudget(),
            'batch-checks' => self::batchChecks(),
            'learned-companies' => self::learnedCompanies(),
            'stretch-role' => self::stretchRole(),
            'language-note' => self::languageNote(),
            'ask-them' => self::askThem(),
            'showcase' => DemoShowcase::apply(),
            default => throw new InvalidArgumentException(
                "Unknown demo state \"{$name}\". Known: ".implode(', ', array_keys(self::STATES)),
            ),
        };
    }

    /** One verdict of each kind. Jobs that already have a check keep it, so applying it twice changes nothing. */
    private static function verdicts(): void
    {
        $verdicts = [
            'Northwind Payments' => ['eligible', 86, 'Remote within the EU; contractors welcome.', 'remote_regions'],
            'Contoso Logistics' => ['likely', 72, 'Remote in Europe, Serbia not named.', 'remote_regions'],
            'Fabrikam Health' => ['unclear', 64, 'Hybrid in Belgrade; office days not given.', 'hybrid'],
            'Tailspin Travel' => ['eligible', 91, 'Remote worldwide.', 'remote_worldwide'],
            'Woodgrove Bank' => ['not_eligible', 58, 'On-site in Amsterdam, EU work permit required.', 'onsite'],
        ];
        foreach ($verdicts as $company => [$verdict, $fit, $reason, $remote]) {
            $job = self::job($company);
            if ($job === null || $job->assessments()->exists()) {
                continue;
            }
            $job->assessments()->create([
                'model' => 'claude-haiku-5-5', 'status' => AssessmentStatus::Done,
                'eligibility' => $verdict, 'fit_score' => $fit,
                'data' => [
                    'eligibility' => [
                        'verdict' => $verdict, 'reason' => $reason, 'quote' => ($job->location_text ?? 'Remote').'.',
                    ],
                    'remote_policy' => [
                        'type' => $remote, 'allowed_regions' => $remote === 'remote_regions' ? ['EU'] : [],
                    ],
                    'contract_types' => ['employment', 'contractor'],
                    'visa_sponsorship' => 'unknown', 'relocation' => 'unknown', 'languages_required' => ['English'],
                    'salary' => ['min' => 4500, 'max' => 6000, 'currency' => 'EUR', 'period' => 'month'],
                    'seniority' => 'senior',
                    'requirements' => [
                        self::requirement('PHP 8 and Laravel', 'must', 'skill', 'strong', 'Laravel 11 since 2021'),
                        self::requirement('Vue 3', 'important', 'skill', 'strong', 'Vue 3, Inertia.js'),
                        self::requirement('Payments domain', 'nice', 'domain', 'partial', 'invoicing and payments'),
                    ],
                    'domain_overlap' => [], 'red_flags' => [], 'fit_score' => $fit,
                    'summary' => ($job->title ?? 'This job').': Laravel and Vue, a close match to the CV.',
                    'company_fact' => null,
                ],
            ]);
        }
    }

    /**
     * Twelve days of calls (within this month) for the meter and the Usage page: checks of the demo jobs, now from
     * three boards, a re-check that stopped at its token limit, replies, a letter, a CV read and its keywords.
     */
    private static function aiSpend(): void
    {
        $boards = array_map(fn (string $board) => app($board)->key(),
            [Himalayas::class, Remotive::class, Greenhouse::class]);
        $jobs = JobPosting::orderBy('id')->get();
        foreach (array_values($jobs->all()) as $k => $job) {
            $job->update(['source' => $boards[$k % 3]]);
        }
        $call = function (AiAction $action, string $model, float $cost, int $daysAgo, ?JobPosting $job = null,
            ?string $stop = 'end_turn'): void {
            AiCall::create(['action' => $action, 'via' => 'api', 'model' => $model, 'cost_usd' => $cost,
                'input_tokens' => (int) ($cost * 90_000), 'output_tokens' => (int) ($cost * 9_000),
                'stop_reason' => $stop, 'duration_ms' => 4000 + (int) ($cost * 40_000),
                'job_posting_id' => $job?->id, 'source' => $job?->source,
                // Earlier calls stay within this month, so "This month" counts them.
                'created_at' => now()->subDays(min($daysAgo, now()->day - 1))->setTime(9 + $daysAgo % 8, 15)]);
        };
        for ($day = 11; $day >= 0; $day--) {
            foreach ($jobs as $k => $job) {
                if (($day + $k) % 3 === 0) {
                    $call(AiAction::Check, 'claude-haiku-5-5', 0.02 + 0.01 * ($k % 4), $day, $job);
                }
            }
            $call(AiAction::Reply, 'claude-haiku-5-5', 0.01, $day);
            if ($day % 4 === 0) {
                $call(AiAction::Recheck, 'claude-opus-5-5', 0.21, $day, $jobs->first(),
                    $day === 0 ? 'max_tokens' : 'end_turn');
            }
        }
        $call(AiAction::CoverLetter, 'claude-sonnet-5-5', 0.08, 2, $jobs->get(2));
        $call(AiAction::CvRead, 'claude-haiku-5-5', 0.03, 9);
        $call(AiAction::Keywords, 'claude-haiku-5-5', 0.01, 9);
    }

    private static function aiBudget(): void
    {
        if (! AiCall::exists()) { // also on top of ai-spend: the before/after kit seeds that on both sides
            self::aiSpend();
        }
        // A daily budget a little under today's spend, a monthly one with room left.
        AppSetting::current()->update(['ai_budget_day' => floor(AiSpend::today() * 10) / 10, 'ai_budget_month' => 30]);
        AiBudget::enforce();
        ModelPrice::where('model', 'claude-sonnet-5-5')->update(['own_input_usd' => 2.5, 'own_output_usd' => 12,
            'own_cache_write_usd' => 3.125, 'own_cache_read_usd' => 0.12]);
        AiCall::create(['action' => AiAction::Check, 'via' => 'api', 'model' => 'claude-newmodel-6-20270101',
            'input_tokens' => 6000, 'output_tokens' => 900, 'stop_reason' => 'end_turn', 'created_at' => now()]);
    }

    private static function checks(): void
    {
        self::job('Northwind Payments')?->assessments()->create([
            'model' => 'claude-haiku-5-5', 'status' => AssessmentStatus::Queued,
        ]);
        self::job('Contoso Logistics')?->assessments()->create([
            'model' => 'claude-haiku-5-5', 'status' => AssessmentStatus::Failed,
            'error' => 'Claude Code stopped after 10 minutes without an answer.',
        ]);
    }

    private static function batchChecks(): void
    {
        AppSetting::current()->update(['assessment_mode' => AssessmentMode::Api, 'batch_checks' => true]);
        self::job('Fabrikam Health')?->assessments()->create([
            'model' => 'claude-haiku-5-5', 'status' => AssessmentStatus::Queued, 'in_batch' => true,
        ]);
        self::job('Tailspin Travel')?->assessments()->create([
            'model' => 'claude-haiku-5-5', 'status' => AssessmentStatus::Queued, 'in_batch' => true,
            'batch_id' => 'msgbatch_demo', 'called_at' => now()->subHours(2), 'error' => BatchChecks::SENT,
        ]);
    }

    private static function waitingChecks(): void
    {
        AppSetting::current()->update(['assessment_mode' => AssessmentMode::ClaudeCode]);
        foreach (['Fabrikam Health', 'Tailspin Travel'] as $company) {
            self::job($company)?->assessments()->create([
                'model' => 'claude-haiku-5-5', 'status' => AssessmentStatus::Waiting,
            ]);
        }
    }

    private static function applyBlocked(): void
    {
        self::job('Northwind Payments')?->update([
            'source' => 'himalayas', 'url' => 'https://himalayas.app/companies/northwind/jobs/backend-engineer',
            'allowed_countries' => ['Spain'],
            'also_seen' => [
                ['source' => 'remotive', 'url' => 'https://remotive.com/remote-jobs/software-dev/1'],
                ['source' => 'greenhouse', 'url' => 'https://job-boards.greenhouse.io/northwind/jobs/1',
                    'location' => 'Remote (Europe)'],
            ],
        ]);
        self::job('Contoso Logistics')?->update([
            'source' => 'himalayas', 'url' => 'https://himalayas.app/companies/contoso/jobs/platform-engineer',
            'allowed_countries' => ['Spain'], 'also_seen' => null,
        ]);
    }

    /** A verdict the hiring-route rule turned into "ask them" (written as the rule saves it). */
    private static function askThem(): void
    {
        $assessment = self::job('Contoso Logistics')?->latestAssessment()->first();
        if ($assessment === null) {
            return;
        }
        $reason = "Remote only in Poland, and the posting doesn't say how it hires: ask them whether they can hire "
            .'you from Serbia.';
        $assessment->update(['eligibility' => 'unclear', 'data' => [
            ...($assessment->data ?? []),
            'remote_policy' => ['type' => 'remote_regions', 'allowed_regions' => ['Poland']],
            'contract_types' => ['unknown'],
            'location' => ['skip' => null, 'reason' => $reason, 'distance_km' => null, 'timezone_mismatch' => false,
                'priority' => false, 'eligibility' => 'unclear', 'ask_them' => true],
        ]]);
    }

    /** A verdict one step above the owner's level, as the seniority rule saves it. */
    private static function stretchRole(): void
    {
        $assessment = self::job('Tailspin Travel')?->latestAssessment()->first();
        $data = $assessment->data ?? [];
        $assessment?->update(['data' => [...$data, 'seniority' => 'lead', 'location' => [
            ...(is_array($data['location'] ?? null) ? $data['location'] : []), 'notes' => ['stretch role'],
        ]]]);
    }

    /** A required language one step above the owner's level, as the language rule saves it. */
    private static function languageNote(): void
    {
        $assessment = self::job('Northwind Payments')?->latestAssessment()->first();
        $data = $assessment->data ?? [];
        $assessment?->update(['data' => [...$data,
            'languages_required' => [['language' => 'English', 'level' => 'C2', 'required' => true]],
            'location' => [
                ...(is_array($data['location'] ?? null) ? $data['location'] : []), 'notes' => ['English C2?'],
            ],
        ]]);
    }

    private static function coverLetter(): void
    {
        $letter = implode("\n\n", self::LETTER_PARAGRAPHS);
        self::job('Fabrikam Health')?->coverLetters()->create([
            'model' => 'claude-sonnet-5-5', 'status' => AssessmentStatus::Done, 'length' => 'short',
            'cv_version_id' => Profile::current()->active_cv_version_id,
            'notes' => 'mention that I live in Belgrade', 'generated_text' => $letter, 'text' => $letter,
            'data' => [
                'language' => 'English',
                'claims' => [
                    ['sentence' => 'I build a multi-tenant B2B SaaS in Laravel 11 and Vue 3 with Inertia.js.',
                        'cv_evidence' => 'Laravel 11, Vue 3, Inertia.js, MySQL, Redis queues, Pest.'],
                    ['sentence' => 'I have worked with PHP for nine years.',
                        'cv_evidence' => '9 years with PHP, Laravel and Symfony'],
                ],
                'gaps' => ['Healthcare domain experience'],
                'posting_asks' => ['Include a link to a project you are proud of'],
            ],
        ]);
    }

    private static function replies(): void
    {
        $jobs = ReplyClassification::activeJobs();
        $job = fn (string $company) => $jobs->first(fn (JobPosting $j) => $j->company?->name === $company);
        $replies = [
            [ReplyCategory::Acknowledgement, 'Contoso Logistics', 'Application received', 'Confirms it arrived.'],
            [ReplyCategory::Rejection, 'Fabrikam Health', 'Your application', 'Went with another candidate this time.'],
            [ReplyCategory::Assessment, 'Northwind Payments', 'Take-home task', 'A 3-hour Laravel task.'],
            [ReplyCategory::Offer, 'Tailspin Travel', 'Your offer', 'Offers 5,800 EUR a month, contractor.'],
            [ReplyCategory::Question, 'Northwind Payments', 'A quick question', 'Asks for the earliest start date.'],
        ];
        foreach ($replies as $i => [$category, $company, $subject, $summary]) {
            $id = 'demo-state-'.($i + 1);
            $message = MailMessage::create([
                'provider' => 'gmail', 'provider_message_id' => $id, 'thread_id' => $id,
                'from_name' => "{$company} Hiring",
                'from_email' => 'jobs@'.strtolower(strtok($company, ' ')).'.example',
                'subject' => $subject, 'snippet' => $summary, 'received_at' => now()->subHours($i + 4),
                'status' => MailStatus::Waiting,
            ]);
            $answer = ['job_id' => $job($company)?->id, 'category' => $category->value, 'summary' => $summary];
            ReplyClassification::save($message, $answer, $jobs);
        }
    }

    private static function newCv(): void
    {
        // The verdicts were made with the CV as it was, then the owner uploads a newer one.
        $profile = Profile::current();
        if (Schema::hasColumn('job_assessments', 'profile_hash')) { // also for "before" screenshots of older code
            JobAssessment::where('status', AssessmentStatus::Done)->update(['profile_hash' => $profile->verdictHash()]);
        }
        CvVersion::create([
            'number' => CvVersion::nextNumber(),
            'label' => 'English, with Go',
            'text' => $profile->cv_text."\nAlso: two years of Go, writing payment services.",
        ])->activate();
    }

    private static function cvReadError(): void
    {
        AppSetting::current()->update(['assessment_mode' => AssessmentMode::Api, 'claude_api_key' => 'sk-ant-demo']);
        $cv = CvVersion::create([
            'number' => CvVersion::nextNumber(),
            'label' => 'English, short',
            'text' => Profile::current()->cv_text,
        ]);
        $cv->activate();
        if (Schema::hasColumn('cv_versions', 'read_error')) { // also for "before" screenshots of older code
            $cv->update(['read_error' => 'Your Claude API credits are used up. '
                .'Add some in the Claude Console, then try again.']);
        }
    }

    private static function learnedCompanies(): void
    {
        foreach ([
            ['greenhouse', 'northwindpayments', 'Northwind Payments', AtsCompany::LEARNED],
            ['greenhouse', 'contosologistics', 'Contoso Logistics', AtsCompany::LEARNED],
            ['greenhouse', 'tailspintravel', 'Tailspin Travel', AtsCompany::USER],
            ['ashby', 'fabrikam-health', 'Fabrikam Health', AtsCompany::LEARNED],
        ] as [$provider, $token, $name, $origin]) {
            AtsCompany::updateOrCreate(
                ['provider' => $provider, 'token' => $token], ['name' => $name, 'origin' => $origin],
            );
        }
    }

    private static function blockedCompanies(): void
    {
        Company::findOrCreateByName('Woodgrove Bank')->block('On-site only, and they never answer.');
        Company::findOrCreateByName('Adatum Talent Partners')->block('Recruitment agency reposts');
        foreach ([
            'Alpine Ski House', 'Bellows College', 'Blue Yonder Airlines', 'City Power & Light', 'Coho Winery',
            'Contoso Pharmaceuticals', 'Fabrikam Residences', 'Fourth Coffee', 'Graphic Design Institute',
            'Humongous Insurance', 'Litware', 'Lucerne Publishing', 'Margie\'s Travel', 'Northwind Traders',
            'Proseware', 'Tailspin Toys',
        ] as $name) {
            Company::findOrCreateByName($name)->block();
        }
    }

    private static function sourceError(): void
    {
        JobBoard::for('remoteok')->update([
            'last_run_at' => now()->subHour(), 'last_error' => 'Remote OK answered 503 Service Unavailable.',
            'last_found' => 0, 'last_matched' => 0, 'last_added' => 0,
        ]);
    }

    /** @return array{text: string, importance: string, category: string, match: string, evidence: string} */
    private static function requirement(
        string $text, string $importance, string $category, string $match, string $evidence,
    ): array {
        return compact('text', 'importance', 'category', 'match', 'evidence');
    }

    /** Enough skipped jobs that the skipped view needs its reason chips; a not-eligible one carries Claude's reason. */
    private static function skippedJobs(): void
    {
        $jobs = [
            ['Senior PHP Engineer', 'Adventure Works', 'Remote, US only', SkipReason::Location, null],
            ['Backend Developer', 'Alpine Ski House', 'Remote, UK only', SkipReason::Location, null],
            ['Laravel Developer', 'Coho Winery', 'Remote, Canada', SkipReason::Location, null],
            ['Ruby Engineer', 'Fourth Coffee', 'Remote', SkipReason::Keyword, null],
            ['Sales Engineer', 'Lamna Healthcare', 'Remote, Europe', SkipReason::KeywordInDescription, null],
            ['Support Engineer', "Margie's Travel", 'Remote, Europe', SkipReason::KeywordInDescription, null],
            ['Full-Stack Developer', 'Proseware', 'On-site, Munich', SkipReason::WorkMode, null],
            ['PHP Developer', 'Relecloud', 'Hybrid, Paris', SkipReason::WorkMode, null],
            ['Platform Engineer', 'Trey Research', 'Remote, Americas hours', SkipReason::Timezone, null],
            ['PHP Developer', 'A. Datum Corporation', 'Remote, Europe', SkipReason::Salary, null],
            ['Laravel Developer (part-time)', 'Blue Yonder Airlines', 'Remote, Europe',
                SkipReason::EmploymentType, null],
            ['Senior Laravel Developer', 'Wide World Importers', 'Remote, Germany',
                SkipReason::NotEligible, 'Remote only for people who live in Germany.'],
            ['Software Engineer', 'Wingtip Toys', 'Remote, EU',
                SkipReason::NotEligible, 'Requires an EU work permit; no sponsorship.'],
            ['Backend Engineer', 'Lucerne Publishing', 'Remote, Spain',
                SkipReason::NotEligible, 'Employment through a Spanish entity only.'],
        ];
        foreach ($jobs as $i => [$title, $company, $location, $skip, $reason]) {
            if (self::job($company) !== null) {
                continue;
            }
            $job = JobPosting::create([
                'source' => 'himalayas', 'url' => 'https://jobs.example.test/skipped-'.($i + 1), 'title' => $title,
                'company_id' => Company::findOrCreateByName($company)->id, 'location_text' => $location,
                'description' => "{$title} at {$company}.", 'skip_reason' => $skip,
            ]);
            if ($reason !== null) {
                $job->assessments()->create([
                    'model' => 'claude-haiku-5-5', 'status' => AssessmentStatus::Done,
                    'eligibility' => 'not_eligible', 'fit_score' => 60,
                    'data' => [
                        'eligibility' => ['verdict' => 'not_eligible', 'reason' => $reason, 'quote' => $location],
                    ],
                ]);
            }
        }
    }

    private static function job(string $company): ?JobPosting
    {
        return JobPosting::whereRelation('company', 'name', $company)->orderBy('id')->first();
    }
}
