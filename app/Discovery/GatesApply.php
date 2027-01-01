<?php

declare(strict_types=1);

namespace App\Discovery;

/**
 * A board whose own Apply button refuses anyone without a work permit for one of the countries it lists for the job
 * (FoundPosting::allowedCountries), even when the company's posting is open wider. Its job pages then warn and point
 * to the company's own posting (ApplyBlock).
 */
interface GatesApply {}
