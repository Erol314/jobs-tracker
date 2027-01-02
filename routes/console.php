<?php

declare(strict_types=1);

use App\Demo\Demo;
use App\Models\JobBoard;
use App\Usage\AiBudget;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// The public demo fetches nothing (App\Demo\Demo): it skips the work below that would.

// Job boards. Remotive asks for at most 4 requests a day; every 6 hours respects that. At minute 17, not 00:
// Jobicy asks integrations to avoid the top of the hour, when most of them call.
Schedule::command('jobs:discover')->cron('17 */'.JobBoard::EVERY_HOURS.' * * *')->withoutOverlapping()
    ->skip(Demo::on(...));

// The boards of the new companies those runs showed (LearnCompanies), half an hour later so the fetches are done.
Schedule::command('ats:learn')->cron('47 */'.JobBoard::EVERY_HOURS.' * * *')->withoutOverlapping()->runInBackground()
    ->skip(Demo::on(...));

// Stage rules that look at time: jobs left in the Inbox, applications nobody answered (Settings → Automation).
Schedule::command('jobs:stage-rules')->daily();

// Replies to applications in the connected Gmail. Does nothing until Gmail is connected.
Schedule::command('mail:sync')->hourly()->withoutOverlapping()
    ->skip(Demo::on(...));

// A pause for today's budget lifts on the next day: checked often, so a computer asleep at midnight still catches up.
Schedule::call(fn () => AiBudget::liftEnded())->everyFiveMinutes()->name('ai-budget');

// Anthropic's prices, read once a day; asked every hour so a computer asleep at the time catches up.
Schedule::command('ai:prices')->hourly()->withoutOverlapping()
    ->skip(Demo::on(...));

// Batch API checks: answers of ended batches, then the held checks out in one batch.
Schedule::command('ai:batches')->everyFiveMinutes()->withoutOverlapping()
    ->skip(Demo::on(...));
