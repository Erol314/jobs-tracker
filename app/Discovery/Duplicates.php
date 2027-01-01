<?php

declare(strict_types=1);

namespace App\Discovery;

use App\Models\Company;
use App\Models\JobPosting;

/**
 * Finds the stored job that a posting from another board is a copy of. Boards name the same job differently: one adds
 * "(remote within Europe)" to the title or cuts it off, one still uses a company's old name after a merger. So a
 * posting is a copy when it has the same company and title, or when the titles are related and the descriptions are
 * mostly the same text, whatever the company. Titles are related when one contains the other, outside brackets, and
 * their brackets agree: "Engineer (German speaker)" and "Engineer (French speaker)" are two jobs with one text.
 */
final class Duplicates
{
    private const WINDOW_DAYS = 30;

    /** Word triples both descriptions share, as a share of the shorter one's. */
    private const MIN_OVERLAP = 0.8;

    /** Shorter descriptions say too little to compare. */
    private const MIN_TRIPLES = 40;

    private const BRACKETS = '/\([^)]*\)|\[[^\]]*\]/u';

    public static function original(FoundPosting $p, ?Company $company): ?JobPosting
    {
        if (self::words($p->title) === '') {
            return null;
        }

        $recent = JobPosting::where('created_at', '>=', now()->subDays(self::WINDOW_DAYS))
            ->orderBy('id')->get(['id', 'title', 'company_id']);
        $related = $recent->filter(fn (JobPosting $job): bool => self::related($p->title, (string) $job->title));

        $same = $related->first(fn (JobPosting $job): bool => $company !== null && $job->company_id === $company->id
            && mb_strtolower(trim((string) $job->title)) === mb_strtolower(trim($p->title)));
        if ($same !== null) {
            return $same->refresh();
        }

        $triples = self::triples($p->description);
        if (count($triples) < self::MIN_TRIPLES) {
            return null;
        }
        foreach ($related as $job) {
            if (self::overlap($triples, self::triples($job->refresh()->description))) {
                return $job;
            }
        }

        return null;
    }

    /** Whether two titles can name one job: one contains the other outside brackets, and their brackets agree. */
    public static function related(string $a, string $b): bool
    {
        [$wordsA, $wordsB] = [self::words($a), self::words($b)];
        [$bracketsA, $bracketsB] = [self::brackets($a), self::brackets($b)];

        return $wordsA !== '' && $wordsB !== '' && (str_contains($wordsA, $wordsB) || str_contains($wordsB, $wordsA))
            && ($bracketsA === [] || $bracketsB === [] || $bracketsA === $bracketsB);
    }

    /** Lowercase words outside brackets. */
    public static function words(string $title): string
    {
        return self::plain((string) preg_replace(self::BRACKETS, ' ', $title));
    }

    /** @return list<string> what the title says in brackets, sorted */
    private static function brackets(string $title): array
    {
        preg_match_all(self::BRACKETS, $title, $m);
        $parts = array_map(self::plain(...), $m[0]);
        sort($parts);

        return $parts;
    }

    private static function plain(string $text): string
    {
        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($text)));
    }

    /** @return array<string, true> every run of three words, so formatting and line breaks don't count */
    private static function triples(string $description): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(strip_tags($description)), -1, PREG_SPLIT_NO_EMPTY);
        $words = $words === false ? [] : $words;
        $triples = [];
        for ($i = 0; $i + 2 < count($words); $i++) {
            $triples[implode(' ', array_slice($words, $i, 3))] = true;
        }

        return $triples;
    }

    /**
     * @param  array<string, true>  $a
     * @param  array<string, true>  $b
     */
    private static function overlap(array $a, array $b): bool
    {
        $shorter = min(count($a), count($b));

        return $shorter >= self::MIN_TRIPLES && count(array_intersect_key($a, $b)) / $shorter >= self::MIN_OVERLAP;
    }
}
