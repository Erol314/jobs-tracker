<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Usage\AnthropicPrices;
use App\Usage\PriceListError;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ai:prices {--force : Read the page even if it was read less than a day ago}')]
#[Description('Read Anthropic\'s API prices from its price page')]
class PricesCommand extends Command
{
    public function handle(): int
    {
        if (! $this->option('force') && ! AnthropicPrices::due()) {
            $this->info('Prices were read less than '.AnthropicPrices::EVERY_HOURS.' hours ago.');

            return self::SUCCESS;
        }
        try {
            $changed = AnthropicPrices::sync();
        } catch (PriceListError $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info($changed === [] ? 'Prices read; none changed.' : 'Prices changed: '.implode(', ', $changed).'.');

        return self::SUCCESS;
    }
}
