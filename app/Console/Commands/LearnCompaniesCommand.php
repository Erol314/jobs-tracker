<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Discovery\LearnCompanies;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ats:learn {--limit=20 : How many waiting companies to look up}')]
#[Description('Look for the Greenhouse, Ashby, Lever or Workable board of companies the other boards showed')]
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
        $skipped = $r['skipped'] !== []
            ? ' Left for the next run, limiting requests: '.implode(', ', $r['skipped']).'.' : '';
        $this->line("Tried {$r['tried']} companies, found {$r['found']}.{$skipped}");

        return self::SUCCESS;
    }
}
