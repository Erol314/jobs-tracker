<?php

declare(strict_types=1);

namespace App\Assessment;

use App\Assessment\Verdict\LanguageRequirement;
use App\Assessment\Verdict\Verdict;
use App\Enums\SkipReason;
use App\Models\Profile;

/**
 * The languages a job requires (as Claude read them) against the owner's, decided by the app so the same rule holds
 * for every job and a profile change re-sorts saved jobs at once:
 * - a required language the owner doesn't speak, or a level two or more steps above theirs: skipped (Language);
 * - one step above, or "fluent" when the owner's level is below C1: kept, noted ("German C1?", "Fluent English?").
 * A language that is only a plus, no level asked, or the owner's level not known decides nothing.
 */
final class LanguageRule
{
    /** @return array{0: SkipReason|null, 1: string|null, 2: list<string>} skip, its reason, notes for the card */
    public static function check(Profile $profile, Verdict $verdict): array
    {
        $own = [];
        foreach ($profile->languages ?? [] as $row) {
            $own[mb_strtolower($row['language'])] = LanguageLevel::fromText($row['level']);
        }
        $notes = [];
        foreach (array_filter($verdict->languagesRequired, fn (LanguageRequirement $l) => $l->required) as $asked) {
            $key = mb_strtolower($asked->language);
            if (! array_key_exists($key, $own)) {
                return [SkipReason::Language, "{$asked->label()} required: not among your languages.", []];
            }
            $mine = $own[$key];
            if ($mine === null) {
                continue;
            }
            if ($asked->fluent && $mine->step() < LanguageLevel::C1->step()) {
                $notes[] = "{$asked->label()}?";
            }
            $gap = $asked->level === null ? 0 : $asked->level->step() - $mine->step();
            if ($gap >= 2) {
                return [SkipReason::Language, "{$asked->label()} required, your {$asked->language} is "
                    ."{$mine->value}.", []];
            }
            if ($gap === 1) {
                $notes[] = "{$asked->label()}?";
            }
        }

        return [null, null, $notes];
    }
}
