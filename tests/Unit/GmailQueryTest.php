<?php

use App\Mail\Gmail\GmailQuery;
use App\Mail\MailSearch;
use Carbon\CarbonImmutable;

it('builds an OR search of quoted company names after a date', function () {
    $query = GmailQuery::build(MailSearch::make(['Tailspin Travel', 'Contoso "Logistics"', 'tailspin travel', ' ', 'Fabrikam (Health)', null], CarbonImmutable::createFromTimestamp(1766000000)));

    expect($query)->toBe('after:1766000000 -in:sent -in:chats -category:promotions -category:social {"Tailspin Travel" "Contoso Logistics" "Fabrikam Health"}');
});

it('returns no query without company names', function () {
    expect(GmailQuery::build(MailSearch::make([], CarbonImmutable::now())))->toBeNull()
        ->and(GmailQuery::build(MailSearch::make(['""', '{}'], CarbonImmutable::now())))->toBeNull()
        ->and(MailSearch::make([' ', null], CarbonImmutable::now())->isEmpty())->toBeTrue();
});
