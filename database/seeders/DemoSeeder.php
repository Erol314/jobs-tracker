<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Cv\CvExtraction;
use App\Cv\KeywordSuggestions;
use App\Enums\MailStatus;
use App\Enums\SkipReason;
use App\Enums\Stage;
use App\Mail\ReplyClassification;
use App\Models\Company;
use App\Models\CvVersion;
use App\Models\JobPosting;
use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Models\Profile;
use App\Models\User;
use App\Usage\AnthropicPrices;
use Illuminate\Database\Seeder;

/**
 * Made-up sample data for demo videos and screenshots (php artisan demo:reset): a PHP developer in Belgrade, a few jobs
 * with Claude's verdicts, replies. More states on demand: DemoStates (php artisan demo:state).
 */
class DemoSeeder extends Seeder
{
    public const EMAIL = 'demo@example.test';

    public const PASSWORD = 'demo-password';

    private const CV = <<<'TEXT'
    Demo Developer - Senior PHP Developer
    Belgrade, Serbia

    Summary: Senior backend developer, 9 years with PHP, Laravel and Symfony, building multi-tenant B2B SaaS.

    Experience
    2021-2026 Senior PHP Developer, Example Software (remote, for a Dutch company): Laravel 11, Vue 3, Inertia.js,
    MySQL, Redis queues, Pest. Invoicing and payment integrations.
    2017-2021 PHP Developer, Sample Agency, Belgrade: Symfony 4-5, Doctrine, REST APIs, Docker, GitHub Actions.

    Languages: Serbian (native), English (C1)
    TEXT;

    /** A connected (made-up) Gmail mailbox: two sorted replies (an interview invite, a newsletter) and one not read yet. */
    private function replies(): void
    {
        MailAccount::create(['provider' => 'gmail', 'email' => self::EMAIL, 'refresh_token' => 'demo-not-a-token', 'last_synced_at' => now()->subMinutes(20)]);
        $jobs = ReplyClassification::activeJobs();
        $tailspin = $jobs->firstOrFail(fn (JobPosting $job) => $job->company?->name === 'Tailspin Travel');

        $invite = MailMessage::create([
            'provider' => 'gmail', 'provider_message_id' => 'demo0000000001', 'thread_id' => 'demo0000000001',
            'from_name' => 'Tailspin Travel Hiring', 'from_email' => 'jobs@tailspin.example',
            'subject' => 'Senior PHP Engineer: next steps', 'snippet' => 'Hi, thanks for applying. We would like to invite you to a call…',
            'received_at' => now()->subHours(3), 'status' => MailStatus::Waiting,
        ]);
        ReplyClassification::save($invite, ['job_id' => $tailspin->id, 'category' => 'interview',
            'summary' => 'Invites to a 30-minute call with the engineering manager; asks for times next week.'], $jobs);

        $newsletter = MailMessage::create([
            'provider' => 'gmail', 'provider_message_id' => 'demo0000000002', 'thread_id' => 'demo0000000002',
            'from_name' => 'Contoso Logistics News', 'from_email' => 'news@contoso.example',
            'subject' => 'Contoso Logistics: December newsletter', 'snippet' => 'Our year in review…',
            'received_at' => now()->subDay(), 'status' => MailStatus::Waiting,
        ]);
        ReplyClassification::save($newsletter, ['job_id' => null, 'category' => 'other', 'summary' => 'A company newsletter, not about an application.'], $jobs);

        // Found by the last check, linked to its likely job, not read by Claude yet.
        MailMessage::create([
            'provider' => 'gmail', 'provider_message_id' => 'demo0000000003', 'thread_id' => 'demo0000000001',
            'from_name' => 'Ana Petrović (Tailspin Travel)', 'from_email' => 'ana@tailspin.example',
            'subject' => 'Re: Senior PHP Engineer: next steps', 'snippet' => 'Thanks, Tuesday at 10:00 works. I will send an invite…',
            'received_at' => now()->subMinutes(25), 'status' => MailStatus::Waiting, 'job_posting_id' => $tailspin->id,
        ]);
    }

    public function run(): void
    {
        // Anthropic's prices from a saved copy of its price page: the demo never asks the internet.
        AnthropicPrices::read((string) file_get_contents(database_path('data/anthropic-pricing.md')));

        User::create(['name' => 'Demo Developer', 'email' => self::EMAIL, 'password' => self::PASSWORD])
            ->forceFill(['email_verified_at' => now()])->save();

        $cv = CvVersion::create(['number' => 1, 'label' => 'English', 'text' => self::CV]);
        CvExtraction::save($cv, $this->cvDetails());
        KeywordSuggestions::save($cv, $this->keywordSuggestions());

        Profile::current()->update([
            'citizenships' => ['RS'],
            'residence_country' => 'RS',
            'timezone' => 'Europe/Belgrade',
            'hiring_routes' => [['route' => 'contractor', 'notes' => 'through my own company']],
            'location_rules' => ['near' => ['remote', 'hybrid'], 'country' => ['remote'],
                'relocate' => ['remote', 'hybrid'], 'region' => ['remote'], 'world' => []],
            'places' => [['name' => 'Belgrade', 'country' => 'RS', 'lat' => 44.8125, 'lng' => 20.4612, 'radius_km' => 30]],
            'target_regions' => ['EU'],
            'languages' => [['language' => 'English', 'level' => 'C1'], ['language' => 'Serbian', 'level' => 'native']],
            'target_roles' => 'Senior PHP / Laravel developer',
            'must_have_keywords' => ['php', 'laravel'],
            'must_not_keywords' => ['wordpress'],
            'min_salary' => 4000,
            'salary_currency' => 'EUR',
            'seniority' => 'senior',
        ]);
        $cv->activate();

        foreach ($this->jobs() as $i => [$title, $company, $location, $stage, $skip]) {
            JobPosting::create([
                'source' => 'manual',
                'url' => 'https://jobs.example.test/'.($i + 1),
                'title' => $title,
                'company_id' => Company::findOrCreateByName($company)->id,
                'location_text' => $location,
                'description' => "{$title} at {$company}. PHP 8.3, Laravel, MySQL, Vue. Remote within Europe.",
                'posted_at' => now()->subDays($i + 1),
                'stage' => $stage,
                'skip_reason' => $skip,
            ]);
        }

        DemoStates::apply('verdicts');
        $this->replies();
    }

    /** @return list<array{string, string, string, Stage, SkipReason|null}> */
    private function jobs(): array
    {
        return [
            ['Senior Laravel Developer', 'Northwind Payments', 'Remote (EU)', Stage::Inbox, null],
            ['Backend Engineer (PHP/Symfony)', 'Contoso Logistics', 'Remote (Europe)', Stage::Inbox, null],
            ['Full-Stack Developer (Laravel + Vue)', 'Fabrikam Health', 'Hybrid, Belgrade', Stage::ToApply, null],
            ['Senior PHP Engineer', 'Tailspin Travel', 'Remote (worldwide)', Stage::Applied, null],
            ['WordPress Developer', 'Litware Media', 'Remote', Stage::Inbox, SkipReason::Keyword],
            ['PHP Developer', 'Woodgrove Bank', 'On-site, Amsterdam', Stage::Inbox, SkipReason::NotEligible],
        ];
    }

    /** @return array<string, mixed> */
    private function cvDetails(): array
    {
        $skill = fn (string $name, string $category, string $level, ?int $years = null) => compact('name', 'category', 'level', 'years') + ['evidence' => null];

        return [
            'residence' => ['city' => 'Belgrade', 'country' => 'RS'],
            'timezone' => 'Europe/Belgrade',
            'languages' => [['language' => 'Serbian', 'level' => 'native'], ['language' => 'English', 'level' => 'C1']],
            'seniority' => 'senior',
            'years_experience' => 9,
            'target_roles' => ['Senior PHP Developer'],
            'skills' => [
                $skill('PHP', 'backend', 'core', 9), $skill('Laravel', 'backend', 'core', 5), $skill('Symfony', 'backend', 'core', 4),
                $skill('Vue', 'frontend', 'core', 5), $skill('MySQL', 'database', 'core', 9), $skill('Inertia.js', 'frontend', 'working', 3),
                $skill('Doctrine', 'backend', 'working', 4), $skill('Redis', 'database', 'working'), $skill('Pest', 'testing', 'working'),
                $skill('Docker', 'devops', 'working'), $skill('GitHub Actions', 'devops', 'working'), $skill('REST APIs', 'backend', 'core'),
            ],
            'domains' => [['name' => 'multi-tenant B2B SaaS', 'evidence' => null], ['name' => 'invoicing and payments', 'evidence' => null]],
            'remote_work' => 'Worked from Serbia for a Dutch company, 2021-2026',
            'education' => ['BSc Computer Science, University of Belgrade'],
        ];
    }

    /** @return array<string, mixed> */
    private function keywordSuggestions(): array
    {
        $k = fn (string $keyword, string $reason) => compact('keyword', 'reason');

        return [
            'must_have' => [$k('Symfony', 'core in your CV'), $k('Livewire', 'Laravel UI components'), $k('Filament', 'Laravel admin panels'),
                $k('Doctrine', 'Symfony ORM, in your CV'), $k('Inertia.js', 'Laravel + Vue front end')],
            'too_broad' => [$k('Vue', 'also in frontend-only jobs'), $k('MySQL', 'any backend stack'), $k('Docker', 'DevOps jobs too'),
                $k('Pest', 'also pest control jobs'), $k('REST APIs', 'any backend stack')],
            'must_not' => [$k('Drupal', 'PHP CMS, not in your CV'), $k('Magento', 'PHP shop platform, not in your CV')],
        ];
    }
}
