<?php

declare(strict_types=1);

namespace App\Assessment\Verdict;

use App\Enums\Eligibility;

/** Claude's answer to "can the owner be hired for this job?", with its reason and the posting's words for it. */
final readonly class EligibilityAnswer
{
    /** @param  string  $verdict  as Claude sent it; eligibility() reads it */
    public function __construct(
        public string $verdict = 'unclear',
        public ?string $reason = null,
        public ?string $quote = null,
    ) {}

    /** A verdict Claude made up counts as unclear, which sends the job to the owner. */
    public function eligibility(): Eligibility
    {
        return Eligibility::tryFrom($this->verdict) ?? Eligibility::Unclear;
    }

    /** @return array{verdict: string, reason: string|null, quote: string|null} */
    public function toArray(): array
    {
        return ['verdict' => $this->verdict, 'reason' => $this->reason, 'quote' => $this->quote];
    }
}
