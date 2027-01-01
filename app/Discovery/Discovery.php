<?php

declare(strict_types=1);

namespace App\Discovery;

use App\Assessment\Assessments;
use App\Enums\DescriptionFormat;
use App\Enums\SkipReason;
use App\Models\Company;
use App\Models\CompanyHiringFact;
use App\Models\JobBoard;
use App\Models\JobPosting;
use App\Models\Profile;
use App\Models\SeenPosting;
use Closure;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Fetches one board and stores what is new, cheapest checks first, so Claude only sees postings that can matter:
 *  0. skip postings an earlier run already saw (SeenPosting, kept SEEN_DAYS); the ones that were dropped are seen
 *     again once the profile filters they were judged by change;
 *  1. keep postings with at least one must-have keyword (the rest is another trade: not stored at all), and drop
 *     remote ones limited to countries the owner can neither work from nor target, and hybrid or on-site ones in a
 *     place they could not get to (PlaceFilter), and jobs from companies the owner blocked; none of these are stored;
 *  2. drop ones already stored (same board id or URL); the same job from another board (Duplicates) only adds its
 *     link;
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

    public const SEEN_DAYS = 45;

    /** @return array{found: int, matched: int, added: int, pages: int|null} */
    public function run(Board $board): array
    {
        $state = JobBoard::for($board->key());
        $state->setStatus(JobBoard::RUNNING, 'Starting', 0);
        try {
            $report = fn (string $step, int $percent) => $state->setStatus(JobBoard::RUNNING, $step, $percent);
            $result = $this->discover($board, $state, $report);
            $state->update([
                'last_run_at' => now(), 'last_found' => $result['found'], 'last_matched' => $result['matched'],
                'last_added' => $result['added'], 'last_pages' => $result['pages'], 'last_error' => null,
            ]);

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
     * @return array{found: int, matched: int, added: int, pages: int|null}
     */
    private function discover(Board $board, JobBoard $state, Closure $report): array
    {
        $profile = Profile::current();
        $mustHave = $profile->must_have_keywords ?? [];
        if ($mustHave === []) {
            throw new RuntimeException('Add must-have keywords to your job profile first; without them every posting would be kept.');
        }

        $seen = $this->seenIds($board, $state, $profile);
        $progress = fn (string $step, float $fraction) => $report($step, (int) round($fraction * 70));
        $pages = null;
        if ($board instanceof PagedBoard) {
            $read = $board->fetchPages(fn (string $id) => isset($seen[$id]), $progress);
            ['postings' => $postings, 'pages' => $pages] = $read;
        } else {
            $postings = $board->fetch($mustHave, $progress);
        }
        $fresh = array_values(array_filter($postings, fn (FoundPosting $p) => ! isset($seen[$p->externalId])));
        $countries = $profile->remoteCountries();
        $this->collectLeads($board, $fresh, $countries);
        $report('Looking for your keywords in '.count($fresh).' new postings', 72);
        $matched = array_values(array_filter(
            $fresh,
            fn (FoundPosting $p) => Keywords::mentionsAny($p->searchText(), $mustHave),
        ));
        $keywordMatches = count($matched);
        // Not stored at all: a deep search finds hundreds of these. A later profile change finds them on the next run.
        $matched = array_values(array_filter(
            $matched,
            fn (FoundPosting $p) => Countries::allows($p->allowedCountries ?? [], $countries) !== false,
        ));
        // Also not stored: a hybrid or on-site job the owner could not get to (company boards list every office),
        // and any job from a company the owner blocked.
        $blocked = Company::blockedNames();
        $matched = array_values(array_filter($matched, fn (FoundPosting $p) => PlaceFilter::keeps($p, $profile)
            && ! Company::isBlockedName($p->company, $blocked)));
        // Jobs named after a keyword first, so passing mentions never take the places of real ones.
        $headline = fn (FoundPosting $p) => $board instanceof KeywordSearch
            || Keywords::mentionsAny($p->headline(), $mustHave);
        usort($matched, fn (FoundPosting $a, FoundPosting $b) => [$headline($b), $b->postedAt->timestamp ?? 0]
            <=> [$headline($a), $a->postedAt->timestamp ?? 0]);

        // Seen and dropped now; a matched posting is seen once it reaches the saving step, so the ones left out by
        // MAX_NEW are tried again next run.
        $eligible = array_map(fn (FoundPosting $p) => $p->externalId, $matched);
        $saved = [];
        $added = 0;
        foreach ($matched as $i => $posting) {
            if ($added >= self::MAX_NEW) {
                break;
            }
            $saved[] = $posting->externalId;
            $report('Saving new jobs: '.count($matched).' match, '.$added.' new so far', 75 + (int) (25 * $i / count($matched)));
            if ($this->store($board, $posting, $profile, ! $headline($posting))) {
                $added++;
            }
        }

        $this->remember($board, $fresh, $eligible, $saved);

        return ['found' => count($postings), 'matched' => $keywordMatches, 'added' => $added, 'pages' => $pages];
    }

    /**
     * External ids of the postings earlier runs saw. Prunes old ones first, and forgets the dropped ones when the
     * profile filters changed since they were judged.
     *
     * @return array<string, true>
     */
    private function seenIds(Board $board, JobBoard $state, Profile $profile): array
    {
        SeenPosting::where('board', $board->key())->where('seen_at', '<', now()->subDays(self::SEEN_DAYS))->delete();
        $hash = self::filtersHash($profile);
        if ($state->seen_filters_hash !== $hash) {
            SeenPosting::where('board', $board->key())->where('kept', false)->delete();
            $state->update(['seen_filters_hash' => $hash]);
        }

        $seen = [];
        foreach (SeenPosting::where('board', $board->key())->get(['external_id']) as $row) {
            $seen[$row->external_id] = true;
        }

        return $seen;
    }

    /** What the cheap filters above read: a posting dropped under other values might be kept now. */
    public static function filtersHash(Profile $profile): string
    {
        return sha1((string) json_encode([
            array_map('mb_strtolower', $profile->must_have_keywords ?? []), $profile->remoteCountries(),
            $profile->work_modes, $profile->relocation_countries, $profile->places, $profile->residence_country,
            array_keys(Company::blockedNames()),
        ]));
    }

    /**
     * @param  list<FoundPosting>  $fresh  postings this run saw first
     * @param  list<string>  $eligible  ids that passed every cheap filter
     * @param  list<string>  $saved  ids that reached the saving step; the other eligible ones wait for the next run
     */
    private function remember(Board $board, array $fresh, array $eligible, array $saved): void
    {
        $saved = array_flip($saved);
        $waiting = array_diff_key(array_flip($eligible), $saved);
        $rows = [];
        foreach ($fresh as $p) {
            if (! isset($waiting[$p->externalId])) {
                $rows[$p->externalId] = [
                    'board' => $board->key(), 'external_id' => $p->externalId,
                    'kept' => isset($saved[$p->externalId]), 'seen_at' => now(),
                ];
            }
        }
        foreach (array_chunk(array_values($rows), 500) as $chunk) {
            SeenPosting::insertOrIgnore($chunk);
        }
    }

    /**
     * Remembers new companies from the fresh postings open to the owner, keyword match or not (CompanyLeads). A
     * failure here never stops the run.
     *
     * @param  list<FoundPosting>  $fresh
     * @param  list<string>  $countries  from Profile::remoteCountries()
     */
    private function collectLeads(Board $board, array $fresh, array $countries): void
    {
        try {
            CompanyLeads::collect($board, array_values(array_filter(
                $fresh,
                fn (FoundPosting $p) => Countries::allows($p->allowedCountries ?? [], $countries) !== false,
            )));
        } catch (Throwable $e) {
            Log::warning($board->name().': could not remember new companies: '.$e->getMessage());
        }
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
        if ($this->recordDuplicate($company, $p, $board)) {
            return false;
        }

        $job = JobPosting::create([
            'source' => $board->key(),
            'external_id' => $p->externalId,
            'url' => $p->url,
            'title' => Str::limit($p->title, 250, ''),
            'company_id' => $company?->id,
            'location_text' => filled($p->location) ? Str::limit($p->location, 250, '') : null,
            'allowed_countries' => $p->allowedCountries,
            'description' => $p->description,
            'description_format' => DescriptionFormat::Markdown,
            'posted_at' => $p->postedAt,
            'skip_reason' => $this->skipReason($p, $company, $profile, $passing),
        ]);
        if ($job->skip_reason === null) {
            Assessments::queue($job, canWait: true);
        }

        return true;
    }

    /** The same job seen on another board recently (see Duplicates): remember the extra link only. */
    private function recordDuplicate(?Company $company, FoundPosting $p, Board $board): bool
    {
        $existing = Duplicates::original($p, $company);
        if ($existing === null) {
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
        if ($company !== null && filled($profile->residence_country)) {
            $fact = CompanyHiringFact::where('company_id', $company->id)
                ->where('country', $profile->residence_country)->latest('learned_at')->first();
            $fresh = $fact !== null
                && ($fact->source === 'user' || $fact->learned_at->gt(now()->subDays(self::FACT_FRESH_DAYS)));
            if ($fresh && ! $fact->can_hire) {
                return SkipReason::CompanyFact;
            }
        }

        return null;
    }
}
