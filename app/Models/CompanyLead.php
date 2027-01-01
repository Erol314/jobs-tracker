<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A company an aggregator board showed that no company board list has yet (CompanyLeads). LearnCompanies looks for
 * its Greenhouse, Ashby, Lever or Workable board once: "found" when it added one, "missing" when there was none.
 *
 * @property string $name_key
 * @property string $name
 * @property string $title the job that brought the company, matched against the titles on a guessed board
 * @property list<string> $hints
 * @property list<array{provider: string, token: string}> $links
 * @property string $status
 * @property string|null $provider
 * @property string|null $token
 */
class CompanyLead extends Model
{
    public const PENDING = 'pending';

    public const FOUND = 'found';

    public const MISSING = 'missing';

    #[\Override]
    protected $guarded = ['id'];

    #[\Override]
    protected $attributes = ['status' => self::PENDING];

    #[\Override]
    protected function casts(): array
    {
        return ['hints' => 'array', 'links' => 'array', 'tried_at' => 'datetime'];
    }
}
