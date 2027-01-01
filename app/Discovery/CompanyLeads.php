<?php

declare(strict_types=1);

namespace App\Discovery;

use App\Discovery\Boards\CompanyBoard;
use App\Models\AtsCompany;
use App\Models\Company;
use App\Models\CompanyLead;
use Illuminate\Support\Str;

/**
 * Remembers the companies aggregator boards show that no company board list has, so LearnCompanies can look for
 * their own job boards. Only the name, one job title, the board's hints and any job board links in the text are kept.
 */
final class CompanyLeads
{
    /** Legal forms dropped before comparing names, so "TRM Labs Inc." and "trm labs" are one company. */
    private const SUFFIXES = '/\b(inc|ltd|llc|gmbh|ag|bv|sas|corp|co|sa|oy|ab|as|srl|sp z o o)\b/';

    /** A name's comparison key: lowercase letters and digits without legal forms; null when under 3 characters. */
    public static function key(?string $name): ?string
    {
        $words = (string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii((string) $name)));
        $plain = (string) preg_replace(self::SUFFIXES, ' ', $words);
        $key = (string) preg_replace('/[^a-z0-9]/', '', $plain);

        return strlen($key) >= 3 ? Str::limit($key, 100, '') : null;
    }

    /**
     * Stores a lead for each company in $postings that is new: not a lead yet, not on a company board list (by name
     * or token), not blocked. Postings from the company boards themselves are skipped.
     *
     * @param  list<FoundPosting>  $postings
     * @return int leads created
     */
    public static function collect(Board $board, array $postings): int
    {
        if ($board instanceof CompanyBoard || $postings === []) {
            return 0;
        }
        $known = self::knownKeys();
        $blocked = Company::blockedNames();
        $created = 0;
        foreach ($postings as $p) {
            $key = self::key($p->company);
            if ($key === null || isset($known[$key]) || Company::isBlockedName($p->company, $blocked)) {
                continue;
            }
            $known[$key] = true;
            CompanyLead::create([
                'name_key' => $key,
                'name' => Str::limit(trim((string) $p->company), 200, ''),
                'title' => Str::limit($p->title, 250, ''),
                'hints' => $p->companyHints,
                'links' => self::links($p->description),
            ]);
            $created++;
        }

        return $created;
    }

    /**
     * The job board addresses in a text, in the order they appear, as provider and token.
     *
     * @return list<array{provider: string, token: string}>
     */
    public static function links(string $text): array
    {
        preg_match_all('#https?://[^\s<>()\[\]"\']+#i', $text, $m);
        $links = [];
        foreach ($m[0] as $url) {
            $url = rtrim($url, '.,;:!?*_');
            foreach (Boards::all() as $board) {
                $token = $board instanceof CompanyBoard ? $board::tokenFromInput($url) : null;
                $link = ['provider' => $board->key(), 'token' => (string) $token];
                if ($token !== null && ! in_array($link, $links, true)) {
                    $links[] = $link;
                }
            }
        }

        return $links;
    }

    /** @return array<string, true> keys of the existing leads and of every company board row's name and token */
    private static function knownKeys(): array
    {
        $known = [];
        foreach (CompanyLead::query()->get(['name_key']) as $lead) {
            $known[$lead->name_key] = true;
        }
        foreach (AtsCompany::query()->get(['name', 'token']) as $company) {
            foreach ([$company->name, Str::after($company->token, ':')] as $name) {
                $key = self::key($name);
                if ($key !== null) {
                    $known[$key] = true;
                }
            }
        }

        return $known;
    }
}
