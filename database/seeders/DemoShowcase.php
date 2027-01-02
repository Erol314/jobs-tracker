<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AssessmentStatus;
use App\Enums\ClosedReason;
use App\Enums\Stage;
use App\Enums\Step;
use App\Jobs\AssessJobPosting;
use App\Models\AppSetting;
use App\Models\Company;
use App\Models\JobPosting;
use Illuminate\Support\Facades\DB;

/**
 * The public demo's data (demo:state showcase): the default demo, the states that fill the other pages, and sixteen
 * more jobs from several boards in every stage, step and close reason. Each new job is checked the way the demo
 * checks one (DemoGateway, through AssessJobPosting), so what the board shows is what a visitor's own check gives.
 */
final class DemoShowcase
{
    /** Other states it takes in, in this order. */
    public const STATES = ['replies', 'skipped-jobs', 'learned-companies', 'cover-letter', 'ai-spend'];

    public static function apply(): void
    {
        foreach (self::STATES as $state) {
            DemoStates::apply($state);
        }

        $demo = config('app.demo');
        config(['app.demo' => true]);
        try {
            foreach (self::jobs() as $i => [$title, $company, $source, $place, $tech, $stage, $days]) {
                self::add($i, $title, $company, $source, $place, $tech, $stage, $days);
            }
        } finally {
            config(['app.demo' => $demo]);
        }
        DB::table('jobs')->delete(); // work the checks queued (own postings, learning): the demo runs no worker
    }

    /** @param  array{0: Stage, 1?: Step|ClosedReason}  $stage */
    private static function add(int $i, string $title, string $company, string $source, string $place, string $tech,
        array $stage, int $days): void
    {
        $job = JobPosting::create([
            'source' => $source, 'url' => 'https://jobs.example.test/showcase/'.($i + 1), 'title' => $title,
            'company_id' => Company::findOrCreateByName($company)->id, 'location_text' => $place,
            'description' => "{$title} at {$company}.\n{$place}.\nYou will work with {$tech}.",
            'posted_at' => now()->subDays($days + 2),
        ]);
        $check = $job->assessments()->create(['model' => AppSetting::current()->default_model,
            'status' => AssessmentStatus::Queued]);
        AssessJobPosting::dispatchSync($check->id);

        [$to, $detail] = [$stage[0], $stage[1] ?? null];
        if ($to !== Stage::Inbox) {
            $job->refresh()->moveTo($to, $detail instanceof ClosedReason ? $detail : null,
                $detail instanceof Step ? $detail : null);
        }
        $job->update(['stage_changed_at' => now()->subDays($days)]);
    }

    /** @return list<array{string, string, string, string, string, array{0: Stage, 1?: Step|ClosedReason}, int}> */
    private static function jobs(): array
    {
        return [
            ['Laravel Developer', 'Adventure Works', 'himalayas', 'Remote, anywhere', 'PHP, Laravel, Vue and MySQL',
                [Stage::Inbox], 0],
            ['Senior Backend Engineer', 'Wide World Importers', 'greenhouse', 'Remote (EU)',
                'PHP, Symfony, PostgreSQL and Kubernetes', [Stage::Inbox], 1],
            ['Platform Engineer', 'Proseware', 'ashby', 'Remote, US-only', 'Go, Kubernetes, Terraform and AWS',
                [Stage::Inbox], 1],
            ['Full-Stack Engineer', 'Alpine Ski House', 'lever', 'Hybrid, Vienna', 'TypeScript, React and Node.js',
                [Stage::Inbox], 2],
            ['PHP Developer', 'Coho Winery', 'remotive', 'Remote (Europe)', 'PHP, Laravel, Redis and Docker',
                [Stage::ToApply], 3],
            ['Backend Developer (Laravel)', 'Lucerne Publishing', 'workable', 'Remote within CET',
                'PHP, Laravel, Pest and GitHub Actions', [Stage::ToApply], 1],
            ['Senior PHP Developer', 'Margie\'s Travel', 'weworkremotely', 'Remote, worldwide',
                'PHP, Laravel, Vue and Elasticsearch', [Stage::Applied], 6],
            ['Software Engineer, Payments', 'Trey Research', 'greenhouse', 'Remote (EMEA)',
                'PHP, MySQL, Redis and RabbitMQ', [Stage::Applied, Step::Acknowledged], 4],
            ['Laravel Engineer', 'Blue Yonder Airlines', 'ashby', 'Remote (EU)', 'PHP, Laravel, Inertia and Vue',
                [Stage::Interviewing, Step::Screening], 3],
            ['Backend Engineer', 'Fourth Coffee', 'hackernews', 'Remote, anywhere', 'PHP, Symfony, Docker and AWS',
                [Stage::Interviewing, Step::TestTask], 5],
            ['Senior Software Engineer', 'Relecloud', 'lever', 'Remote (Europe)', 'PHP, Laravel, GraphQL and AWS',
                [Stage::Interviewing, Step::Technical], 2],
            ['Lead PHP Developer', 'Humongous Insurance', 'himalayas', 'Remote, anywhere',
                'PHP, Laravel, MySQL and Kubernetes', [Stage::Offer, Step::Negotiating], 1],
            ['PHP Developer', 'Wingtip Toys', 'remotive', 'Remote (EU)', 'PHP, Laravel and MySQL',
                [Stage::Closed, ClosedReason::Rejected], 9],
            ['Backend Developer', 'VanArsdel', 'workable', 'Remote (Europe)', 'PHP, Symfony and PostgreSQL',
                [Stage::Closed, ClosedReason::Ghosted], 21],
            ['Full-Stack Developer', 'A. Datum', 'weworkremotely', 'Remote, worldwide', 'PHP, Laravel and React',
                [Stage::Closed, ClosedReason::PostingClosed], 12],
            ['Senior Laravel Developer', 'Graphic Design Institute', 'manual', 'Remote (EU)',
                'PHP, Laravel, Vue and Pest', [Stage::Closed, ClosedReason::Withdrawn], 15],
        ];
    }
}
