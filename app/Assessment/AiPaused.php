<?php

declare(strict_types=1);

namespace App\Assessment;

use RuntimeException;

/** Thrown instead of calling Claude while the owner has paused AI use. The work stays as it is for the resume. */
final class AiPaused extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(AiUse::PAUSED_MESSAGE);
    }
}
