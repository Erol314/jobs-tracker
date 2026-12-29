<?php

declare(strict_types=1);

namespace App\Discovery\Boards;

use App\Discovery\Board;
use App\Discovery\BoardJson;
use App\Discovery\FoundPosting;
use App\Discovery\Html;
use App\Discovery\Http;
use App\Discovery\Json\HackerNewsPost;
use App\Discovery\Json\HackerNewsStory;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Hacker News "Ask HN: Who is hiring?": a thread the whoishiring account starts on the first weekday of each month;
 * each top-level comment is one company's post (~200-400 a month, many startups, often remote). Read through the
 * HN Algolia API: one search for the newest thread, one request for the whole thread.
 *
 * Posts are free text. By convention the first line is "Company | Role | Location | REMOTE | ...": the company is
 * the first part, the title the first part that names a role, and the other parts become tags, so a keyword there
 * counts as what the job is about. A first line without separators is not a job post (a remark, a candidate, an
 * "applications closed" edit) and is left out. Where a remote job is open is not parsed: Claude judges it.
 */
class HackerNews implements Board
{
    private const API = 'https://hn.algolia.com/api/v1';

    private const SEPARATOR = '/\s*\|\s*|\s+[–—]\s+/u';

    private const ROLE = '/engineer|developer|programmer|scientist|designer|architect|manager|director|\blead\b|'
        .'head of|\bcto\b|founding|\bstaff\b|intern|researcher|analyst|specialist|consultant|administrator|'
        .'\bsre\b|devops|full[- ]?stack|back[- ]?end|front[- ]?end|roles|positions/i';

    private const NOT_PLACE = '/^(full|part)[- ]?time|^contract|^freelance|^intern|[$€£]|\d\s*k\b/i';

    #[\Override]
    public function key(): string
    {
        return 'hackernews';
    }

    #[\Override]
    public function name(): string
    {
        return 'HN: Who is hiring?';
    }

    #[\Override]
    public function homepage(): string
    {
        return 'https://news.ycombinator.com/submitted?id=whoishiring';
    }

    #[\Override]
    public function fetch(array $keywords, ?Closure $progress = null): array
    {
        $progress?->__invoke('Finding this month’s “Who is hiring?” thread', 0);
        $threads = Http::client()->get(self::API.'/search_by_date', [
            'tags' => 'story,author_whoishiring', 'hitsPerPage' => 10,
        ])->throw()->json('hits');
        $thread = null;
        foreach (BoardJson::items($this->name(), HackerNewsStory::class, $threads) as $t) {
            if (str_starts_with($t->title ?? '', 'Ask HN: Who is hiring?')) {
                $thread = $t;
                break;
            }
        }
        if ($thread === null) {
            throw new RuntimeException('No “Who is hiring?” thread found on Hacker News; try again later.');
        }

        $progress?->__invoke('Reading “'.$thread->title.'”', 0.5);
        $posts = Http::client()->get(self::API.'/items/'.rawurlencode($thread->objectID))->throw()->json('children');

        return array_values(array_filter(array_map(
            $this->posting(...), BoardJson::items($this->name(), HackerNewsPost::class, $posts),
        )));
    }

    private function posting(HackerNewsPost $post): ?FoundPosting
    {
        $text = $post->text ?? '';
        $first = trim(html_entity_decode(strip_tags((string) preg_replace('/<p>.*/s', '', $text)), ENT_QUOTES), " *\n");
        $parts = array_map(trim(...), Str::of($first)->split(self::SEPARATOR)->all());
        $parts = array_values(array_filter($parts, filled(...)));
        if (count($parts) < 2) {
            return null;
        }

        $company = trim((string) preg_replace('/\s*\([^)]*\)\s*$/', '', $parts[0]));
        $company = $company !== '' ? $company : $parts[0];
        $rest = array_slice($parts, 1);
        $title = collect($rest)->first(fn (string $p) => preg_match(self::ROLE, $p) === 1) ?? 'Open roles';
        $others = array_values(array_filter($rest, fn (string $p) => $p !== $title && ! str_contains($p, '://')));
        // What is left once the employment type and pay are out: mostly where, and how (REMOTE, ONSITE).
        $places = array_values(array_filter($others, fn (string $p) => preg_match(self::NOT_PLACE, $p) !== 1));

        return new FoundPosting(
            externalId: (string) $post->id,
            url: 'https://news.ycombinator.com/item?id='.$post->id,
            title: $title,
            company: $company,
            location: $places !== [] ? implode(' · ', $places) : null,
            description: Html::toMarkdown($text),
            postedAt: $post->createdAtI !== null ? CarbonImmutable::createFromTimestamp($post->createdAtI) : null,
            tags: $others,
            workplace: self::workplace($first),
        );
    }

    /**
     * From the first line: remote when remote work is offered at all; null when it does not say.
     *
     * @return 'remote'|'hybrid'|'onsite'|null
     */
    private static function workplace(string $line): ?string
    {
        return match (true) {
            preg_match('/remote/i', $line) === 1 => 'remote',
            preg_match('/hybrid/i', $line) === 1 => 'hybrid',
            preg_match('/on-?site|in[- ]office/i', $line) === 1 => 'onsite',
            default => null,
        };
    }
}
