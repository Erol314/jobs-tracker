<?php

declare(strict_types=1);

namespace App\Enums;

enum EventType: string
{
    case StageChanged = 'stage_changed';
    case Note = 'note';
    case CvSent = 'cv_sent';
    case Contact = 'contact';
    case Interview = 'interview';
    case Email = 'email';
    case StepChanged = 'step_changed';
}
