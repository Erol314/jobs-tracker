<?php

declare(strict_types=1);

namespace App\Mail\Gmail;

use App\Mail\MailSearch;

/** A MailSearch in Gmail's search syntax. */
final class GmailQuery
{
    public static function build(MailSearch $search): ?string
    {
        $phrases = [];
        foreach ($search->companyNames as $name) {
            $name = trim((string) preg_replace('/\s+/', ' ', str_replace(['"', '(', ')', '{', '}'], ' ', $name)));
            if ($name !== '' && ! isset($phrases[mb_strtolower($name)])) {
                $phrases[mb_strtolower($name)] = '"'.$name.'"';
            }
        }
        if ($phrases === []) {
            return null;
        }

        return "after:{$search->after->getTimestamp()} -in:sent -in:chats -category:promotions -category:social {".implode(' ', $phrases).'}';
    }
}
