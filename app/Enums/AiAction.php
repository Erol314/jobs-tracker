<?php

declare(strict_types=1);

namespace App\Enums;

/** What a call to Claude was for: the rows of the usage ledger are summed by it. */
enum AiAction: string
{
    case Check = 'check';
    case Recheck = 'recheck';
    case Reply = 'reply';
    case CoverLetter = 'cover_letter';
    case CvRead = 'cv_read';
    case Keywords = 'keywords';
    case PracticeQuestions = 'practice_questions';
    case PracticeGrade = 'practice_grade';
}
