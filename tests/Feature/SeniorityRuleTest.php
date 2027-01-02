<?php

declare(strict_types=1);

use App\Assessment\AssessmentRecorder;
use App\Assessment\Assessments;
use App\Assessment\Seniority;
use App\Discovery\LocationRule;
use App\Enums\SkipReason;
use App\Models\JobPosting;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

/** A remote job at a level, for a senior owner who reaches one step up and one down. */
function leveled(?string $seniority, bool $managesPeople = false): array
{
    return placed('remote_worldwide', null, null, ['seniority' => $seniority, 'manages_people' => $managesPeople]);
}

function seniorProfile(array $overrides = []): Profile
{
    return belgradeProfile(['seniority' => 'senior', ...$overrides]);
}

it('reads a level written as text as one step of the ladder, the lower one for a mix', function (
    ?string $text,
    ?Seniority $step,
) {
    expect(Seniority::fromText($text))->toBe($step);
})->with([
    ['senior', Seniority::Senior],
    ['Mid-senior', Seniority::Mid],
    ['senior / lead', Seniority::Senior],
    ['Staff Engineer', Seniority::Lead],
    ['Software Architect', Seniority::Principal],
    ['Sr. Developer', Seniority::Senior],
    ['working student', Seniority::Student],
    ['Entry-level', Seniority::Junior],
    ['entry', Seniority::Junior],
    ['Leadership experience', null],
    ['Experienced', null],
    [null, null],
]);

it('skips jobs more steps above or below than the owner reaches, and marks a stretch', function () {
    $p = seniorProfile();

    expect(located($p, leveled('principal')))->toMatchArray([
        'skip' => 'seniority',
        'reason' => 'Principal or architect role, 2 steps above your senior level: you reach 1 step up.',
    ])
        ->and(located($p, leveled('lead')))->toMatchArray(['skip' => null, 'notes' => ['stretch role']])
        ->and(located($p, leveled('mid')))->toMatchArray(['skip' => null, 'notes' => []])
        ->and(located($p, leveled('junior'))['reason'])
        ->toBe('Junior role, 2 steps below your senior level: you take 1 step down.')
        ->and(located($p, leveled(null))['skip'])->toBeNull();

    $p->update(['seniority_reach_up' => 2]);
    expect(located($p->fresh(), leveled('principal')))->toMatchArray(['skip' => null, 'notes' => ['stretch role']]);
});

it('skips people-manager roles unless the owner takes them', function () {
    $p = seniorProfile();
    expect(located($p, leveled('senior', managesPeople: true))['skip'])->toBe('seniority');

    $p->update(['takes_manager_roles' => true]);
    expect(located($p->fresh(), leveled('senior', managesPeople: true))['skip'])->toBeNull();
});

it('decides nothing for an owner with no level', function () {
    expect(located(seniorProfile(['seniority' => null]), leveled('principal'))['skip'])->toBeNull();
});

it('brings a skipped job back when the owner reaches further, and shows the stretch on the card', function () {
    Queue::fake();
    seniorProfile();
    $job = JobPosting::create(['source' => 'manual', 'title' => 'Architect', 'description' => 'x']);
    app(AssessmentRecorder::class)->record(Assessments::queue($job), readVerdict(leveled('Principal Architect')));
    expect($job->fresh()->skip_reason)->toBe(SkipReason::Seniority);

    Profile::current()->update(['seniority_reach_up' => 2]);
    expect(app(LocationRule::class)->apply()['restored'])->toBe(1);

    $this->actingAs(User::factory()->create())->get('/board')
        ->assertInertia(fn (Assert $page) => $page->where('lanes.inbox.0.notes', ['stretch role']));
});

it('turns the old free-text level into a step when migrating', function () {
    $migration = require database_path('migrations/2027_01_06_000000_add_seniority_reach_to_profiles.php');
    Profile::current();
    $migration->down();
    DB::table('profiles')->update(['seniority' => 'Senior developer']);

    $migration->up();

    expect(Profile::current())->seniority->toBe('senior')->seniority_reach_up->toBe(1)
        ->takes_manager_roles->toBeFalse();
});
