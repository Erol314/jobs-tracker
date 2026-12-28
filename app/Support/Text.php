<?php

namespace App\Support;

final class Text
{
    /** The text, or null when it is empty: for optional fields read from boards and pages. */
    public static function orNull(string $text): ?string
    {
        return $text === '' ? null : $text;
    }
}
