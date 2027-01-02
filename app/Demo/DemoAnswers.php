<?php

declare(strict_types=1);

namespace App\Demo;

use App\Enums\AiAction;
use App\Models\JobPosting;
use Illuminate\Support\Str;

/**
 * What the demo answers in Claude's place: plain rules over the same inputs Claude gets (the posting, the CV, the
 * email), in the shape each task's schema asks for. Good enough to show the app working on a job someone pastes in,
 * and every answer says it was made up.
 */
final class DemoAnswers
{
    private const MANAGES = '/\b(manage|lead) (a|the|our)? ?team\b|\bdirect reports\b/i';

    private const FREELANCE = '/\b(freelance|contract(or)? role|project basis)\b/i';

    public const NOTE = 'Demo: made up by simple rules, not by Claude.';

    /** Technologies the rules look for, and the CV skill category each belongs to. */
    private const TECH = [
        'PHP' => 'backend', 'Laravel' => 'backend', 'Symfony' => 'backend', 'Node.js' => 'backend',
        'Python' => 'backend', 'Go' => 'backend', 'Java' => 'backend', 'Ruby' => 'backend', 'GraphQL' => 'backend',
        'REST' => 'backend', 'Vue' => 'frontend', 'React' => 'frontend', 'TypeScript' => 'frontend',
        'JavaScript' => 'frontend', 'Inertia' => 'frontend', 'MySQL' => 'database', 'PostgreSQL' => 'database',
        'Redis' => 'database', 'Elasticsearch' => 'database', 'Pest' => 'testing', 'PHPUnit' => 'testing',
        'Docker' => 'devops', 'Kubernetes' => 'devops', 'GitHub Actions' => 'devops', 'Terraform' => 'devops',
        'AWS' => 'cloud', 'GCP' => 'cloud', 'Azure' => 'cloud', 'Kafka' => 'other', 'RabbitMQ' => 'other',
    ];

    /** Where the posting lets you work, first rule that matches wins: [pattern, verdict, remote type, regions]. */
    private const PLACES = [
        ['/\b(US|USA|United States|Canada)[- ]only\b|only (in|from) the (US|United States)'
            .'|must (be|live) in the (US|United States)/i',
            'not_eligible', 'remote_regions', ['US']],
        ['/\b(worldwide|anywhere|global(ly)?)\b/i', 'eligible', 'remote_worldwide', []],
        ['/\b(EU|Europe|European|EMEA|CET|Serbia)\b/', 'eligible', 'remote_regions', ['EU']],
        ['/\bhybrid\b/i', 'unclear', 'hybrid', []],
        ['/\b(on-?site|in[- ]office)\b/i', 'unclear', 'onsite', []],
    ];

    /** @return array<string, mixed> */
    public static function for(AiAction $action, string $user, ?JobPosting $job, string $cv): array
    {
        return match ($action) {
            AiAction::Check, AiAction::Recheck => self::assessment($job, $user, $cv),
            AiAction::CoverLetter => self::coverLetter($job, $user, $cv),
            AiAction::CvRead => self::cvDetails($user),
            AiAction::Keywords => self::keywords($cv !== '' ? $cv : $user),
            AiAction::Reply => self::reply($user),
        };
    }

    /** @return list<array{language: string, level: string|null, required: bool}> English always; others when named. */
    private static function languages(string $posting): array
    {
        $named = array_filter(['German', 'French', 'Spanish', 'Dutch', 'Italian', 'Polish', 'Serbian'],
            fn (string $language): bool => str_contains($posting, $language));

        return array_map(fn (string $language): array => [
            'language' => $language,
            'level' => $language === 'English' ? 'C1' : 'B2',
            'required' => $language === 'English' || preg_match("/$language (is )?(required|a must)/i", $posting) === 1,
        ], ['English', ...array_values($named)]);
    }

    /**
     * A range like €60,000–80,000 or USD 90k–120k.
     *
     * @return array{min: int|null, max: int|null, currency: string|null, period: string|null}
     */
    private static function salary(string $posting): array
    {
        $amount = '(\d{2,3})(?:[,.\s]?(\d{3})|(k))';
        $range = "/(€|\\$|£|EUR|USD|GBP)\s?$amount\s*(?:-|–|to)\s*(?:€|\\$|£)?\s?$amount/i";
        if (preg_match($range, $posting, $m) !== 1) {
            return ['min' => null, 'max' => null, 'currency' => null, 'period' => null];
        }
        $number = fn (string $head, string $tail): int => (int) ($head.($tail !== '' ? $tail : '000'));

        return [
            'min' => $number($m[2], $m[3]),
            'max' => $number($m[5], $m[6] ?? ''),
            'currency' => ['€' => 'EUR', '$' => 'USD', '£' => 'GBP'][$m[1]] ?? Str::upper($m[1]),
            'period' => preg_match('/per month|\/month|monthly/i', $posting) === 1 ? 'month' : 'year',
        ];
    }

    /** @return array<string, mixed> */
    private static function assessment(?JobPosting $job, string $user, string $cv): array
    {
        $posting = $job === null ? $user
            : implode("\n", array_filter([$job->title, $job->location_text, $job->description], filled(...)));
        [$verdict, $remote, $regions, $quote] = self::place($posting);
        $asked = array_slice(self::tech($posting), 0, 6);
        $requirements = array_map(fn (string $tech, int $i): array => [
            'text' => $tech,
            'importance' => $i < 2 ? 'must' : ($i < 4 ? 'important' : 'nice'),
            'category' => 'skill',
            'match' => self::names($cv, $tech) ? 'strong' : 'none',
            'evidence' => self::names($cv, $tech) ? self::line($cv, $tech) : null,
        ], $asked, array_keys($asked));
        $met = count(array_filter($requirements, fn (array $r): bool => $r['match'] === 'strong'));

        return [
            'company_name' => $job?->company?->name,
            'job_title' => $job?->title,
            'location_text' => $job?->location_text,
            'eligibility' => [
                'verdict' => $verdict,
                'reason' => self::NOTE.' '.($quote === null
                    ? 'The posting does not say clearly where you can work from.'
                    : 'Read from where the posting says you can work.'),
                'quote' => $quote,
            ],
            'remote_policy' => ['type' => $remote, 'allowed_regions' => $regions],
            'work_location' => ['city' => null, 'country' => null],
            'company_country' => null,
            'timezone_requirement' => ['utc_from' => null, 'utc_to' => null, 'quote' => null],
            'contract_types' => ['unknown'],
            'visa_sponsorship' => 'unknown',
            'relocation' => 'unknown',
            'languages_required' => self::languages($posting),
            'salary' => self::salary($posting),
            'seniority' => preg_match('/\b(senior|lead|principal|junior|mid)\b/i', $posting, $m) === 1
                ? Str::lower($m[1]) : null,
            'manages_people' => preg_match(self::MANAGES, $posting) === 1,
            'employment_type' => match (true) {
                preg_match('/\bpart[- ]time\b/i', $posting) === 1 => 'part_time',
                preg_match('/\b(internship|intern)\b/i', $posting) === 1 => 'internship',
                preg_match(self::FREELANCE, $posting) === 1 => 'freelance_project',
                preg_match('/\bfull[- ]time\b/i', $posting) === 1 => 'full_time',
                default => null,
            },
            'requirements' => $requirements,
            'domain_overlap' => [],
            'red_flags' => [],
            'fit_score' => 60,
            'summary' => self::NOTE.' '.($asked === []
                ? 'The posting names none of the technologies the rules know.'
                : "The CV shows {$met} of the ".count($asked).' technologies the posting names.'),
            'company_fact' => null,
        ];
    }

    /** @return array<string, mixed> */
    private static function coverLetter(?JobPosting $job, string $user, string $cv): array
    {
        $posting = $job === null ? $user : implode("\n", array_filter([$job->title, $job->description], filled(...)));
        $asked = self::tech($posting);
        $shown = array_values(array_filter($asked, fn (string $tech): bool => self::names($cv, $tech)));
        $company = $job?->company->name ?? 'the company';
        $skills = $shown === [] ? 'my experience' : implode(', ', array_slice($shown, 0, 3));

        return [
            'letter' => "Dear {$company} team,\n\n"
                .'I would like to apply for the '.($job->title ?? 'role').' you posted. '
                ."In my recent work I have used {$skills}"
                .", which your posting asks for.\n\n(".self::NOTE.")\n\nKind regards,\nDemo Developer",
            'language' => 'English',
            'claims' => array_map(fn (string $tech): array => ['sentence' => "I have used {$tech}.",
                'cv_evidence' => self::line($cv, $tech)], array_slice($shown, 0, 3)),
            'gaps' => array_values(array_diff($asked, $shown)),
            'posting_asks' => [],
        ];
    }

    /** @return array<string, mixed> */
    private static function cvDetails(string $cv): array
    {
        preg_match('/^\s*([\p{Lu}][\p{L} ]+), ([\p{Lu}][\p{L} ]+)\s*$/mu', $cv, $place);
        preg_match('/(\d+)\+? years/i', $cv, $years);
        preg_match('/^.*\b(senior|lead|junior|mid)\b.*$/im', $cv, $level);
        preg_match('/Languages?:\s*(.+)$/im', $cv, $languages);

        return [
            'residence' => ['city' => $place[1] ?? null, 'country' => $place[2] ?? null],
            'timezone' => null,
            'languages' => array_map(fn (string $l): array => [
                'language' => trim(Str::before($l, '(')),
                'level' => Str::contains($l, '(') ? trim(Str::between($l, '(', ')')) : null,
            ], isset($languages[1]) ? explode(',', $languages[1]) : []),
            'seniority' => isset($level[1]) ? Str::lower($level[1]) : null,
            'years_experience' => isset($years[1]) ? (int) $years[1] : null,
            'target_roles' => [],
            'skills' => array_map(fn (string $tech): array => ['name' => $tech, 'category' => self::TECH[$tech],
                'level' => 'working', 'years' => null, 'evidence' => self::line($cv, $tech)], self::tech($cv)),
            'domains' => [],
            'remote_work' => Str::contains(Str::lower($cv), 'remote') ? 'Has worked remotely.' : null,
            'education' => [],
        ];
    }

    /** @return array<string, mixed> */
    private static function keywords(string $cv): array
    {
        return [
            'must_have' => array_map(fn (string $tech): array => ['keyword' => $tech, 'reason' => 'On the CV. '
                .self::NOTE], array_slice(self::tech($cv), 0, 4)),
            'too_broad' => [['keyword' => 'Developer', 'reason' => 'Almost every posting says it. '.self::NOTE]],
            'must_not' => [],
        ];
    }

    /** @return array<string, mixed> */
    private static function reply(string $email): array
    {
        $rules = [
            'rejection' => '/unfortunately|not (to )?(move|moving) forward|other candidates|not a fit/i',
            'offer' => '/\boffer\b/i',
            'interview' => '/\b(interview|call|chat|meet)\b/i',
            'assessment' => '/\b(assignment|take-home|task|test)\b/i',
            'acknowledgement' => '/received your application|thank(s| you) for (applying|your application)/i',
        ];
        $category = array_find_key($rules, fn (string $pattern): bool => preg_match($pattern, $email) === 1) ?? 'other';

        return ['job_id' => null, 'category' => $category,
            'summary' => self::NOTE." Sorted as {$category} by its words."];
    }

    /** @return array{0: string, 1: string, 2: list<string>, 3: string|null} verdict, remote type, regions, quote */
    private static function place(string $posting): array
    {
        foreach (self::PLACES as [$pattern, $verdict, $remote, $regions]) {
            if (preg_match($pattern, $posting, $m) === 1) {
                return [$verdict, $remote, $regions, self::line($posting, $m[0])];
            }
        }

        return ['likely', 'unknown', [], null];
    }

    /** @return list<key-of<self::TECH>> the known technologies the text names, in the order of the list */
    private static function tech(string $text): array
    {
        return array_values(array_filter(array_keys(self::TECH), fn (string $tech): bool => self::names($text, $tech)));
    }

    private static function names(string $text, string $tech): bool
    {
        // Short names (Go, AWS, REST) only as written, or "go" and "rest" in plain English would count
        $flags = strlen($tech) <= 4 ? '' : 'i';

        return preg_match('/(?<![\w.])'.preg_quote($tech, '/').'(?![\w])/'.$flags, $text) === 1;
    }

    /** The line of the text that holds the words, cut to a quote's length. */
    private static function line(string $text, string $words): string
    {
        $lines = preg_split('/\R/', $text);
        $line = array_find(is_array($lines) ? $lines : [], fn (string $l): bool => Str::contains($l, $words, true));

        return Str::limit(trim($line ?? $words), 160);
    }
}
