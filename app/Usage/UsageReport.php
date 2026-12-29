<?php

declare(strict_types=1);

namespace App\Usage;

use App\Assessment\ClaudeModels;
use App\Discovery\Boards;
use App\Enums\AiAction;
use App\Enums\Eligibility;
use App\Models\AiCall;
use App\Models\JobPosting;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * What the Usage page shows for a period: totals, spend per day and action, and the sums per action, board and model,
 * all from the usage ledger. A Claude Code run that checked several jobs is one call split into parts
 * (`shared_by`), so a call counts as 1/shared_by per row.
 *
 * @phpstan-type Sums array{name: string, cost: float, calls: float, tokens: int}
 */
final class UsageReport
{
    public const PERIODS = ['today', '7d', '30d', 'month'];

    private const TOKENS = 'input_tokens + output_tokens + cache_write_tokens + cache_read_tokens';

    private const CHECKS = [AiAction::Check->value, AiAction::Recheck->value];

    public function __construct(private CarbonImmutable $from) {}

    public static function for(string $period): self
    {
        $today = CarbonImmutable::today();

        return new self(match ($period) {
            'today' => $today,
            '7d' => $today->subDays(6),
            'month' => $today->startOfMonth(),
            default => $today->subDays(29),
        });
    }

    /**
     * @return array{
     *     from: string,
     *     totals: array{cost: float, calls: float, tokens: int, jobs: int, unpriced: int},
     *     unpriced_models: list<string>,
     *     days: list<array{date: string, action: string, cost: float}>,
     *     actions: list<Sums>,
     *     boards: list<array{source: string, name: string, cost: float, jobs: int, eligible: int}>,
     *     models: list<Sums>,
     *     recent: list<array<string, mixed>>,
     * }
     */
    public function toArray(): array
    {
        return [
            'from' => $this->from->toDateString(),
            'totals' => $this->totals(),
            'unpriced_models' => $this->unpricedModels(),
            'days' => $this->days(),
            'actions' => $this->sumsBy('action'),
            'boards' => $this->boards(),
            'models' => $this->sumsBy('model'),
            'recent' => $this->recent(),
        ];
    }

    /** @return Builder<AiCall> */
    private function calls(): Builder
    {
        return AiCall::where('created_at', '>=', $this->from);
    }

    /** @return array{cost: float, calls: float, tokens: int, jobs: int, unpriced: int} */
    private function totals(): array
    {
        $row = $this->calls()->toBase()->selectRaw(
            'SUM(cost_usd) AS cost, SUM(1.0 / shared_by) AS calls, SUM('.self::TOKENS.') AS tokens, '
            .'SUM(cost_usd IS NULL) AS unpriced',
        )->first();
        $jobs = $this->calls()->whereIn('action', self::CHECKS)->distinct()->count('job_posting_id');

        return [
            'cost' => round(self::num($row->cost ?? null), 4),
            'calls' => round(self::num($row->calls ?? null), 1),
            'tokens' => (int) self::num($row->tokens ?? null),
            'jobs' => $jobs,
            'unpriced' => (int) self::num($row->unpriced ?? null), // models whose price is not known here
        ];
    }

    /** @return list<string> the models of calls whose cost is not known, so the owner can price them */
    private function unpricedModels(): array
    {
        $models = [];
        foreach ($this->calls()->whereNull('cost_usd')->distinct()->pluck('model') as $model) {
            $models[] = ClaudeModels::baseId(self::str($model));
        }

        return array_values(array_unique($models));
    }

    /** @return list<array{date: string, action: string, cost: float}> */
    private function days(): array
    {
        return array_values($this->calls()->toBase()
            ->selectRaw('date(created_at) AS day, action, SUM(cost_usd) AS cost')
            ->groupBy('day', 'action')->orderBy('day')->get()
            ->map(fn (object $r) => [
                'date' => self::str($r->day ?? null), 'action' => self::str($r->action ?? null),
                'cost' => round(self::num($r->cost ?? null), 4),
            ])->all());
    }

    /**
     * @param  'action'|'model'  $column
     * @return list<Sums>
     */
    private function sumsBy(string $column): array
    {
        return array_values($this->calls()->toBase()
            ->selectRaw("{$column} AS name, SUM(cost_usd) AS cost, SUM(1.0 / shared_by) AS calls, "
                .'SUM('.self::TOKENS.') AS tokens')
            ->groupBy($column)->orderByDesc('cost')->get()
            ->map(fn (object $r) => [
                'name' => self::str($r->name ?? null),
                'cost' => round(self::num($r->cost ?? null), 4),
                'calls' => round(self::num($r->calls ?? null), 1),
                'tokens' => (int) self::num($r->tokens ?? null),
            ])->all());
    }

    /**
     * Spend per job board, with how many of the jobs checked there Claude found eligible: which boards are worth it.
     *
     * @return list<array{source: string, name: string, cost: float, jobs: int, eligible: int}>
     */
    private function boards(): array
    {
        $rows = $this->calls()->whereNotNull('source')->toBase()
            ->selectRaw('source, SUM(cost_usd) AS cost')->groupBy('source')->orderByDesc('cost')->get();
        $checked = $this->calls()->whereNotNull('source')->whereIn('action', self::CHECKS)
            ->distinct()->get(['source', 'job_posting_id']);
        $eligible = JobPosting::whereKey($checked->pluck('job_posting_id')->filter()->all())
            ->whereHas('latestVerdict', fn (Builder $q) => $q->where('eligibility', Eligibility::Eligible))
            ->pluck('id')->flip();
        $boards = Boards::all();

        return array_values($rows->map(function (object $r) use ($checked, $eligible, $boards) {
            $source = self::str($r->source ?? null);
            $jobs = $checked->where('source', $source);

            return [
                'source' => $source,
                'name' => isset($boards[$source]) ? $boards[$source]->name() : 'Added by hand',
                'cost' => round(self::num($r->cost ?? null), 4),
                'jobs' => $jobs->count(),
                'eligible' => $jobs->filter(fn (AiCall $c) => $eligible->has($c->job_posting_id))->count(),
            ];
        })->all());
    }

    /** @return list<array<string, mixed>> the latest calls, for "where did that go?" */
    private function recent(): array
    {
        return array_values($this->calls()->with('jobPosting:id,title,company_id', 'jobPosting.company:id,name')
            ->latest('id')->limit(50)->get()
            ->map(fn (AiCall $c) => [
                ...$c->only(['id', 'via', 'model', 'cost_usd', 'duration_ms', 'stop_reason', 'error', 'shared_by']),
                'action' => $c->action->value,
                'tokens' => $c->input_tokens + $c->output_tokens + $c->cache_write_tokens + $c->cache_read_tokens,
                'created_at' => $c->created_at,
                'job' => $c->jobPosting === null ? null : [
                    'id' => $c->jobPosting->id, 'title' => $c->jobPosting->title,
                    'company' => $c->jobPosting->company?->name,
                ],
            ])->all());
    }

    /** SQLite sums come back as int, float, numeric string or null. */
    private static function num(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
