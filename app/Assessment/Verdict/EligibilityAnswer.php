<?php

declare(strict_types=1);

namespace App\Assessment\Verdict;

use App\Enums\Eligibility;

/** Claude's answer to "can the owner be hired for this job?", with its reason and the posting's words for it. */
final readonly class EligibilityAnswer
{
    /**
     * $onlyCountryLimit: the only obstacle is that the job is limited to countries the owner doesn't live in, with no
     * hiring route stated; false in verdicts from before Claude was asked (read by HiringRouteRule).
     *
     * @param  string  $verdict  as Claude sent it; eligibility() reads it
     */
    public function __construct(
        public string $verdict = 'unclear',
        public ?string $reason = null,
        public ?string $quote = null,
        public bool $onlyCountryLimit = false,
    ) {}

    /** A verdict Claude made up counts as unclear, which sends the job to the owner. */
    public function eligibility(): Eligibility
    {
        return Eligibility::tryFrom($this->verdict) ?? Eligibility::Unclear;
    }

    /** @return array{verdict: string, reason: string|null, quote: string|null, only_country_limit: bool} */
    public function toArray(): array
    {
        return ['verdict' => $this->verdict, 'reason' => $this->reason, 'quote' => $this->quote,
            'only_country_limit' => $this->onlyCountryLimit];
    }
}
