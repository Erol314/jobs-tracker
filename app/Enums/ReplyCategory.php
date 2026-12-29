<?php

declare(strict_types=1);

namespace App\Enums;

enum ReplyCategory: string
{
    case Acknowledgement = 'acknowledgement';
    case Rejection = 'rejection';
    case Interview = 'interview';
    case Assessment = 'assessment';
    case Offer = 'offer';
    case Question = 'question';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Acknowledgement => 'Application received',
            self::Rejection => 'Rejection',
            self::Interview => 'Interview invite',
            self::Assessment => 'Test task',
            self::Offer => 'Offer',
            self::Question => 'Question',
            self::Other => 'Other',
        };
    }
}
