<?php

namespace App\Assessment;

/**
 * The fit score, computed from the posting's requirements as Claude matched them against the CV, so it is the
 * same rule for every job and can be explained line by line. Claude's own estimate is used only when a posting
 * lists no requirements.
 */
final class FitScore
{
    public const IMPORTANCE = ['must' => 3, 'important' => 2, 'nice' => 1];

    public const MATCH = ['strong' => 1.0, 'partial' => 0.5, 'none' => 0.0];

    public const CATEGORIES = ['skill', 'experience', 'domain', 'language', 'education', 'other'];

    /** Highest score possible with 1, 2, 3+ must-haves the CV does not show. */
    private const MISSING_MUST_CAPS = [1 => 60, 2 => 45, 3 => 30];

    /** Points per business domain the job shares with the CV (SaaS, invoicing...), and their maximum. */
    private const DOMAIN_POINTS = 4;

    private const DOMAIN_MAX = 10;

    private const RED_FLAG_POINTS = 5;

    private const RED_FLAG_MAX = 15;

    /**
     * @param  array<mixed>  $data  an assessment (AssessmentSchema)
     * @return array{score: int, source: string, base: int|null, domain_bonus: int, red_flag_penalty: int, missing_must: int, cap: int|null}
     */
    public static function compute(array $data): array
    {
        $requirements = self::requirements($data['requirements'] ?? null);
        $redFlags = min(self::RED_FLAG_MAX, count((array) ($data['red_flags'] ?? [])) * self::RED_FLAG_POINTS);

        if ($requirements === []) {
            $claude = $data['fit_score'] ?? null;

            $score = self::clamp(is_numeric($claude) ? (int) $claude : 0);

            return ['score' => $score, 'source' => 'claude', 'base' => null,
                'domain_bonus' => 0, 'red_flag_penalty' => 0, 'missing_must' => 0, 'cap' => null];
        }

        $weights = $earned = 0.0;
        $missingMust = 0;
        foreach ($requirements as $r) {
            $w = self::IMPORTANCE[$r['importance']];
            $weights += $w;
            $earned += $w * self::MATCH[$r['match']];
            if ($r['importance'] === 'must' && $r['match'] === 'none') {
                $missingMust++;
            }
        }
        $base = (int) round(100 * $earned / $weights);
        $domains = min(self::DOMAIN_MAX, count((array) ($data['domain_overlap'] ?? [])) * self::DOMAIN_POINTS);
        $cap = $missingMust > 0 ? self::MISSING_MUST_CAPS[min(3, $missingMust)] : null;

        $score = $base + $domains - $redFlags;
        if ($cap !== null) {
            $score = min($score, $cap);
        }

        return ['score' => self::clamp($score), 'source' => 'requirements', 'base' => $base, 'domain_bonus' => $domains,
            'red_flag_penalty' => $redFlags, 'missing_must' => $missingMust, 'cap' => $cap];
    }

    /**
     * The requirements with known values only: unknown importance counts as important, unknown match as none.
     *
     * @return list<array{
     *     text: string,
     *     importance: key-of<self::IMPORTANCE>,
     *     category: string,
     *     match: key-of<self::MATCH>,
     *     evidence: string|null,
     * }>
     */
    public static function requirements(mixed $items): array
    {
        $out = [];
        foreach (is_array($items) ? $items : [] as $r) {
            $text = is_array($r) && is_string($r['text'] ?? null) ? trim($r['text']) : '';
            if ($text === '') {
                continue;
            }
            [$importance, $category, $match] = [$r['importance'] ?? null, $r['category'] ?? null, $r['match'] ?? null];
            $out[] = [
                'text' => mb_substr($text, 0, 300),
                'importance' => is_string($importance) && isset(self::IMPORTANCE[$importance])
                    ? $importance : 'important',
                'category' => in_array($category, self::CATEGORIES, true) ? $category : 'other',
                'match' => is_string($match) && isset(self::MATCH[$match]) ? $match : 'none',
                'evidence' => is_string($r['evidence'] ?? null) && trim($r['evidence']) !== '' ? mb_substr(trim($r['evidence']), 0, 300) : null,
            ];
        }

        return array_slice($out, 0, 40);
    }

    private static function clamp(int $score): int
    {
        return max(0, min(100, $score));
    }
}
