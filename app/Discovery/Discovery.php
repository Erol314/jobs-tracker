<?php

namespace App\Discovery;

use App\Assessment\Assessments;
use App\Enums\SkipReason;
use App\Models\Company;
use App\Models\CompanyHiringFact;
use App\Models\JobBoard;
use App\Models\JobPosting;
use App\Models\Profile;
use Closure;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Fetches one board and stores what is new, cheapest checks first, so Claude only sees postings that can matter:
 *  1. keep postings with at least one must-have keyword (the rest is another trade: not stored at all), and drop
 *     remote ones limited to countries the owner can neither work from nor target, and hybrid or on-site ones in a
 *     place they could not get to (PlaceFilter); none of these are stored;
 *  2. drop ones already stored (same board id or URL); the same job from another board only adds its link;
 *  3. a must-not keyword, a must-have keyword only in the description on a board that returns every trade (a
 *     passing mention), or a company known not to hire people in the owner's country, files the job as
 *     auto-skipped (visible and overridable) without a check;
 *  4. everything else lands in the Inbox and is queued for a check.
 */
class Discovery
{
    /** New jobs stored per board per run; the rest are picked up by the next runs. */
    public const MAX_NEW = 30;

    private const FACT_FRESH_DAYS = 90;

    private const DUPLICATE_WINDOW_DAYS = 30;

    /** @return array{found: int, matched: int, added: int} */
    public function run(Board $board): array
    {
        $state = JobBoard::for($board->key());
        $state->setStatus(JobBoard::RUNNING, 'Starting', 0);
        try {
            $result = $this->discover($board, fn (string $step, int $percent) => $state->setStatus(JobBoard::RUNNING, $step, $percent));
            $state->update(['last_run_at' => now(), 'last_found' => $result['found'], 'last_matched' => $result['matched'], 'last_added' => $result['added'], 'last_error' => null]);

            return $result;
        } catch (Throwable $e) {
            $state->update(['last_run_at' => now(), 'last_error' => Str::limit($e->getMessage(), 500)]);

            throw $e;
        } finally {
            $state->setStatus(JobBoard::IDLE);
        }
    }

    /**
     * @param  Closure(string, int): void  $report  step text and overall percent: fetching 0-70, saving 75-100
     * @return array{found: int, matched: int, added: int}
     */
    private function discover(Board $board, Closure $report): array
    {
        $profile = Profile::current();
        $mustHave = $profile->must_have_keywords ?? [];
        if ($mustHave === []) {
            throw new RuntimeException('Add must-have keywords to your job profile first; without them every posting would be kept.');
        }

        $postings = $board->fetch($mustHave, fn (string $step, float $fraction) => $report($step, (int) round($fraction * 70)));
        $report('Looking for your keywords in '.count($postings).' postings', 72);
        $matched = array_values(array_filter(
            $postings,
            fn (FoundPosting $p) => Keywords::mentionsAny($p->searchText(), $mustHave),
        ));
        $keywordMatches = count($matched);
        // Not stored at all: a deep search finds hundreds of these. A later profile change finds them on the next run.
        $countries = $profile->remoteCountries();
        $matched = array_values(array_filter(
            $matched,
            fn (FoundPosting $p) => Countries::allows($p->allowedCountries ?? [], $countries) !== false,
        ));
        // Also not stored: a hybrid or on-site job the owner could not get to (company boards list every office).
        $matched = array_values(array_filter($matched, fn (FoundPosting $p) => PlaceFilter::keeps($p, $profile)));
        // Jobs named after a keyword first, so passing mentions never take the places of real ones.
        $headline = fn (FoundPosting $p) => $board instanceof KeywordSearch
            || Keywords::mentionsAny($p->headline(), $mustHave);
        usort($matched, fn (FoundPosting $a, FoundPosting $b) => [$headline($b), $b->postedAt->timestamp ?? 0]
            <=> [$headline($a), $a->postedAt->timestamp ?? 0]);

        $added = 0;
        foreach ($matched as $i => $posting) {
            if ($added >= self::MAX_NEW) {
                break;
            }
            $report('Saving new jobs: '.count($matched).' match, '.$added.' new so far', 75 + (int) (25 * $i / count($matched)));
            if ($this->store($board, $posting, $profile, ! $headline($posting))) {
                $added++;
            }
        }

        return ['found' => count($postings), 'matched' => $keywordMatches, 'added' => $added];
    }

    /** Returns false when the posting was already known. */
    private function store(Board $board, FoundPosting $p, Profile $profile, bool $passing): bool
    {
        $known = JobPosting::where(fn ($q) => $q->where('source', $board->key())->where('external_id', $p->externalId))
            ->orWhere('url', $p->url)->exists();
        if ($known) {
            return false;
        }

        $company = filled($p->company) ? Company::findOrCreateByName($p->company) : null;
        if ($company && $this->recordDuplicate($company, $p, $board)) {
            return false;
        }

        $job = JobPosting::create([
            'source' => $board->key(),
            'external_id' => $p->externalId,
            'url' => $p->url,
            'title' => Str::limit($p->title, 250, ''),
            'company_id' => $company?->id,
            'location_text' => $p->location ? Str::limit($p->location, 250, '') : null,
            'allowed_countries' => $p->allowedCountries,
            'description' => $p->description,
            'posted_at' => $p->postedAt,
            'skip_reason' => $this->skipReason($p, $company, $profile, $passing),
        ]);
        if ($job->skip_reason === null) {
            Assessments::queue($job);
        }

        return true;
    }

    /** The same job (company and title) seen on another board recently: remember the extra link only. */
    private function recordDuplicate(Company $company, FoundPosting $p, Board $board): bool
    {
        $existing = JobPosting::where('company_id', $company->id)
            ->whereRaw('lower(title) = ?', [mb_strtolower(trim($p->title))])
            ->where('created_at', '>=', now()->subDays(self::DUPLICATE_WINDOW_DAYS))
            ->first();
        if (! $existing) {
            return false;
        }

        $seen = $existing->also_seen ?? [];
        if (! in_array($p->url, array_column($seen, 'url'), true)) {
            $existing->update(['also_seen' => [...$seen, ['source' => $board->key(), 'url' => $p->url]]]);
        }

        return true;
    }

    private function skipReason(FoundPosting $p, ?Company $company, Profile $profile, bool $passing): ?SkipReason
    {
        if (Keywords::mentionsAny($p->searchText(), $profile->must_not_keywords ?? [])) {
            return SkipReason::Keyword;
        }
        if ($passing) {
            return SkipReason::KeywordInDescription;
        }
        if ($company && $profile->residence_country) {
            $fact = CompanyHiringFact::where('company_id', $company->id)
                ->where('country', $profile->residence_country)->latest('learned_at')->first();
            $fresh = $fact && ($fact->source === 'user' || $fact->learned_at->gt(now()->subDays(self::FACT_FRESH_DAYS)));
            if ($fresh && ! $fact->can_hire) {
                return SkipReason::CompanyFact;
            }
        }

        return null;
    }
}
