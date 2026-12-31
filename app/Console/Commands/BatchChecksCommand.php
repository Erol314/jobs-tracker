<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Ai\Providers\AnthropicGateway;
use App\Assessment\BatchChecks;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ai:batches')]
#[Description('Record the answers of ended Batch API batches, then send the checks held for a batch')]
class BatchChecksCommand extends Command
{
    public function handle(AnthropicGateway $gateway): int
    {
        $answered = BatchChecks::collect($gateway);
        $sent = BatchChecks::send($gateway);
        $this->info("{$answered} check(s) answered, {$sent} sent in a batch.");

        return self::SUCCESS;
    }
}
