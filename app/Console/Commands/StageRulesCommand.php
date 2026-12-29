<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Board\StageRules;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('jobs:stage-rules')]
#[Description('Run the daily stage rules: jobs left in the Inbox, applications nobody answered')]
class StageRulesCommand extends Command
{
    public function handle(): int
    {
        $n = StageRules::load()->daily();
        $this->info("{$n} job(s) moved or marked with a suggestion.");

        return self::SUCCESS;
    }
}
