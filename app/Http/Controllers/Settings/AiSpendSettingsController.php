<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Assessment\ClaudeModels;
use App\Http\Controllers\Controller;
use App\Models\AiCall;
use App\Models\AppSetting;
use App\Models\ModelPrice;
use App\Usage\AiBudget;
use App\Usage\AnthropicPrices;
use App\Usage\Price;
use App\Usage\PriceListError;
use App\Usage\Prices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Daily and monthly spend limits for Claude, and the prices its cost is counted with.
 *
 * @phpstan-import-type Parts from AnthropicPrices
 */
class AiSpendSettingsController extends Controller
{
    public function edit(ClaudeModels $models): Response
    {
        $s = AppSetting::current();

        return Inertia::render('settings/AiSpend', [
            'budgets' => ['day' => $s->ai_budget_day, 'month' => $s->ai_budget_month],
            'prices' => $this->priceRows($models->list($s->claude_api_key)['models']),
            'pricesCheckedAt' => $s->prices_checked_at?->toIso8601String(),
            'pricesError' => $s->prices_error,
            'pricesPage' => AnthropicPrices::PAGE,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'budget_day' => ['nullable', 'numeric', 'min:0.01', 'max:100000'],
            'budget_month' => ['nullable', 'numeric', 'min:0.01', 'max:1000000',
                Rule::when($request->filled('budget_day'), ['gte:budget_day'])],
        ], ['budget_month.gte' => __('The monthly budget can\'t be below the daily one.')]);
        AppSetting::current()->update([
            'ai_budget_day' => $request->filled('budget_day') ? $request->float('budget_day') : null,
            'ai_budget_month' => $request->filled('budget_month') ? $request->float('budget_month') : null,
        ]);
        // A raised budget lifts its pause; one set below today's spend pauses at once.
        $started = AiBudget::liftEnded(monthToo: true);
        AiBudget::enforce();
        Inertia::flash('toast', ['type' => 'success', 'message' => $started === 0
            ? __('Budgets saved.')
            : __('Budgets saved. AI use is on again: :n held task(s) started.', ['n' => $started])]);

        return to_route('ai-spend-settings.edit');
    }

    /** A row with all four prices empty goes back to Anthropic's price. */
    public function updatePrices(Request $request): RedirectResponse
    {
        $rules = ['prices' => ['present', 'array', 'max:200'], 'prices.*.model' => ['required', 'string', 'max:100']];
        foreach (ModelPrice::PARTS as $part) {
            $others = array_map(fn (string $p) => "prices.*.{$p}", array_diff(ModelPrice::PARTS, [$part]));
            $rules["prices.*.{$part}"] = ['nullable', 'numeric', 'min:0', 'max:1000',
                'required_with:'.implode(',', $others)];
        }
        $request->validate($rules);
        foreach ($request->collect('prices') as $row) {
            if (! is_array($row) || ! is_string($row['model'] ?? null)) {
                continue;
            }
            $usd = fn (string $part): ?float => is_numeric($row[$part] ?? null) ? (float) $row[$part] : null;
            ModelPrice::updateOrCreate(['model' => ClaudeModels::baseId($row['model'])], [ // validated: all or none
                'own_input_usd' => $usd('input'),
                'own_output_usd' => $usd('output'),
                'own_cache_write_usd' => $usd('cache_write'),
                'own_cache_read_usd' => $usd('cache_read'),
            ]);
        }
        $filled = Prices::fillUnpriced();
        Inertia::flash('toast', ['type' => 'success', 'message' => $filled === 0
            ? __('Prices saved. They count for calls from now on.')
            : __('Prices saved. :n call(s) without a price got their cost.', ['n' => $filled])]);

        return to_route('ai-spend-settings.edit');
    }

    /** Read Anthropic's price page now instead of waiting for the daily check. */
    public function checkPrices(): RedirectResponse
    {
        try {
            $changed = AnthropicPrices::sync();
            Inertia::flash('toast', ['type' => 'success', 'message' => $changed === []
                ? __('Prices checked; none changed.')
                : __('Prices checked. Changed: :models.', ['models' => implode(', ', $changed)])]);
        } catch (PriceListError $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Could not read Anthropic\'s prices: :why', [
                'why' => $e->getMessage(),
            ])]);
        }

        return back();
    }

    /**
     * The models the app offers or has used, then every other model on Anthropic's page ($used false: shown on
     * request, so retired models don't crowd the list).
     *
     * @param  list<array{id: string, ...}>  $offered
     * @return list<array{model: string, name: string, used: bool, anthropic: Parts|null, own: Parts|null,
     *     changed_at: string|null}>
     */
    private function priceRows(array $offered): array
    {
        $used = array_map(fn (array $m) => ClaudeModels::baseId($m['id']), $offered);
        foreach (AiCall::distinct()->pluck('model') as $model) {
            if (is_string($model)) {
                $used[] = ClaudeModels::baseId($model);
            }
        }
        $stored = ModelPrice::orderBy('model')->get()->keyBy('model');
        foreach ($stored as $id => $row) {
            if ($row->ownPrice() !== null) {
                $used[] = (string) $id;
            }
        }
        $used = array_values(array_unique($used));
        $rows = [];
        foreach ([...$used, ...array_diff($stored->keys()->all(), $used)] as $id) {
            $row = $stored->get($id);
            $rows[] = [
                'model' => (string) $id,
                'name' => $row->name ?? ClaudeModels::nameOf((string) $id),
                'used' => in_array($id, $used, true),
                'anthropic' => self::parts($row?->anthropicPrice()),
                'own' => self::parts($row?->ownPrice()),
                'changed_at' => $row?->changed_at?->toDateString(),
            ];
        }

        return $rows;
    }

    /** @return Parts|null */
    private static function parts(?Price $price): ?array
    {
        return $price === null ? null : ['input' => $price->input, 'output' => $price->output,
            'cache_write' => $price->cacheWrite, 'cache_read' => $price->cacheRead];
    }
}
