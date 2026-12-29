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
 * @phpstan-type Listed array{model: string, name: string, price: Parts, long_from: int|null, long: Parts|null,
 *     batch: array{input: float, output: float}|null}
 */
final class AnthropicPrices
{
    public const PAGE = 'https://platform.claude.com/docs/en/about-claude/pricing';

    /** The scheduler asks every hour; the page is read again once this much time has passed since it last worked. */
    public const EVERY_HOURS = 23;

    /** The Batch API's table: input and output only; cache prices in a batch get the same share off. */
    private const BATCH_COLUMNS = ['input' => 'Batch input', 'output' => 'Batch output'];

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
        $rows = self::rows($lines, self::COLUMNS)
            ?? throw new PriceListError('The price table is not on the page any more.');

        /** @var array<string, Listed> $models */
        $models = [];
        foreach ($rows as $row) {
            $price = self::price($row['cells'], $row['name']);
            $models[$row['model']] ??= ['model' => $row['model'], 'name' => $row['name'], 'price' => $price,
                'long_from' => null, 'long' => null, 'batch' => null];
            if ($row['long_from'] !== null) {
                $models[$row['model']]['long_from'] = $row['long_from'];
                $models[$row['model']]['long'] = $price;
            } else {
                $models[$row['model']]['price'] = $price;
            }
        }
        if (count($models) < 3) {
            throw new PriceListError('The price table has fewer than three models this app can read.');
        }
        // The Batch API's prices, from their own table. A model without one still goes in a batch; its calls are
        // saved without a cost and the Usage page names it, as for a model with no price at all.
        foreach (self::rows($lines, self::BATCH_COLUMNS) ?? [] as $row) {
            $listed = $models[$row['model']] ?? null;
            if ($listed === null || $row['long_from'] !== null) {
                continue;
            }
            $batch = ['input' => self::usd($row['cells']['input'] ?? '', 'batch input', $row['name']),
                'output' => self::usd($row['cells']['output'] ?? '', 'batch output', $row['name'])];
            if ($batch['input'] >= $listed['price']['input'] || $batch['output'] >= $listed['price']['output']) {
                throw new PriceListError("The batch prices read for {$row['name']} look wrong.");
            }
            $models[$row['model']]['batch'] = $batch;
        }

        return array_values($models);
    }

    /**
     * The rows of the first table with these columns, each named by the model's API id; null when there is none.
     *
     * @param  list<string>  $lines
     * @param  array<string, string>  $want  part => the column's heading; the first one finds the table
     * @return list<array{model: string, name: string, long_from: int|null, cells: array<string, string>}>|null
     */
    private static function rows(array $lines, array $want): ?array
    {
        foreach ($lines as $i => $line) {
            $headings = self::cells($line);
            if ($headings[0] !== 'Model' || ! in_array(reset($want), $headings, true)) {
                continue;
            }
            $columns = self::columns($headings, $want);
            $rows = [];
            foreach (array_slice($lines, $i + 2) as $row) {
                if (! str_starts_with(trim($row), '|')) {
                    break; // the end of the table
                }
                $cells = self::cells($row);
                $label = preg_replace('/<sup>.*?<\/sup>/', '', $cells[0]) ?? '';
                $name = trim(preg_replace('/\s*\(.*$/', '', $label) ?? '');
                $words = trim(substr($name, strlen('Claude'))); // "Opus 5.5"
                $model = 'claude-'.strtolower(preg_replace('/[\s.]+/', '-', $words) ?? '');
                if (! str_starts_with($name, 'Claude ') || preg_match('/^claude-[a-z]+(-\d+)+$/', $model) !== 1) {
                    continue; // a row this app can't name
                }
                $long = preg_match('/\(for prompts over ([\d,]+) tokens\)/i', $label, $m) === 1
                    ? (int) str_replace(',', '', $m[1]) : null;
                $rows[] = ['model' => $model, 'name' => $name, 'long_from' => $long,
                    'cells' => array_map(fn (int $c) => $cells[$c] ?? '', $columns)];
            }

            return $rows;
        }

        return null;
    }

    /** @return non-empty-list<string> */
    private static function cells(string $line): array
    {
        return array_map(trim(...), explode('|', trim(trim($line), '|')));
    }

    /**
     * @param  list<string>  $headings
     * @param  array<string, string>  $want
     * @return array<string, int>
     */
    private static function columns(array $headings, array $want): array
    {
        $columns = [];
        foreach ($want as $part => $heading) {
            $i = array_search($heading, $headings, true);
            if ($i === false) {
                throw new PriceListError("The price table has no \"{$heading}\" column any more.");
            }
            $columns[$part] = $i;
        }

        return $columns;
    }

    /**
     * @param  array<string, string>  $cells  part => the cell's text
     * @return Parts
     */
    private static function price(array $cells, string $name): array
    {
        $price = [
            'input' => self::usd($cells['input'] ?? '', 'input', $name),
            'output' => self::usd($cells['output'] ?? '', 'output', $name),
            'cache_write' => self::usd($cells['cache_write'] ?? '', 'cache write', $name),
            'cache_read' => self::usd($cells['cache_read'] ?? '', 'cache read', $name),
        ];
        // What every Claude price so far has been: a page read wrong fails here instead of setting nonsense prices.
        if ($price['output'] < $price['input'] || $price['cache_read'] > $price['input']
            || $price['cache_write'] < $price['input']) {
            throw new PriceListError("The prices read for {$name} look wrong.");
        }

        return $price;
    }

    private static function usd(string $cell, string $part, string $name): float
    {
        if (preg_match('/\$\s*([\d.]+)\s*\/\s*MTok/', $cell, $m) !== 1 || (float) $m[1] <= 0) {
            throw new PriceListError("Can't read the {$part} price of {$name}.");
        }

        return (float) $m[1];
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
                'batch_input_usd' => $m['batch']['input'] ?? null,
                'batch_output_usd' => $m['batch']['output'] ?? null,
            ]);
            $prices = ['input_usd', 'output_usd', 'cache_write_usd', 'cache_read_usd', 'long_prompt_from',
                'long_input_usd', 'long_output_usd', 'long_cache_write_usd', 'long_cache_read_usd', 'batch_input_usd',
                'batch_output_usd'];
            if ($priced && $row->isDirty($prices)) {
                $row->changed_at = now();
                $changed[] = $m['model'];
            }
            $row->save();
        }

        return $changed;
    }
}
