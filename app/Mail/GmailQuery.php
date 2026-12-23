<?php

namespace App\Mail;

use App\Enums\Stage;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** The Gmail search for replies: mail received after a date that names one of the companies applied to. */
final class GmailQuery
{
    /** @return list<Stage> stages whose jobs are waiting on, or in talks with, the employer */
    public static function activeStages(): array
    {
        return [Stage::Applied, Stage::InProcess, Stage::Offer];
    }

    /** @param  Collection<int, string>  $companyNames */
    public static function build(Collection $companyNames, CarbonInterface $after): ?string
    {
        $phrases = $companyNames
            ->map(fn (string $name) => trim(preg_replace('/\s+/', ' ', str_replace(['"', '(', ')', '{', '}'], ' ', $name)) ?? ''))
            ->filter(fn (string $name) => $name !== '')
            ->unique(fn (string $name) => mb_strtolower($name))
            ->map(fn (string $name) => '"'.$name.'"')
            ->values();

        if ($phrases->isEmpty()) {
            return null;
        }

        return "after:{$after->getTimestamp()} -in:sent -in:chats -category:promotions -category:social {{$phrases->implode(' ')}}";
    }
}
