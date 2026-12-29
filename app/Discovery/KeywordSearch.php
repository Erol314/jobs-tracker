<?php

declare(strict_types=1);

namespace App\Discovery;

/**
 * A board that searches by the owner's keywords on its side (Himalayas). The other boards return everything they
 * have, so there a keyword only in the description is usually a passing mention ("our clients use PHP, Java…")
 * and the job is filed as auto-skipped instead of being checked; a search board's own ranking already chose it.
 */
interface KeywordSearch extends Board {}
