<?php

declare(strict_types=1);

namespace App\Mail;

use Carbon\CarbonInterface;

/** What to look for: mail received after a date that names one of these companies. Each provider translates it. */
final readonly class MailSearch
{
    /** @param  list<string>  $companyNames  trimmed, unique (case-insensitive), not empty */
    public function __construct(public array $companyNames, public CarbonInterface $after) {}

    /** @param  iterable<string|null>  $names */
    public static function make(iterable $names, CarbonInterface $after): self
    {
        $clean = [];
        foreach ($names as $name) {
            $name = self::cleanName((string) $name);
            if ($name !== '' && ! isset($clean[mb_strtolower($name)])) {
                $clean[mb_strtolower($name)] = $name;
            }
        }

        return new self(array_values($clean), $after);
    }

    /**
     * The name as mail is likely to write it: without notes in brackets ("Synmatch AI (recruiter for a client)") and
     * without a trailing legal form ("Tailspin Travel d.o.o."), which emails usually leave out.
     */
    public static function cleanName(string $name): string
    {
        $name = (string) preg_replace('/\([^)]*\)|\[[^\]]*\]/u', ' ', $name);
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        $stripped = (string) preg_replace('/[\s,]+('.self::LEGAL_FORMS.')$/iu', '', $name);

        return $stripped !== '' ? $stripped : $name;
    }

    private const LEGAL_FORMS = 'gmbh|ag|se|ltd\.?|limited|llc|inc\.?|corp\.?|plc|d\.o\.o\.?|doo|s\.r\.l\.?|srl|b\.v\.?|bv|s\.a\.?|sa|oy|ab|aps|a\/s|sp\. z o\.o\.?';

    public function isEmpty(): bool
    {
        return $this->companyNames === [];
    }
}
