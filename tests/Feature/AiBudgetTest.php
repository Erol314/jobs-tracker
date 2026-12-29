<?php

declare(strict_types=1);

use App\Assessment\AiPaused;
use App\Assessment\AiUse;
use App\Enums\AiAction;
use App\Enums\PauseReason;
use App\Models\AiCall;
use App\Models\AppSetting;
use App\Models\User;
use App\Usage\AiBudget;
use App\Usage\AiTask;
use App\Usage\AiUsage;
use Illuminate\Console\Scheduling\Schedule;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 15)->setTime(12, 0));
    $this->actingAs(User::factory()->create());
});

function budgets(?float $day, ?float $month = null): void
{
    AppSetting::current()->update(['ai_budget_day' => $day, 'ai_budget_month' => $month]);
}

function spent(float $cost, ?DateTimeInterface $at = null): void
{
    AiCall::create(['action' => AiAction::Check, 'via' => AiUsage::API, 'model' => 'claude-haiku-5-5',
        'cost_usd' => $cost, 'created_at' => $at ?? now()]);
}

it('pauses before the call that would pass a spent daily budget, and says why', function () {
    budgets(day: 1.0);
    spent(1.2);

    expect(fn () => AiUse::ensureNotPaused())->toThrow(AiPaused::class)
        ->and(AiUse::reason())->toBe(PauseReason::DayBudget);
});

it('pauses as soon as a recorded call passes a budget, so the meter shows it', function () {
    budgets(day: null, month: 5.0);
    spent(4.0, now()->subDays(3));
    AiUsage::record(AiTask::of(AiAction::Keywords), AiUsage::CLAUDE_CODE, 'claude-haiku-5-5',
        ['input' => 0, 'output' => 0, 'cache_write' => 0, 'cache_read' => 0], cost: 1.5);

    expect(AiUse::reason())->toBe(PauseReason::MonthBudget);
});

it('lifts a daily-budget pause the next day', function () {
    budgets(day: 1.0);
    spent(1.2);
    AiBudget::enforce();

    expect(AiBudget::liftEnded())->toBe(0)->and(AiUse::paused())->toBeTrue();

    $this->travel(1)->days();
    AiBudget::liftEnded();

    expect(AiUse::paused())->toBeFalse()->and(AiUse::reason())->toBeNull();
});

it('turns a daily-budget pause into a monthly one that waits for the owner', function () {
    budgets(day: 1.0, month: 3.0);
    spent(2.0, now()->subDays(2));
    AiUse::pause(PauseReason::DayBudget);
    spent(1.2); // today: over both

    AiBudget::liftEnded();
    $this->travel(1)->days();
    AiBudget::liftEnded();

    expect(AiUse::reason())->toBe(PauseReason::MonthBudget);
});

it('lets nothing lift an owner\'s pause but the owner', function () {
    AiUse::pause();
    $this->travel(1)->days();
    AiBudget::liftEnded(monthToo: true);

    expect(AiUse::reason())->toBe(PauseReason::Owner);
});

it('refuses Resume while a budget is spent, and says what to do', function () {
    budgets(day: 1.0);
    spent(1.2);
    AiBudget::enforce();

    $this->put(route('ai-use.update'), ['paused' => false])
        ->assertRedirect()
        ->assertInertiaFlash('toast.type', 'error');

    expect(AiUse::paused())->toBeTrue();
});

it('lifts a budget pause when the owner raises the budget, and pauses when one is set below the spend', function () {
    spent(1.2);
    $this->put(route('ai-spend-settings.update'), ['budget_day' => '1', 'budget_month' => ''])
        ->assertRedirect(route('ai-spend-settings.edit'));

    expect(AiUse::reason())->toBe(PauseReason::DayBudget);

    $this->put(route('ai-spend-settings.update'), ['budget_day' => '2', 'budget_month' => '']);

    expect(AiUse::paused())->toBeFalse()
        ->and(AppSetting::current()->ai_budget_day)->toBe(2.0)
        ->and(AppSetting::current()->ai_budget_month)->toBeNull();
});

it('refuses a monthly budget below the daily one', function () {
    $this->put(route('ai-spend-settings.update'), ['budget_day' => '5', 'budget_month' => '2'])
        ->assertSessionHasErrors('budget_month');
    $this->put(route('ai-spend-settings.update'), ['budget_day' => '', 'budget_month' => '2'])
        ->assertSessionHasNoErrors();
});

it('gives the side panel the budgets and the reason for a pause', function () {
    budgets(day: 1.0, month: 30.0);
    spent(1.2);
    AiBudget::enforce();

    $this->get(route('ai-spend-settings.edit'))->assertInertia(fn (Assert $page) => $page
        ->component('settings/AiSpend')
        ->where('budgets', ['day' => 1, 'month' => 30])
        ->where('ai.reason', 'day_budget')
        ->where('ai.budget_day', 1)
        ->where('ai.today', 1.2));
});

it('checks for a new day every few minutes, in the scheduler', function () {
    $events = collect(app(Schedule::class)->events());

    expect($events->contains(fn ($e) => $e->description === 'ai-budget' && $e->expression === '*/5 * * * *'))
        ->toBeTrue();
});
