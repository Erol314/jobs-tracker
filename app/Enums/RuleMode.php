<?php

declare(strict_types=1);

namespace App\Enums;

/** What a stage rule does when it matches. */
enum RuleMode: string
{
    case Off = 'off';
    /** Shows the move; the owner makes it with one click. */
    case Suggest = 'suggest';
    /** Makes the move, logs it on the timeline and offers Undo. */
    case Auto = 'auto';
    /** For a rule that only shows a reminder. */
    case On = 'on';
}
