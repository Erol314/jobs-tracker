<?php

declare(strict_types=1);

use App\Enums\AiAction;
use App\Enums\AssessmentStatus;
use App\Models\AiCall;
use App\Models\JobPosting;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 20)->setTime(15, 0));
    $this->actingAs(User::factory()->create());
});

/** One ledger row; a job makes it one part of a Claude Code run shared by $sharedBy jobs. */
function ledger(AiAction $action, float $cost, string $at, ?JobPosting $job = null, int $sharedBy = 1): AiCall
{
    return AiCall::create(['action' => $action, 'via' => $job === null ? 'api' : 'claude_code',
        'model' => 'claude-haiku-5-5', 'cost_usd' => $cost, 'input_tokens' => 1000, 'output_tokens' => 200,
        'created_at' => $at, 'shared_by' => $sharedBy, 'job_posting_id' => $job?->id, 'source' => $job?->source]);
}

it('is for signed-in owners only', function () {
    auth()->logout();

    $this->get('/usage')->assertRedirect('/login');
});

it('sums the spend of the period, per day and per action', function () {
    ledger(AiAction::Check, 0.25, '2026-12-20 09:00');
    ledger(AiAction::Reply, 0.05, '2026-12-20 10:00');
    ledger(AiAction::Check, 1.0, '2026-12-17 10:00');
    ledger(AiAction::CoverLetter, 9.0, '2026-11-01 10:00'); // outside 30 days

    $this->get('/usage?period=7d')->assertInertia(fn (Assert $page) => $page
        ->component('Usage/Index')
        ->where('period', '7d')
        ->where('totals.cost', 1.3)
        ->where('totals.calls', 3)
        ->where('totals.tokens', 3600)
        ->where('days', [
            ['date' => '2026-12-17', 'action' => 'check', 'cost' => 1],
            ['date' => '2026-12-20', 'action' => 'check', 'cost' => 0.25],
            ['date' => '2026-12-20', 'action' => 'reply', 'cost' => 0.05],
        ])
        ->where('actions.0', ['name' => 'check', 'cost' => 1.25, 'calls' => 2, 'tokens' => 2400]));

    $this->get('/usage?period=today')->assertInertia(fn (Assert $page) => $page->where('totals.cost', 0.3));
    $this->get('/usage?period=nonsense')->assertInertia(fn (Assert $page) => $page->where('period', '30d'));
});

it('counts a run shared by several jobs as one call, and shows which boards gave eligible jobs', function () {
    $good = JobPosting::create(['title' => 'PHP', 'description' => 'a', 'source' => 'greenhouse']);
    $good->assessments()->create(['model' => 'x', 'status' => AssessmentStatus::Done, 'eligibility' => 'eligible']);
    $bad = JobPosting::create(['title' => 'Go', 'description' => 'b', 'source' => 'greenhouse']);
    $bad->assessments()->create(['model' => 'x', 'status' => AssessmentStatus::Done, 'eligibility' => 'not_eligible']);
    foreach ([$good, $bad] as $job) {
        ledger(AiAction::Check, 0.5, '2026-12-19 10:00', $job, 2);
    }

    $this->get('/usage')->assertInertia(fn (Assert $page) => $page
        ->where('totals.calls', 1)
        ->where('totals.jobs', 2)
        ->where('boards', [
            ['source' => 'greenhouse', 'name' => 'Greenhouse', 'cost' => 1, 'jobs' => 2, 'eligible' => 1],
        ])
        ->where('recent.0.job.title', 'Go')
        ->where('recent.0.shared_by', 2));
});
