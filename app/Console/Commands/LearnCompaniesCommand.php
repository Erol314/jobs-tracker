<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Discovery\LearnCompanies;
use App\Discovery\OwnPostings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ats:learn {--limit=20 : How many waiting companies to look up}
    {--jobs=10 : How many jobs a board won\'t let you apply to, looked up on the company\'s own board}')]
#[Description('Look for the job boards of companies the other boards showed, and for the company\'s own posting of '
    .'jobs a board won\'t let you apply to')]
class LearnCompaniesCommand extends Command
{
    public function handle(LearnCompanies $learn): int
    {
        if (! config('services.ats.learn')) {
            $this->line('Learning companies is switched off.');

            return self::SUCCESS;
        }
        $limit = $this->option('limit');
        $r = $learn->run(is_numeric($limit) ? max(1, (int) $limit) : 20);
        $jobs = $this->option('jobs');
        $own = (new OwnPostings($learn))->run(is_numeric($jobs) ? max(0, (int) $jobs) : 10);
        $skipped = $learn->skipped() !== []
            ? ' Left for the next run, limiting requests: '.implode(', ', $learn->skipped()).'.' : '';
        $this->line("Tried {$r['tried']} companies, found {$r['found']}. Looked up {$own['checked']} jobs a board "
            ."won't let you apply to, found {$own['found']} on the company's own board.{$skipped}");

        return self::SUCCESS;
    }
}
