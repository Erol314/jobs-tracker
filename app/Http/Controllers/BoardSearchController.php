<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Board search in the full-text index (job_search): the board jobs whose title, company, location or description
 * contain every term of ?q=, with a piece of the description around the match. The board filters the rest itself.
 */
class BoardSearchController extends Controller
{
    /** The trigram index cannot find shorter terms. */
    public const MIN_LENGTH = 3;

    public function __invoke(Request $request): JsonResponse
    {
        // Terms are separated by spaces; "quoted words" are one term.
        $terms = array_filter(
            array_map(
                fn (?string $t) => trim((string) $t),
                str_getcsv($request->string('q', '', strict: true)->value(), ' ', '"', ''),
            ),
            fn (string $t) => mb_strlen($t) >= self::MIN_LENGTH,
        );
        if ($terms === []) {
            return response()->json(['matches' => []]);
        }

        $match = implode(' AND ', array_map(fn (string $t) => '"'.str_replace('"', '""', $t).'"', $terms));
        $rows = DB::table('job_search')
            ->join('job_postings', 'job_postings.id', '=', 'job_search.rowid')
            ->whereRaw('job_search MATCH ?', [$match])
            ->whereNull('job_postings.skip_reason')
            ->selectRaw("job_postings.id, snippet(job_search, 3, '', '', '…', 64) AS snippet")
            ->get();

        return response()->json(['matches' => $rows->map(fn (object $r) => [
            'id' => is_numeric($r->id) ? (int) $r->id : 0,
            // Markdown marks and line breaks do not belong in a one-line preview.
            'snippet' => is_string($r->snippet)
                ? trim((string) preg_replace(['/[*#`]+/', '/\s+/'], ['', ' '], $r->snippet)) : '',
        ])]);
    }
}
