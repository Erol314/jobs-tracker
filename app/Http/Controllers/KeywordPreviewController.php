<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Discovery\Keywords;
use App\Models\JobPosting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What draft keywords would do to the jobs found lately, with Discovery's own matching (title and description):
 * how many still mention a must-have, how many a must-not would skip, how many mention no must-have. Only found jobs
 * count: Discovery stores none it dropped, so a new must-have can add jobs only at the next search.
 */
class KeywordPreviewController extends Controller
{
    public const DAYS = 30;

    public function __invoke(Request $request): JsonResponse
    {
        $list = fn (string $key) => array_values(array_filter(array_map(
            trim(...),
            explode(',', $request->string($key, '', strict: true)->value()),
        ), fn (string $k) => $k !== ''));
        $mustHave = $list('must_have');
        $mustNot = $list('must_not');

        $counts = ['total' => 0, 'kept' => 0, 'must_not' => 0, 'no_must_have' => 0];
        JobPosting::where('source', '!=', 'manual')
            ->where('created_at', '>=', now()->subDays(self::DAYS))
            ->select(['id', 'title', 'description'])
            ->lazyById(200)
            ->each(function (JobPosting $job) use ($mustHave, $mustNot, &$counts) {
                $text = $job->title."\n".$job->description;
                $counts['total']++;
                // In Discovery's order: a posting with no must-have is dropped, then a must-not skips it.
                $outcome = match (true) {
                    ! Keywords::mentionsAny($text, $mustHave) => 'no_must_have',
                    Keywords::mentionsAny($text, $mustNot) => 'must_not',
                    default => 'kept',
                };
                $counts[$outcome]++;
            });

        return response()->json([...$counts, 'days' => self::DAYS]);
    }
}
