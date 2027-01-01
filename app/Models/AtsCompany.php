<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A company whose public job board a company board source (Greenhouse, Ashby, Lever, Workable, Rippling) reads.
 * "default" rows come from the list shipped in resources/data/ats, "user" rows were added by the owner from a board
 * address, "learned" rows by LearnCompanies.
 *
 * @property string $provider
 * @property string $token
 * @property string $name
 * @property string $origin
 * @property bool $enabled
 * @property int $misses
 */
class AtsCompany extends Model
{
    public const DEFAULT = 'default';

    public const USER = 'user';

    /** Found by LearnCompanies from a company an aggregator board showed. */
    public const LEARNED = 'learned';

    #[\Override]
    protected $guarded = ['id'];

    #[\Override]
    protected $attributes = ['origin' => self::DEFAULT, 'enabled' => true, 'misses' => 0];

    #[\Override]
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean', 'misses' => 'integer', 'last_fetched_at' => 'datetime', 'gone_at' => 'datetime',
        ];
    }

    /**
     * The companies to read next: enabled and not gone, the owner's own first, then the ones read longest ago.
     *
     * @return Builder<self>
     */
    public static function due(string $provider): Builder
    {
        return self::query()->where('provider', $provider)->where('enabled', true)->whereNull('gone_at')
            ->orderByRaw('origin = ? desc', [self::USER])->orderByRaw('origin = ? desc', [self::LEARNED])
            ->orderByRaw('last_fetched_at is not null')->orderBy('last_fetched_at')->orderBy('id');
    }
}
