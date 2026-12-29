<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AiAction;
use App\Enums\AssessmentMode;
use App\Enums\AssessmentStatus;
use App\Enums\MailStatus;
use App\Enums\ReplyCategory;
use App\Enums\SkipReason;
use App\Enums\Stage;
use App\Enums\Step;
use App\Mail\ReplyClassification;
use App\Models\AiCall;
use App\Models\AppSetting;
use App\Models\Company;
use App\Models\CvVersion;
use App\Models\JobAssessment;
use App\Models\JobBoard;
use App\Models\JobPosting;
use App\Models\MailMessage;
use App\Models\Profile;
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
        'skipped-jobs' => 'twelve more auto-skipped jobs, at least one for each common skip reason',
        'ai-spend' => 'Claude calls today and earlier this month, so the side panel shows a spend',
        'practice' => 'the Applied job in a technical interview, with practice questions and one answer graded twice',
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
            'practice' => self::practice(),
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

    private static function aiSpend(): void
    {
        $calls = [
            [AiAction::Check, 'claude-haiku-5-5', 0.18, 0], [AiAction::Recheck, 'claude-opus-5-5', 0.24, 0],
            [AiAction::CoverLetter, 'claude-sonnet-5-5', 0.05, 0], [AiAction::Check, 'claude-haiku-5-5', 2.31, 3],
        ];
        foreach ($calls as [$action, $model, $cost, $daysAgo]) {
            // Earlier calls stay within this month, so "This month" counts them.
            $at = now()->subDays(min($daysAgo, now()->day - 1))->setTime(9, 0);
            AiCall::create(['action' => $action, 'via' => 'api', 'model' => $model, 'cost_usd' => $cost,
                'input_tokens' => 3000, 'output_tokens' => 800, 'created_at' => $at]);
        }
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

    private static function waitingChecks(): void
    {
        AppSetting::current()->update(['assessment_mode' => AssessmentMode::ClaudeCode]);
        foreach (['Fabrikam Health', 'Tailspin Travel'] as $company) {
            self::job($company)?->assessments()->create([
                'model' => 'claude-haiku-5-5', 'status' => AssessmentStatus::Waiting,
            ]);
        }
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

    private static function practice(): void
    {
        $job = self::job('Tailspin Travel');
        if ($job === null) {
            return;
        }
        $job->update(['stage' => Stage::Interviewing, 'step' => Step::Technical]);
        $set = $job->practiceSets()->create(['model' => 'claude-sonnet-5-5', 'status' => AssessmentStatus::Done,
            'step' => Step::Technical, 'cv_version_id' => Profile::current()->active_cv_version_id]);
        $items = [
            ['Queues', 'situational', 'medium', 'A queued job that charges a card runs twice after a worker restart. '
                .'What do you change?', 'Whether they design for failures, not the happy path.',
                ['make the job idempotent', 'a unique key per payment', 'retries and timeouts set on purpose',
                    'a test that runs it twice']],
            ['Laravel', 'cv', 'hard', 'Your CV says you split a slow report into queued chunks. How did you decide '
                .'the chunk size, and what came of it?', 'Whether the CV line is theirs, and how deep it goes.',
                ['one concrete episode', 'what they did themselves', 'the measured result', 'what they learned']],
            ['Go', 'gap', 'medium', 'The team writes some services in Go, which your CV does not show. How would '
                .'you get productive?', 'Honesty about the gap, and how fast they learn.',
                ['admits the gap', 'closest real experience', 'a concrete learning plan']],
        ];
        foreach ($items as $n => [$skill, $type, $difficulty, $question, $why, $points]) {
            $set->items()->create(['job_posting_id' => $job->id, 'position' => $n + 1, 'skill' => $skill,
                'type' => $type, 'difficulty' => $difficulty, 'question' => $question, 'why' => $why,
                'points' => $points, 'reference' => 'Say what failed in [the system you worked on], then …']);
        }
        $first = $set->items()->orderBy('position')->firstOrFail();
        $first->attempts()->create(['job_posting_id' => $job->id, 'model' => 'claude-haiku-5-5',
            'status' => AssessmentStatus::Done, 'score' => 2, 'answer' => 'I would add a retry limit.',
            'feedback' => ['covered' => [], 'missed' => ['idempotent job'], 'next_step' => 'x', 'rewrite' => 'x']]);
        $first->attempts()->create(['job_posting_id' => $job->id, 'model' => 'claude-haiku-5-5',
            'status' => AssessmentStatus::Done, 'score' => 3,
            'answer' => 'I would make the job idempotent: store a unique key per payment and skip it when it is '
                .'already charged. I would also set the retries and timeout on purpose.',
            'feedback' => [
                'covered' => [
                    ['point' => 'make the job idempotent', 'quote' => 'make the job idempotent'],
                    ['point' => 'a unique key per payment', 'quote' => 'store a unique key per payment'],
                    ['point' => 'retries and timeouts set on purpose', 'quote' => 'set the retries and timeout'],
                ],
                'missed' => ['a test that runs it twice'],
                'next_step' => 'End with how you would prove it: a test that runs the job twice.',
                'rewrite' => 'I would make the job idempotent. Each payment gets a unique key, and the job skips '
                    .'a payment that is already charged. I would set the retries and the timeout on purpose, '
                    .'below the queue\'s retry window. To prove it, I would write a test that runs the job twice '
                    .'and expects one charge. On [the project you did this on] that stopped [how many?] double '
                    .'charges.',
            ]]);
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
