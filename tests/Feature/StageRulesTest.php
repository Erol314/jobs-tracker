<?php

declare(strict_types=1);

use App\Assessment\AssessmentRecorder;
use App\Assessment\Assessments;
use App\Board\StageRules;
use App\Enums\AssessmentStatus;
use App\Enums\ClosedReason;
use App\Enums\EventType;
use App\Enums\MailStatus;
use App\Enums\RuleMode;
use App\Enums\SkipReason;
use App\Enums\Stage;
use App\Enums\StageRule;
use App\Enums\Step;
use App\Mail\ReplyClassification;
use App\Models\AppSetting;
use App\Models\JobPosting;
use App\Models\MailMessage;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->actingAs(User::factory()->create()));

/** Sets some rules; the others keep their defaults. */
function rules(array $rules): void
{
    AppSetting::current()->update(['stage_rules' => $rules]);
}

/**
 * A job in the Inbox whose check is done.
 *
 * @param  array<string, mixed>  $location
 * @param  array<model-property<JobPosting>, mixed>  $job
 */
function checkedJob(string $verdict = 'eligible', int $fit = 75, array $location = [], array $job = []): JobPosting
{
    $posting = JobPosting::create(['title' => 'PHP developer', 'description' => 'x', ...$job]);
    $posting->assessments()->create([
        'model' => 'test', 'status' => AssessmentStatus::Done, 'eligibility' => $verdict, 'fit_score' => $fit,
        'data' => ['location' => ['timezone_mismatch' => false, ...$location]],
    ]);

    return $posting;
}

/** Claude sorted an email about the job. */
function sorted(JobPosting $job, string $category): MailMessage
{
    $message = MailMessage::factory()->create(['status' => MailStatus::Queued, 'received_at' => now()]);

    $answer = ['job_id' => $job->id, 'category' => $category, 'summary' => 'x'];

    return ReplyClassification::save($message, $answer, JobPosting::whereKey($job->id)->get());
}

describe('rule 1 and 2: a check finished', function () {
    it('moves an eligible job with a good fit to To apply, and says why on the timeline', function () {
        $job = checkedJob('eligible', 75);

        expect(StageRules::load()->afterAssessment($job))->toBe(RuleMode::Auto);

        $job->refresh();
        expect($job->stage)->toBe(Stage::ToApply)
            ->and($job->stage_set_by)->toBe('rule:eligible_fit')
            ->and($job->events()->sole()->body)->toBe('inbox → to_apply (rule: eligible, fit ≥ 70, hours fit)');
    });

    it('runs from the assessment recorder', function () {
        Queue::fake();
        $job = JobPosting::create(['title' => 'Dev', 'description' => 'PHP']);
        $need = fn (string $importance, string $match) => [
            'text' => 'PHP', 'importance' => $importance, 'category' => 'skill', 'match' => $match, 'evidence' => null,
        ];

        app(AssessmentRecorder::class)->record(Assessments::queue($job), readVerdict([
            'eligibility' => ['verdict' => 'eligible', 'reason' => 'ok', 'quote' => null],
            'requirements' => [$need('must', 'strong'), $need('nice', 'none')], // fit 75
        ]));

        expect($job->fresh()->stage)->toBe(Stage::ToApply);
    });

    it('leaves a job below the fit, outside the hours or not eligible', function (string $v, int $fit, bool $tz) {
        $job = checkedJob($v, $fit, ['timezone_mismatch' => $tz]);

        StageRules::load()->afterAssessment($job);

        expect($job->fresh()->stage)->toBe(Stage::Inbox)->and($job->fresh()->suggested_stage)->toBeNull();
    })->with([['eligible', 69, false], ['eligible', 90, true], ['unclear', 95, false], ['likely', 79, false]]);

    it('uses the owner\'s fit number', function () {
        rules(['eligible_fit' => ['mode' => 'auto', 'fit' => 80]]);
        $job = checkedJob('eligible', 75);

        StageRules::load()->afterAssessment($job);

        expect($job->fresh()->stage)->toBe(Stage::Inbox);
    });

    it('only suggests a likely job with a high fit', function () {
        $job = checkedJob('likely', 85);

        expect(StageRules::load()->afterAssessment($job))->toBe(RuleMode::Suggest);

        $job->refresh();
        expect($job->stage)->toBe(Stage::Inbox)
            ->and($job->suggested_stage)->toBe(Stage::ToApply)
            ->and($job->suggested_rule?->value)->toBe('likely_fit');
    });

    it('does nothing while switched off', function () {
        rules(['eligible_fit' => ['mode' => 'off']]);
        $job = checkedJob();

        expect(StageRules::load()->afterAssessment($job))->toBeNull()->and($job->fresh()->stage)->toBe(Stage::Inbox);
    });

    it('never touches an auto-skipped job, or one past the Inbox', function () {
        $skipped = checkedJob(job: ['skip_reason' => SkipReason::NotEligible]);
        $applied = checkedJob(job: ['stage' => Stage::Applied]);

        StageRules::load()->afterAssessment($skipped);
        StageRules::load()->afterAssessment($applied);

        expect($skipped->fresh()->stage)->toBe(Stage::Inbox)->and($applied->fresh()->stage)->toBe(Stage::Applied);
    });

    it('does not move a job back after the owner took it out of To apply', function () {
        $job = checkedJob();
        StageRules::load()->afterAssessment($job);
        $this->patch("/jobs/{$job->id}/stage", ['stage' => 'inbox']);

        StageRules::load()->afterAssessment($job->fresh()); // a re-check

        expect($job->fresh()->stage)->toBe(Stage::Inbox);
    });
});

describe('undo', function () {
    it('puts the job back and keeps the rule from moving it again', function () {
        $job = checkedJob();
        StageRules::load()->afterAssessment($job);

        $this->post("/jobs/{$job->id}/undo-move")->assertRedirect();

        $job->refresh();
        expect($job->stage)->toBe(Stage::Inbox)
            ->and($job->stage_set_by)->toBe('owner')
            ->and($job->events()->latest('id')->first()->body)->toBe('to_apply → inbox (rule move undone)');
        StageRules::load()->afterAssessment($job);
        expect($job->fresh()->stage)->toBe(Stage::Inbox);
    });

    it('refuses once the job moved on by hand', function () {
        $job = checkedJob();
        StageRules::load()->afterAssessment($job);
        $this->patch("/jobs/{$job->id}/stage", ['stage' => 'applied']);

        $this->post("/jobs/{$job->id}/undo-move");

        expect($job->fresh()->stage)->toBe(Stage::Applied);
    });

    it('shows the auto mark on the card for a day', function () {
        $job = checkedJob();
        StageRules::load()->afterAssessment($job);

        $this->get('/board')->assertInertia(fn (Assert $page) => $page
            ->where('lanes.to_apply.0.auto_move.from', 'inbox'));
        $this->travel(25)->hours();
        $this->get('/board')->assertInertia(fn (Assert $page) => $page
            ->where('lanes.to_apply.0.auto_move', null));
    });
});

describe('a new check that no longer passes the job', function () {
    /** Runs a check through the recorder, as the queue worker does. */
    $check = function (JobPosting $job, string $verdict): JobPosting {
        app(AssessmentRecorder::class)->record(Assessments::queue($job), readVerdict([
            'eligibility' => ['verdict' => $verdict, 'reason' => 'x', 'quote' => null], 'fit_score' => 90,
        ]));

        return $job->fresh();
    };

    beforeEach(fn () => Queue::fake());

    it('takes back the rule move and skips the job in the Inbox', function () use ($check) {
        $job = $check(JobPosting::create(['title' => 'Dev', 'description' => 'PHP']), 'eligible');
        expect($job->stage)->toBe(Stage::ToApply);

        $job = $check($job, 'not_eligible');

        expect($job->stage)->toBe(Stage::Inbox)
            ->and($job->skip_reason)->toBe(SkipReason::NotEligible)
            ->and($job->movedByRule())->toBe(StageRule::EligibleFit)
            ->and($job->events()->latest('id')->first()->body)
            ->toBe('to_apply → inbox (rule: the new check skips it, not eligible)');
    });

    it('moves it on again when a later check passes it', function () use ($check) {
        $job = $check(JobPosting::create(['title' => 'Dev', 'description' => 'PHP']), 'eligible');
        $check($job, 'not_eligible');

        $job = $check($job, 'eligible');

        expect($job->stage)->toBe(Stage::ToApply)->and($job->skip_reason)->toBeNull();
    });

    it('leaves a job the owner moved to To apply where it is', function () use ($check) {
        $job = JobPosting::create(['title' => 'Dev', 'description' => 'PHP']);
        $job->moveTo(Stage::ToApply);

        $job = $check($job, 'not_eligible');

        expect($job->stage)->toBe(Stage::ToApply)->and($job->skip_reason)->toBeNull();
    });

    it('lets the owner undo the take-back, which also ends the skip', function () use ($check) {
        $job = $check(JobPosting::create(['title' => 'Dev', 'description' => 'PHP']), 'eligible');
        $check($job, 'not_eligible');

        $this->post("/jobs/{$job->id}/undo-move")->assertRedirect();

        $job->refresh();
        expect($job->stage)->toBe(Stage::ToApply)
            ->and($job->skip_reason)->toBeNull()
            ->and($job->overridden_at)->not->toBeNull();
        expect($check($job, 'not_eligible')->stage)->toBe(Stage::ToApply);
    });
});

describe('suggestions on the card', function () {
    it('moves the job when the owner accepts', function () {
        $job = checkedJob('likely', 85);
        StageRules::load()->afterAssessment($job);
        $this->get('/board')->assertInertia(fn (Assert $page) => $page
            ->where('lanes.inbox.0.suggestion.stage', 'to_apply'));

        $this->post("/jobs/{$job->id}/suggestion/accept")->assertRedirect();

        expect($job->fresh()->stage)->toBe(Stage::ToApply)
            ->and($job->fresh()->suggested_stage)->toBeNull()
            ->and($job->fresh()->stage_set_by)->toBe('owner');
    });

    it('does not suggest it again after a dismiss', function () {
        $job = checkedJob('likely', 85);
        StageRules::load()->afterAssessment($job);

        $this->post("/jobs/{$job->id}/suggestion/dismiss")->assertRedirect();
        StageRules::load()->afterAssessment($job->fresh());

        expect($job->fresh()->suggested_stage)->toBeNull()->and($job->fresh()->stage)->toBe(Stage::Inbox);
    });
});

describe('rule 5: application sent', function () {
    it('moves a job to Applied when the owner logs a CV sent', function () {
        $job = JobPosting::create(['description' => 'x', 'stage' => Stage::ToApply]);

        $this->post("/jobs/{$job->id}/events", ['type' => 'cv_sent']);

        expect($job->fresh()->stage)->toBe(Stage::Applied)
            ->and($job->fresh()->stage_set_by)->toBe('rule:application_sent');
    });

    it('moves a job in To apply to Applied, acknowledged, on a thanks-for-applying email', function () {
        $job = JobPosting::create(['description' => 'x', 'stage' => Stage::ToApply]);

        $message = sorted($job, 'acknowledgement');

        expect($job->fresh()->stage)->toBe(Stage::Applied)
            ->and($job->fresh()->step)->toBe(Step::Acknowledged)
            ->and($message->fresh()->hasPendingSuggestion())->toBeFalse();
    });
});

describe('mail rules', function () {
    it('rule 6: marks a job in Applied as acknowledged', function () {
        $job = JobPosting::create(['description' => 'x', 'stage' => Stage::Applied]);

        sorted($job, 'acknowledgement');

        expect($job->fresh()->step)->toBe(Step::Acknowledged)
            ->and($job->events()->where('type', EventType::StepChanged)->sole()->body)
            ->toBe('applied: acknowledged (rule: "thanks for applying" email)');
    });

    it('rule 7: suggests Interviewing with the step', function () {
        $job = JobPosting::create(['description' => 'x', 'stage' => Stage::Applied]);

        $message = sorted($job, 'assessment');

        expect($message->suggested_stage)->toBe(Stage::Interviewing)
            ->and($message->suggested_step)->toBe(Step::TestTask)
            ->and($job->fresh()->stage)->toBe(Stage::Applied);
    });

    it('takes the step along when the owner accepts', function () {
        $job = JobPosting::create(['description' => 'x', 'stage' => Stage::Applied]);
        $message = sorted($job, 'interview');

        $this->post("/replies/{$message->id}/accept")->assertRedirect();

        expect($job->fresh()->stage)->toBe(Stage::Interviewing)->and($job->fresh()->step)->toBe(Step::Screening);
    });

    it('rule 8 on Auto closes the job as rejected', function () {
        rules(['rejection' => ['mode' => 'auto']]);
        $job = JobPosting::create(['description' => 'x', 'stage' => Stage::Applied]);

        sorted($job, 'rejection');

        expect($job->fresh()->stage)->toBe(Stage::Closed)
            ->and($job->fresh()->closed_reason)->toBe(ClosedReason::Rejected);
    });

    it('never moves a job out of Interviewing: rules 8 and 10 only suggest there', function (string $category) {
        rules(['rejection' => ['mode' => 'auto'], 'offer' => ['mode' => 'auto']]);
        $job = JobPosting::create(['description' => 'x', 'stage' => Stage::Interviewing]);

        $message = sorted($job, $category);

        expect($job->fresh()->stage)->toBe(Stage::Interviewing)->and($message->hasPendingSuggestion())->toBeTrue();
    })->with(['rejection', 'offer']);

    it('never moves a closed job back, even on Auto', function () {
        rules(['offer' => ['mode' => 'auto']]);
        $job = JobPosting::create(['description' => 'x', 'stage' => Stage::Closed, 'closed_reason' => 'ghosted']);

        $message = sorted($job, 'offer');

        expect($job->fresh()->stage)->toBe(Stage::Closed)->and($message->hasPendingSuggestion())->toBeTrue();
    });

    it('suggests nothing while a mail rule is off', function () {
        rules(['interview' => ['mode' => 'off']]);
        $job = JobPosting::create(['description' => 'x', 'stage' => Stage::Applied]);

        expect(sorted($job, 'interview')->suggested_stage)->toBeNull();
    });
});

describe('daily rules', function () {
    it('rule 4: suggests closing a job untouched in the Inbox', function () {
        $old = JobPosting::create(['description' => 'x', 'stage_changed_at' => now()->subDays(31)]);
        $fresh = JobPosting::create(['description' => 'x', 'stage_changed_at' => now()->subDays(5)]);
        $noted = JobPosting::create(['description' => 'x', 'stage_changed_at' => now()->subDays(40)]);
        $noted->events()->create(['type' => EventType::Note, 'occurred_at' => now()->subDays(2)]);

        $this->artisan('jobs:stage-rules')->assertSuccessful();

        expect($old->fresh()->suggested_stage)->toBe(Stage::Closed)
            ->and($old->fresh()->suggested_closed_reason)->toBe(ClosedReason::NotInterested)
            ->and($fresh->fresh()->suggested_stage)->toBeNull()
            ->and($noted->fresh()->suggested_stage)->toBeNull();
    });

    it('rule 9 on Auto closes an application nobody answered as ghosted', function () {
        rules(['ghosted' => ['mode' => 'auto', 'days' => 21]]);
        $applied = fn () => JobPosting::create([
            'description' => 'x', 'stage' => Stage::Applied, 'stage_changed_at' => now()->subDays(22),
        ]);
        $mail = fn (JobPosting $job, string $category, int $daysAgo) => MailMessage::factory()->create([
            'job_posting_id' => $job->id, 'category' => $category, 'received_at' => now()->subDays($daysAgo),
        ]);
        $silent = $applied();
        $mail($acked = $applied(), 'acknowledgement', 20);
        $mail($answered = $applied(), 'question', 3);

        $this->artisan('jobs:stage-rules')->assertSuccessful();

        expect($silent->fresh()->closed_reason)->toBe(ClosedReason::Ghosted)
            ->and($acked->fresh()->closed_reason)->toBe(ClosedReason::Ghosted) // "we got it" is not an answer
            ->and($answered->fresh()->stage)->toBe(Stage::Applied);
    });

    it('rule 11: puts a reminder on a job long in To apply', function () {
        JobPosting::create(['description' => 'x', 'stage' => Stage::ToApply, 'stage_changed_at' => now()->subDays(15)]);

        $this->get('/board')->assertInertia(fn (Assert $page) => $page->where('lanes.to_apply.0.reminder', true));
    });

    it('is scheduled daily', function () {
        $events = collect(app(Schedule::class)->events());

        $daily = $events->first(fn ($e) => str_contains((string) $e->command, 'jobs:stage-rules'));

        expect($daily?->expression)->toBe('0 0 * * *');
    });
});

describe('Settings → Automation', function () {
    it('shows each rule with its mode and numbers', function () {
        $this->get('/settings/automation')->assertInertia(fn (Assert $page) => $page
            ->component('settings/Automation')
            ->where('rules.0.key', 'eligible_fit')->where('rules.0.mode', 'auto')->where('rules.0.fit', 70)
            ->where('existing', 0));
    });

    it('saves the modes and numbers', function () {
        $rules = collect(StageRules::load()->all())->map(fn ($r) => [...$r, 'mode' => $r['mode']->value])->all();
        $rules['eligible_fit'] = ['mode' => 'suggest', 'fit' => 85];

        $this->put('/settings/automation', ['rules' => $rules])->assertSessionHasNoErrors();

        $loaded = StageRules::load();
        expect($loaded->mode(StageRule::EligibleFit))->toBe(RuleMode::Suggest)
            ->and($loaded->number(StageRule::EligibleFit, 'fit'))->toBe(85);
    });

    it('refuses a mode the rule does not have, and a fit over 100', function () {
        $rules = collect(StageRules::load()->all())->map(fn ($r) => [...$r, 'mode' => $r['mode']->value])->all();
        $rules['apply_reminder']['mode'] = 'auto';
        $rules['likely_fit']['fit'] = 101;

        $this->put('/settings/automation', ['rules' => $rules])
            ->assertSessionHasErrors(['rules.apply_reminder.mode', 'rules.likely_fit.fit']);
    });

    it('applies the check rules once to the jobs already in the Inbox', function () {
        $match = checkedJob('eligible', 90);
        $suggest = checkedJob('likely', 90);
        checkedJob('eligible', 40);

        $this->get('/settings/automation')->assertInertia(fn (Assert $page) => $page->where('existing', 2));
        $this->post('/settings/automation/apply-existing')->assertRedirect();

        expect($match->fresh()->stage)->toBe(Stage::ToApply)
            ->and($suggest->fresh()->suggested_stage)->toBe(Stage::ToApply);
        $this->get('/settings/automation')->assertInertia(fn (Assert $page) => $page->where('existing', 0));
    });
});
