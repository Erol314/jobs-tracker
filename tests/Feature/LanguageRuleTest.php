<?php

declare(strict_types=1);

use App\Assessment\AssessmentRecorder;
use App\Assessment\Assessments;
use App\Assessment\LanguageLevel;
use App\Discovery\LocationRule;
use App\Enums\SkipReason;
use App\Models\JobPosting;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

/** A remote job asking for these languages: [language, level, required]. */
function speaking(array ...$languages): array
{
    return placed('remote_worldwide', null, null, ['languages_required' => array_map(
        fn (array $l) => ['language' => $l[0], 'level' => $l[1] ?? null, 'required' => $l[2] ?? true],
        $languages,
    )]);
}

/** An owner with English B2, native Romanian and German of unknown level. */
function speaker(): Profile
{
    return belgradeProfile(['languages' => [
        ['language' => 'English', 'level' => 'B2'], ['language' => 'Romanian', 'level' => 'native'],
        ['language' => 'German', 'level' => null],
    ]]);
}

it('reads a level from text, and a profile entry as a row', function (string $text, ?string $level, string $row) {
    expect(LanguageLevel::fromText($text)?->value)->toBe($level)
        ->and(LanguageLevel::row($text))->toBe(['language' => $row, 'level' => $level]);
})->with([
    ['English B2', 'B2', 'English'],
    ['English B2+', 'B2', 'English'],
    ['Romanian native', 'native', 'Romanian'],
    ['Russian (native speaker)', 'native', 'Russian'],
    ['German C1/C2', 'C1', 'German'],
    ['fluent French', null, 'fluent French'],
]);

it('skips a required language the owner lacks or two steps above theirs, and notes one step', function () {
    $p = speaker();

    expect(located($p, speaking(['Dutch'])))->toMatchArray([
        'skip' => 'language', 'reason' => 'Dutch required: not among your languages.',
    ])
        ->and(located($p, speaking(['English', 'C2']))['reason'])->toBe('English C2 required, your English is B2.')
        ->and(located($p, speaking(['english', 'C1'])))->toMatchArray(['skip' => null, 'notes' => ['English C1?']])
        ->and(located($p, speaking(['English', 'fluent'])))
        ->toMatchArray(['skip' => null, 'notes' => ['Fluent English?']])
        ->and(located($p, speaking(['English', 'B1'], ['Romanian', 'native'])))->toMatchArray(['notes' => []]);
});

it('decides nothing for a language that is a plus, no level asked, or the owner\'s level unknown', function () {
    $p = speaker();

    expect(located($p, speaking(['Dutch', 'C1', false]))['skip'])->toBeNull()
        ->and(located($p, speaking(['English']))['notes'])->toBe([])
        ->and(located($p, speaking(['German', 'native'])))->toMatchArray(['skip' => null, 'notes' => []]);
});

it('reads an old verdict with language names only as nothing required', function () {
    $verdict = readVerdict(placed('remote_worldwide', null, null, ['languages_required' => ['Dutch', 'German C1']]));

    expect($verdict->languagesRequired[1]->toArray())
        ->toBe(['language' => 'German C1', 'level' => null, 'required' => false])
        ->and(located(speaker(), placed('remote_worldwide', null, null, ['languages_required' => ['Dutch']]))['skip'])
        ->toBeNull();
});

it('leaves a skip from an earlier rule and a seniority note in place', function () {
    $p = speaker(); // no seniority: the stretch note comes from a profile with one
    $p->update(['seniority' => 'senior']);

    expect(located($p->fresh(), [...speaking(['English', 'C1']), 'seniority' => 'lead'])['notes'])
        ->toBe(['stretch role', 'English C1?'])
        ->and(located($p->fresh(), [...speaking(['Dutch']), 'seniority' => 'principal'])['skip'])->toBe('seniority');
});

it('brings a skipped job back when the owner adds the language, and shows the note on the card', function () {
    Queue::fake();
    speaker();
    $job = JobPosting::create(['source' => 'manual', 'title' => 'Dev', 'description' => 'x']);
    app(AssessmentRecorder::class)->record(Assessments::queue($job), readVerdict(speaking(['Dutch', 'B2'])));
    expect($job->fresh()->skip_reason)->toBe(SkipReason::Language);

    Profile::current()->update(['languages' => [['language' => 'Dutch', 'level' => 'B1']]]);
    expect(app(LocationRule::class)->apply()['restored'])->toBe(1);

    $this->actingAs(User::factory()->create())->get('/board')
        ->assertInertia(fn (Assert $page) => $page->where('lanes.inbox.0.notes', ['Dutch B2?']));
});

it('turns the profile\'s language strings into rows when migrating, and back', function () {
    $migration = require database_path('migrations/2027_01_07_000000_make_profile_languages_rows.php');
    Profile::current();
    DB::table('profiles')->update(['languages' => json_encode(['English B2', 'Romanian native', 'fluent French'])]);

    $migration->up();

    expect(Profile::current()->languages)->toBe([
        ['language' => 'English', 'level' => 'B2'], ['language' => 'Romanian', 'level' => 'native'],
        ['language' => 'fluent French', 'level' => null],
    ]);

    $migration->down();
    expect(json_decode((string) DB::table('profiles')->value('languages'), true))
        ->toBe(['English B2', 'Romanian native', 'fluent French']);
});
