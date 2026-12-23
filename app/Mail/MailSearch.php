<?php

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
            $name = trim((string) preg_replace('/\s+/', ' ', (string) $name));
            if ($name !== '' && ! isset($clean[mb_strtolower($name)])) {
                $clean[mb_strtolower($name)] = $name;
            }
        }

        return new self(array_values($clean), $after);
    }

    public function isEmpty(): bool
    {
        return $this->companyNames === [];
    }
}
