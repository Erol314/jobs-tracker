<?php

declare(strict_types=1);

use App\Discovery\Http;
use Illuminate\Support\Facades\Http as HttpClient;
use Illuminate\Support\Sleep;

beforeEach(fn () => Sleep::fake());

it('asks once more after a server error, a timeout-like failure or a short too-many-requests', function (int $status) {
    HttpClient::fake(['x.test/*' => HttpClient::sequence()->push('', $status)->push(['ok' => true])]);

    expect(Http::client()->get('https://x.test/a')->json('ok'))->toBeTrue();
    HttpClient::assertSentCount(2);
})->with([500, 502, 503, 429]);

it('takes a missing or refused answer as final', function (int $status) {
    HttpClient::fake(['x.test/*' => HttpClient::response('', $status)]);

    expect(Http::client()->get('https://x.test/a')->status())->toBe($status);
    HttpClient::assertSentCount(1);
})->with([404, 401, 403, 410]);
