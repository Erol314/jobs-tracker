<?php

declare(strict_types=1);

namespace App\Assessment;

/** The fit score and how it was reached (FitScore), stored with the verdict so the job page can explain it. */
final readonly class Fit
{
    /** @param  'requirements'|'claude'  $source  computed from the requirements, or Claude's own estimate */
    public function __construct(
        public int $score,
        public string $source,
        public ?int $base = null,
        public int $domainBonus = 0,
        public int $redFlagPenalty = 0,
        public int $missingMust = 0,
        public ?int $cap = null,
    ) {}

    /**
     * @return array{score: int, source: string, base: int|null, domain_bonus: int, red_flag_penalty: int,
     *     missing_must: int, cap: int|null}
     */
    public function toArray(): array
    {
        return ['score' => $this->score, 'source' => $this->source, 'base' => $this->base,
            'domain_bonus' => $this->domainBonus, 'red_flag_penalty' => $this->redFlagPenalty,
            'missing_must' => $this->missingMust, 'cap' => $this->cap];
    }
}
