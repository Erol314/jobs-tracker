<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\SyncMailbox;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('mail:sync')]
#[Description('Look in the connected Gmail for replies to applications')]
class SyncMailCommand extends Command
{
    public function handle(): int
    {
        SyncMailbox::dispatchSync();

        return self::SUCCESS;
    }
}
