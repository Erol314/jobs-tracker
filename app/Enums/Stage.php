<?php

declare(strict_types=1);

namespace App\Enums;

enum Stage: string
{
    case Inbox = 'inbox';
    case ToApply = 'to_apply';
    case Applied = 'applied';
    case Interviewing = 'interviewing';
    case Offer = 'offer';
    case Closed = 'closed';

    /** @return list<Step> the sub-steps a job can be at while in this stage */
    public function steps(): array
    {
        return array_values(array_filter(Step::cases(), fn (Step $s) => $s->stage() === $this));
    }
}
