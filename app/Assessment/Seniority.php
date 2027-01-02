<?php

declare(strict_types=1);

namespace App\Assessment;

/**
 * One ladder for the owner's level and a job's. Lead and staff share a step, and so do principal and architect:
 * companies use those titles too differently for finer steps to mean anything.
 */
enum Seniority: string
{
    case Student = 'student';
    case Junior = 'junior';
    case Mid = 'mid';
    case Senior = 'senior';
    case Lead = 'lead';
    case Principal = 'principal';

    /** Words that put a title on each step, as they appear in postings and in verdicts written as free text. */
    private const WORDS = [
        'student' => 'intern|internship|working student|student|trainee|apprentice|werkstudent',
        'junior' => 'junior|jr|entry|entry[- ]level|graduate',
        'mid' => 'mid|middle|intermediate|regular',
        'senior' => 'senior|sr',
        'lead' => 'lead|staff',
        'principal' => 'principal|architect|distinguished|fellow',
    ];

    public function step(): int
    {
        return match ($this) {
            self::Student => 0,
            self::Junior => 1,
            self::Mid => 2,
            self::Senior => 3,
            self::Lead => 4,
            self::Principal => 5,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Student => 'intern or student',
            self::Junior => 'junior',
            self::Mid => 'mid',
            self::Senior => 'senior',
            self::Lead => 'lead or staff',
            self::Principal => 'principal or architect',
        };
    }

    /**
     * The step a level written as text stands for ("Mid-senior", "Senior / Lead", "Staff engineer"). A mix takes the
     * lower step, so a check never skips a job for the higher word alone. Null when no word names a step.
     */
    public static function fromText(?string $text): ?self
    {
        if (blank($text)) {
            return null;
        }
        $exact = self::tryFrom(mb_strtolower(trim($text)));
        if ($exact !== null) {
            return $exact;
        }
        foreach (self::cases() as $level) {
            if (preg_match('/\b('.self::WORDS[$level->value].')\b/iu', $text) === 1) {
                return $level;
            }
        }

        return null;
    }
}
