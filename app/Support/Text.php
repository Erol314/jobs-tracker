<?php

declare(strict_types=1);

namespace App\Support;

final class Text
{
    /**
     * __() for a sentence: Laravel types it string|array because a key may name a whole group of lines, which a
     * sentence key never does.
     *
     * @param  array<string, string|int|float>  $replace
     */
    public static function t(string $key, array $replace = []): string
    {
        $line = __($key, $replace);

        return is_string($line) ? $line : $key;
    }

    /** The text, or null when it is empty: for optional fields read from boards and pages. */
    public static function orNull(string $text): ?string
    {
        return $text === '' ? null : $text;
    }
}
