<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->demoFile = tempFile('demo-db-');
    config(['database.connections.demo.database' => $this->demoFile]);
    $this->artisan('demo:reset')->assertSuccessful();
    $this->demo = DB::connection('demo');
});

afterEach(function () {
    DB::purge('demo');
    @unlink($this->demoFile);
});

it('adds named states to the demo database only', function () {
    $default = config('database.default');

    $this->artisan('demo:state', ['names' => ['checks', 'replies', 'source-error']])->assertSuccessful();

    $demo = DB::connection('demo');
    $statuses = $demo->table('job_assessments')->pluck('status')->countBy()->all();
    $categories = $demo->table('mail_messages')->whereNotNull('category')
        ->distinct()->pluck('category')->sort()->values();

    expect($statuses)->toMatchArray(['queued' => 1, 'failed' => 1])
        ->and($categories->all())
        ->toBe(['acknowledgement', 'assessment', 'interview', 'offer', 'other', 'question', 'rejection'])
        ->and($demo->table('job_boards')->where('key', 'remoteok')->value('last_error'))->toContain('503')
        ->and(config('database.default'))->toBe($default)
        ->and(DB::table('job_assessments')->count())->toBe(0);
});

it('makes Himalayas jobs whose Apply button would refuse the demo owner, one also on its own board', function () {
    $this->artisan('demo:state', ['names' => ['apply-blocked']])->assertSuccessful();

    $jobs = DB::connection('demo')->table('job_postings')
        ->where('allowed_countries', '["Spain"]')->orderBy('id')->get();

    expect($jobs->pluck('source')->all())->toBe(['himalayas', 'himalayas'])
        ->and($jobs->pluck('also_seen')->filter()->join(''))->toContain('greenhouse')
        ->and($jobs->pluck('also_seen')->contains(null))->toBeTrue();
});

it('marks a job abroad that does not say how it hires as "ask them"', function () {
    $this->artisan('demo:state', ['names' => ['ask-them']])->assertSuccessful();

    $row = DB::connection('demo')->table('job_assessments')->where('data->location->ask_them', true)->sole();

    expect($row->eligibility)->toBe('unclear');
});

it('marks a job one step above the demo owner as a stretch role', function () {
    $this->artisan('demo:state', ['names' => ['stretch-role']])->assertSuccessful();

    $row = DB::connection('demo')->table('job_assessments')->where('data->seniority', 'lead')->sole();

    expect(json_decode($row->data, true)['location']['notes'])->toBe(['stretch role']);
});

it('notes a required language one step above the demo owner\'s level', function () {
    $this->artisan('demo:state', ['names' => ['language-note']])->assertSuccessful();

    $row = DB::connection('demo')->table('job_assessments')->where('data->location->notes', 'like', '%C2%')->sole();

    expect(json_decode($row->data, true)['location']['notes'])->toBe(['English C2?']);
});

it('keeps the verdicts the seeder made when verdicts is applied again', function () {
    $before = DB::connection('demo')->table('job_assessments')->count();

    $this->artisan('demo:state', ['names' => ['verdicts']])->assertSuccessful();

    expect(DB::connection('demo')->table('job_assessments')->count())->toBe($before);
});

it('makes the verdicts outdated with a newer CV', function () {
    $this->artisan('demo:state', ['names' => ['new-cv']])->assertSuccessful();

    $demo = DB::connection('demo');
    $active = $demo->table('profiles')->value('active_cv_version_id');
    expect($demo->table('cv_versions')->where('id', $active)->value('number'))->toBe(2)
        ->and($demo->table('job_assessments')->where('status', 'done')->whereNull('profile_hash')->count())->toBe(0);
});

it('adds a CV that Claude could not read', function () {
    $this->artisan('demo:state', ['names' => ['cv-read-error']])->assertSuccessful();

    $demo = DB::connection('demo');
    $active = $demo->table('profiles')->value('active_cv_version_id');
    expect($demo->table('cv_versions')->where('id', $active)->value('read_error'))->toContain('credits are used up')
        ->and($demo->table('app_settings')->value('assessment_mode'))->toBe('api');
});

it('empties the board', function () {
    $this->artisan('demo:state', ['names' => ['empty-board']])->assertSuccessful();

    expect(DB::connection('demo')->table('job_postings')->count())->toBe(0);
});

it('adds learned company boards next to one the owner added', function () {
    $this->artisan('demo:state', ['names' => ['learned-companies']])->assertSuccessful();

    $companies = DB::connection('demo')->table('ats_companies');
    expect((clone $companies)->where('origin', 'learned')->orderBy('token')->pluck('token')->all())
        ->toBe(['contosologistics', 'fabrikam-health', 'northwindpayments'])
        ->and((clone $companies)->where('origin', 'user')->count())->toBe(1);
});

it('lists the states and refuses an unknown one', function () {
    $this->artisan('demo:state', ['--list' => true])->expectsOutputToContain('source-error')->assertSuccessful();
    $this->artisan('demo:state', ['names' => ['nope']])->expectsOutputToContain('Unknown state: nope')->assertFailed();
});

it('adds a written cover letter to the job in To apply', function () {
    $this->artisan('demo:state', ['names' => ['cover-letter']])->assertSuccessful();

    expect($this->demo->table('cover_letters')->where('status', 'done')->value('text'))
        ->toStartWith('Dear Fabrikam Health team');
});

it('leaves two checks waiting for Claude Code', function () {
    $this->artisan('demo:state', ['names' => ['waiting-checks']])->assertSuccessful();

    expect($this->demo->table('job_assessments')->where('status', 'waiting')->count())->toBe(2)
        ->and($this->demo->table('app_settings')->value('assessment_mode'))->toBe('claude_code');
});

it('adds skipped jobs for every common reason, once', function () {
    $this->artisan('demo:state', ['names' => ['skipped-jobs', 'skipped-jobs']])->assertSuccessful();

    $reasons = $this->demo->table('job_postings')->whereNotNull('skip_reason')->pluck('skip_reason')->countBy()->all();

    expect($reasons)->toMatchArray([
        'not_eligible' => 4, 'location' => 3, 'keyword' => 2, 'keyword_only_in_description' => 2,
        'work_mode' => 2, 'timezone' => 1, 'salary' => 1, 'employment_type' => 1,
    ]);
});

it('adds Claude calls of every kind, from three boards', function () {
    $this->artisan('demo:state', ['names' => ['ai-spend']])->assertSuccessful();

    $demo = DB::connection('demo');
    expect($demo->table('ai_calls')->distinct()->count('action'))->toBe(6)
        ->and($demo->table('ai_calls')->distinct()->whereNotNull('source')->count('source'))->toBe(3)
        ->and($demo->table('ai_calls')->where('stop_reason', 'max_tokens')->count())->toBe(1);
});

it('blocks enough companies for the search box in the blocked-companies state, two with notes', function () {
    $this->artisan('demo:state', ['names' => ['blocked-companies']])->assertSuccessful();

    $blocked = $this->demo->table('companies')->whereNotNull('blocked_at');
    expect((clone $blocked)->count())->toBe(18)
        ->and($blocked->whereNotNull('block_note')->orderBy('name')->pluck('name')->all())
        ->toBe(['Adatum Talent Partners', 'Woodgrove Bank']);
});

it('holds one check and sends one in a batch for the batch-checks state', function () {
    $this->artisan('demo:state', ['names' => ['batch-checks']])->assertSuccessful();

    $checks = $this->demo->table('job_assessments')->where('in_batch', true);
    expect($this->demo->table('app_settings')->value('batch_checks'))->toBe(1)
        ->and((clone $checks)->whereNull('batch_id')->count())->toBe(1)
        ->and((clone $checks)->where('batch_id', 'msgbatch_demo')->count())->toBe(1);
});

it('pauses AI use for the daily budget in the ai-budget state, with an own price and an unpriced call', function () {
    $this->artisan('demo:state', ['names' => ['ai-budget']])->assertSuccessful();

    $demo = DB::connection('demo');
    expect($demo->table('app_settings')->value('ai_paused_reason'))->toBe('day_budget')
        ->and($demo->table('model_prices')->whereNotNull('own_input_usd')->count())->toBe(1)
        ->and($demo->table('ai_calls')->whereNull('cost_usd')->count())->toBe(1);
});

it('fills every stage for the public demo, each new job checked by the demo AI, with nothing left queued', function () {
    $this->artisan('demo:state', ['names' => ['showcase']])->assertSuccessful();

    $jobs = $this->demo->table('job_postings')->where('url', 'like', '%/showcase/%');
    $checks = $this->demo->table('job_assessments')->whereIn('job_posting_id', (clone $jobs)->pluck('id'));
    expect((clone $jobs)->count())->toBe(16)
        ->and((clone $jobs)->distinct()->pluck('stage')->sort()->values()->all())
        ->toBe(['applied', 'closed', 'inbox', 'interviewing', 'offer', 'to_apply'])
        ->and((clone $jobs)->whereNotNull('step')->count())->toBe(5)
        ->and((clone $checks)->where('status', 'done')->count())->toBe(16)
        ->and((clone $checks)->pluck('eligibility')->unique()->sort()->values()->all())
        ->toBe(['eligible', 'not_eligible', 'unclear'])
        ->and($this->demo->table('jobs')->count())->toBe(0)
        ->and(config('app.demo'))->toBeFalse();
});
