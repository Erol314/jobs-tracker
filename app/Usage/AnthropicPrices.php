<?php

declare(strict_types=1);

namespace App\Usage;

use App\Models\AppSetting;
use App\Models\ModelPrice;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Anthropic's API prices, read from its price page: the API does not give them. The page has a markdown version
 * whose first table lists every model. What it says is checked before it is stored; when it can't be read or looks
 * wrong, the prices stay as they were and the settings page shows why.
 *
 * @phpstan-type Parts array{input: float, output: float, cache_write: float, cache_read: float}
 * @phpstan-type Listed array{model: string, name: string, price: Parts, long_from: int|null, long: Parts|null}
 */
final class AnthropicPrices
{
    public const PAGE = 'https://platform.claude.com/docs/en/about-claude/pricing';

    /** The scheduler asks every hour; the page is read again once this much time has passed since it last worked. */
    public const EVERY_HOURS = 23;

    /** The table's columns the app needs, by the page's own headings. */
    private const COLUMNS = [
        'input' => 'Base input tokens',
        'cache_write' => '5m cache writes',
        'cache_read' => 'Cache hits and refreshes',
        'output' => 'Output tokens',
    ];

    public static function due(): bool
    {
        $checked = AppSetting::current()->prices_checked_at;

        return $checked === null || $checked->lt(now()->subHours(self::EVERY_HOURS));
    }

    /**
     * Reads the page, stores its prices and works out the cost of calls that had none.
     *
     * @return list<string> the models whose price changed
     *
     * @throws PriceListError
     */
    public static function sync(): array
    {
        try {
            $markdown = Http::timeout(20)->get(self::PAGE.'.md')->throw()->body();
        } catch (ConnectionException|RequestException $e) {
            throw self::failed(new PriceListError($e->getMessage(), previous: $e));
        }

        return self::read($markdown);
    }

    /**
     * Stores the prices of a copy of the page (the demo data reads a saved one).
     *
     * @return list<string> the models whose price changed
     *
     * @throws PriceListError
     */
    public static function read(string $markdown): array
    {
        try {
            $listed = self::parse($markdown);
            $known = ModelPrice::whereNotNull('input_usd')->count();
            if (count($listed) < intdiv($known, 2)) {
                throw new PriceListError('The price page lists only '.count($listed)." models; {$known} are known.");
            }
        } catch (PriceListError $e) {
            throw self::failed($e);
        }
        $changed = DB::transaction(fn () => self::store($listed));
        AppSetting::current()->update(['prices_checked_at' => now(), 'prices_error' => null]);
        Prices::fillUnpriced();

        return $changed;
    }

    private static function failed(PriceListError $e): PriceListError
    {
        AppSetting::current()->update(['prices_error' => $e->getMessage()]);
        Log::warning('Could not read Anthropic\'s prices: '.$e->getMessage());

        return $e;
    }

    /**
     * The models in the page's price table. A model with a dearer price for long prompts has two rows.
     *
     * @return list<Listed>
     *
     * @throws PriceListError
     */
    public static function parse(string $markdown): array
    {
        $lines = explode("\n", $markdown);
        $columns = null;
        $header = 0;
        foreach ($lines as $i => $line) {
            $cells = self::cells($line);
            if ($cells[0] === 'Model' && in_array(self::COLUMNS['input'], $cells, true)) {
                $columns = self::columns($cells);
                $header = $i;
                break;
            }
        }
        if ($columns === null) {
            throw new PriceListError('The price table is not on the page any more.');
        }

        /** @var array<string, Listed> $models */
        $models = [];
        foreach (array_slice($lines, $header + 2) as $line) {
            if (! str_starts_with(trim($line), '|')) {
                break; // the end of the table
            }
            $cells = self::cells($line);
            $label = preg_replace('/<sup>.*?<\/sup>/', '', $cells[0]) ?? '';
            $name = trim(preg_replace('/\s*\(.*$/', '', $label) ?? '');
            $model = 'claude-'.strtolower(preg_replace('/[\s.]+/', '-', trim(substr($name, strlen('Claude')))) ?? '');
            if (! str_starts_with($name, 'Claude ') || preg_match('/^claude-[a-z]+(-\d+)+$/', $model) !== 1) {
                continue; // a row this app can't name
            }
            $price = self::price($cells, $columns, $name);
            $models[$model] ??= ['model' => $model, 'name' => $name, 'price' => $price, 'long_from' => null,
                'long' => null];
            if (preg_match('/\(for prompts over ([\d,]+) tokens\)/i', $label, $m) === 1) {
                $models[$model]['long_from'] = (int) str_replace(',', '', $m[1]);
                $models[$model]['long'] = $price;
            } else {
                $models[$model]['price'] = $price;
            }
        }
        if (count($models) < 3) {
            throw new PriceListError('The price table has fewer than three models this app can read.');
        }

        return array_values($models);
    }

    /** @return non-empty-list<string> */
    private static function cells(string $line): array
    {
        return array_map(trim(...), explode('|', trim(trim($line), '|')));
    }

    /**
     * @param  list<string>  $headings
     * @return array<key-of<self::COLUMNS>, int>
     */
    private static function columns(array $headings): array
    {
        $columns = [];
        foreach (self::COLUMNS as $part => $heading) {
            $i = array_search($heading, $headings, true);
            if ($i === false) {
                throw new PriceListError("The price table has no \"{$heading}\" column any more.");
            }
            $columns[$part] = $i;
        }

        return $columns;
    }

    /**
     * @param  list<string>  $cells
     * @param  array<key-of<self::COLUMNS>, int>  $columns
     * @return Parts
     */
    private static function price(array $cells, array $columns, string $name): array
    {
        $usd = [];
        foreach ($columns as $part => $i) {
            if (preg_match('/\$\s*([\d.]+)\s*\/\s*MTok/', $cells[$i] ?? '', $m) !== 1) {
                throw new PriceListError("Can't read the {$part} price of {$name}.");
            }
            $usd[$part] = (float) $m[1];
        }
        $price = ['input' => $usd['input'] ?? 0.0, 'output' => $usd['output'] ?? 0.0,
            'cache_write' => $usd['cache_write'] ?? 0.0, 'cache_read' => $usd['cache_read'] ?? 0.0];
        // What every Claude price so far has been: a page read wrong fails here instead of setting nonsense prices.
        if (min($price) <= 0 || $price['output'] < $price['input'] || $price['cache_read'] > $price['input']
            || $price['cache_write'] < $price['input']) {
            throw new PriceListError("The prices read for {$name} look wrong.");
        }

        return $price;
    }

    /**
     * @param  list<Listed>  $listed
     * @return list<string> the models whose price changed
     */
    private static function store(array $listed): array
    {
        $changed = [];
        foreach ($listed as $m) {
            $row = ModelPrice::firstOrNew(['model' => $m['model']]);
            $priced = $row->input_usd !== null;
            $row->fill([
                'name' => $m['name'],
                'input_usd' => $m['price']['input'],
                'output_usd' => $m['price']['output'],
                'cache_write_usd' => $m['price']['cache_write'],
                'cache_read_usd' => $m['price']['cache_read'],
                'long_prompt_from' => $m['long_from'],
                'long_input_usd' => $m['long']['input'] ?? null,
                'long_output_usd' => $m['long']['output'] ?? null,
                'long_cache_write_usd' => $m['long']['cache_write'] ?? null,
                'long_cache_read_usd' => $m['long']['cache_read'] ?? null,
            ]);
            $prices = ['input_usd', 'output_usd', 'cache_write_usd', 'cache_read_usd', 'long_prompt_from',
                'long_input_usd', 'long_output_usd', 'long_cache_write_usd', 'long_cache_read_usd'];
            if ($priced && $row->isDirty($prices)) {
                $row->changed_at = now();
                $changed[] = $m['model'];
            }
            $row->save();
        }

        return $changed;
    }
}
