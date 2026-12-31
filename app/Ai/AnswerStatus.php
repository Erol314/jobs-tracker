<?php

declare(strict_types=1);

namespace App\Ai;

/** How an answer ended, the same for every provider; each adapter maps its own stop reasons to these. */
enum AnswerStatus: string
{
    case Ok = 'ok';

    /** The model declined: the safety classifier, or the model itself. */
    case Refused = 'refused';

    /** No usable JSON: cut off by the token limit, or not JSON at all. */
    case Empty = 'empty';
}
