<?php

use App\Mail\GmailQuery;
use Carbon\CarbonImmutable;

it('builds an OR search of quoted company names after a date', function () {
    $query = GmailQuery::build(collect(['Tailspin Travel', 'Contoso "Logistics"', 'tailspin travel', ' ', 'Fabrikam (Health)']), CarbonImmutable::createFromTimestamp(1766000000));

    expect($query)->toBe('after:1766000000 -in:sent -in:chats -category:promotions -category:social {"Tailspin Travel" "Contoso Logistics" "Fabrikam Health"}');
});

it('returns no query without company names', function () {
    expect(GmailQuery::build(collect(), CarbonImmutable::now()))->toBeNull()
        ->and(GmailQuery::build(collect(['""', '{}']), CarbonImmutable::now()))->toBeNull();
});
