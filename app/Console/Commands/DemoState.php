<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\OnDemoDatabase;
use Database\Seeders\DemoStates;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Adds named sample states to the demo database (after demo:reset), e.g. for a screenshot of a failed check. */
#[Signature('demo:state {names?* : States to add, in order} {--list : Show the states}')]
#[Description('Add sample states (failed checks, replies of every kind, …) to the demo database')]
class DemoState extends Command
{
    use OnDemoDatabase;

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Not in production.');

            return self::FAILURE;
        }

        $names = $this->argument('names');
        $unknown = array_diff($names, array_keys(DemoStates::STATES));
        if ($this->option('list') || $names === [] || $unknown !== []) {
            foreach ($unknown as $name) {
                $this->error("Unknown state: {$name}");
            }
            $rows = collect(DemoStates::STATES)->map(fn ($adds, $name) => [$name, $adds])->values();
            $this->table(['State', 'Adds'], $rows);

            return $unknown === [] ? self::SUCCESS : self::FAILURE;
        }

        $this->onDemoDatabase(function () use ($names) {
            foreach ($names as $name) {
                DemoStates::apply($name);
                $this->line("Added: {$name}");
            }
        });

        return self::SUCCESS;
    }
}
