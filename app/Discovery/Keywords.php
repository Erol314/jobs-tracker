<?php

declare(strict_types=1);

namespace App\Discovery;

final class Keywords
{
    /**
     * Whole-word, case-insensitive: "php" matches "PHP 8" and "php/laravel" but not "phpstorm".
     *
     * @param  array<int, string>  $keywords
     */
    public static function mentionsAny(string $text, array $keywords): bool
    {
        foreach ($keywords as $keyword) {
            $keyword = trim($keyword);
            if ($keyword !== '' && preg_match('/(?<![\pL\pN])'.preg_quote($keyword, '/').'(?![\pL])/iu', $text) === 1) {
                return true;
            }
        }

        return false;
    }
}
