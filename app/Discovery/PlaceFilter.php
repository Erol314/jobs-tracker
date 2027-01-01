<?php

declare(strict_types=1);

namespace App\Discovery;

use App\Location\LocationRules;
use App\Location\Zone;
use App\Models\Profile;

/**
 * Drops, before anything is stored, a hybrid or on-site posting whose place clearly does not fit the owner, by the
 * same location table LocationCheck applies after Claude's check (LocationRules): the posting's work mode must be
 * ticked for the zone of one of its places. A place whose zone can't be told keeps the posting. Postings that do not
 * say how they are worked (workplace null) and remote ones are always kept: remote limits are handled by
 * allowedCountries, and Claude judges the rest.
 */
final class PlaceFilter
{
    public static function keeps(FoundPosting $p, Profile $profile): bool
    {
        if ($p->workplace === null || $p->workplace === 'remote') {
            return true;
        }
        $rules = LocationRules::of($profile);
        if (! $rules->wants($p->workplace)) {
            return false;
        }
        if ($p->places === []) {
            return true;
        }
        foreach ($p->places as $place) {
            $zone = Zone::ofPlace($place['city'], $place['country'], $profile)['zone'];
            if ($zone === null || $rules->allows($zone, $p->workplace)) {
                return true;
            }
        }

        return false;
    }
}
