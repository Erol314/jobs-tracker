<?php

declare(strict_types=1);

namespace App\Assessment;

/** One ladder for a spoken language: the CEFR levels, then native. */
enum LanguageLevel: string
{
    case A1 = 'A1';
    case A2 = 'A2';
    case B1 = 'B1';
    case B2 = 'B2';
    case C1 = 'C1';
    case C2 = 'C2';
    case Native = 'native';

    public function step(): int
    {
        return match ($this) {
            self::A1 => 0,
            self::A2 => 1,
            self::B1 => 2,
            self::B2 => 3,
            self::C1 => 4,
            self::C2 => 5,
            self::Native => 6,
        };
    }

    /**
     * The level a text names ("B2", "B2+", "C1/C2", "native", "mother tongue"); a range takes the lower level. Null
     * for words with no clear level ("fluent", "good"), so nothing is decided on a guess.
     */
    public static function fromText(?string $text): ?self
    {
        if (blank($text)) {
            return null;
        }
        if (preg_match('/\b([ABC][12])\b/i', $text, $m) === 1) {
            return self::from(strtoupper($m[1]));
        }

        return preg_match('/\b(native|mother tongue|first language)\b/i', $text) === 1 ? self::Native : null;
    }

    /**
     * A profile entry written as text ("English B2", "Romanian native") as a row. Text it can't read keeps its words
     * as the language, with no level: spoken, level unknown.
     *
     * @return array{language: string, level: string|null}
     */
    public static function row(string $text): array
    {
        $level = self::fromText($text);
        $words = '/\b([ABC][12]\+?|native( speaker)?|mother tongue|first language)(?=\W|$)|[()]/i';
        $language = $level === null ? $text : preg_replace($words, '', $text);

        return ['language' => trim(preg_replace('/\s+/', ' ', $language ?? $text) ?? $text, " \t,-/"),
            'level' => $level?->value];
    }
}
