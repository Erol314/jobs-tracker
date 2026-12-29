<?php

declare(strict_types=1);

use App\Mail\Gmail\GmailClient;
use App\Mail\MailAuthFailed;
use App\Mail\MailSearch;
use App\Models\AppSetting;
use App\Models\MailAccount;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

const GMAIL_API = 'https://gmail.googleapis.com/gmail/v1/users/me';

function b64url(string $s): string
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

function aSearch(): MailSearch
{
    return MailSearch::make(['Tailspin Travel'], now()->subDay());
}

/** @param  array<model-property<MailAccount>, mixed>  $attributes */
function connectedAccount(array $attributes = []): MailAccount
{
    return MailAccount::create($attributes + [
        'provider' => 'gmail',
        'email' => 'marko@example.test',
        'refresh_token' => 'rt',
        'access_token' => 'at',
        'access_token_expires_at' => now()->addHour(),
    ]);
}

beforeEach(function () {
    Http::preventStrayRequests();
    AppSetting::current()->update(['google_client_id' => 'cid.apps.googleusercontent.com', 'google_client_secret' => 'secret']);
});

it('builds the consent URL with the read-only scope and offline access', function () {
    parse_str((string) parse_url(app(GmailClient::class)->authUrl('st4te'), PHP_URL_QUERY), $query);

    expect($query)->toMatchArray([
        'client_id' => 'cid.apps.googleusercontent.com',
        'scope' => GmailClient::SCOPE,
        'access_type' => 'offline',
        'prompt' => 'consent',
        'state' => 'st4te',
        'response_type' => 'code',
        'redirect_uri' => route('gmail.callback'),
    ]);
});

it('connects, storing the refresh token and the account address', function () {
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'at', 'refresh_token' => 'rt', 'expires_in' => 3599, 'scope' => GmailClient::SCOPE]),
        GMAIL_API.'/profile' => Http::response(['emailAddress' => 'marko@example.test']),
    ]);

    app(GmailClient::class)->connect('the-code');

    $account = MailAccount::sole();
    expect($account->email)->toBe('marko@example.test')
        ->and($account->refresh_token)->toBe('rt')
        ->and($account->access_token_expires_at?->isFuture())->toBeTrue();
    Http::assertSent(fn (Request $r) => $r->url() === 'https://oauth2.googleapis.com/token'
        && $r['code'] === 'the-code' && $r['grant_type'] === 'authorization_code' && $r['client_secret'] === 'secret');
});

it('replaces an earlier account when connecting again', function () {
    connectedAccount(['email' => 'old@example.test']);
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'at', 'refresh_token' => 'rt2', 'scope' => GmailClient::SCOPE]),
        GMAIL_API.'/profile' => Http::response(['emailAddress' => 'marko@example.test']),
    ]);

    app(GmailClient::class)->connect('code');

    expect(MailAccount::sole()->email)->toBe('marko@example.test');
});

it('refuses a grant without the Gmail scope', function () {
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => 'at', 'refresh_token' => 'rt', 'scope' => 'openid'])]);

    expect(fn () => app(GmailClient::class)->connect('code'))->toThrow(MailAuthFailed::class);
    expect(MailAccount::count())->toBe(0);
});

it('refreshes an expired access token and stores it', function () {
    $account = connectedAccount(['access_token_expires_at' => now()->subMinute()]);
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'fresh', 'expires_in' => 3599]),
        GMAIL_API.'/messages*' => Http::response(['messages' => []]),
    ]);

    app(GmailClient::class)->search($account, aSearch(), 10);

    expect($account->fresh()?->access_token)->toBe('fresh');
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'token') && $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'rt');
    Http::assertSent(fn (Request $r) => str_contains($r->url(), '/messages') && $r->hasHeader('Authorization', 'Bearer fresh'));
});

it('throws MailAuthFailed on invalid_grant', function () {
    $account = connectedAccount(['access_token' => null]);
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);

    expect(fn () => app(GmailClient::class)->search($account, aSearch(), 10))->toThrow(MailAuthFailed::class, 'invalid_grant');
});

it('sends the search in Gmail syntax', function () {
    Http::fake([GMAIL_API.'/messages*' => Http::response(['messages' => []])]);

    app(GmailClient::class)->search(connectedAccount(), aSearch(), 10);

    Http::assertSent(fn (Request $r) => str_contains(urldecode($r->url()), '{"Tailspin Travel"}') && str_contains($r->url(), 'maxResults=10'));
});

it('pages through search results up to the maximum', function () {
    Http::fake([GMAIL_API.'/messages*' => Http::sequence()
        ->push(['messages' => [['id' => 'a', 'threadId' => 't'], ['id' => 'b', 'threadId' => 't']], 'nextPageToken' => 'p2'])
        ->push(['messages' => [['id' => 'c', 'threadId' => 't'], ['id' => 'd', 'threadId' => 't']], 'nextPageToken' => 'p3'])]);

    expect(app(GmailClient::class)->search(connectedAccount(), aSearch(), 3))->toBe(['a', 'b', 'c']);
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'pageToken=p2'));
});

it('reads sender, subject, date and a decoded snippet', function () {
    Http::fake([GMAIL_API.'/messages/m1*' => Http::response([
        'id' => 'm1', 'threadId' => 't1', 'snippet' => 'We&#39;d like to talk', 'internalDate' => '1766491200000',
        'payload' => ['headers' => [
            ['name' => 'From', 'value' => '"Tailspin Travel Hiring" <Jobs@tailspin.example>'],
            ['name' => 'Subject', 'value' => 'Next steps'],
        ]],
    ])]);

    $message = app(GmailClient::class)->message(connectedAccount(), 'm1');

    expect($message->fromName)->toBe('Tailspin Travel Hiring')
        ->and($message->fromEmail)->toBe('jobs@tailspin.example')
        ->and($message->subject)->toBe('Next steps')
        ->and($message->snippet)->toBe("We'd like to talk")
        ->and($message->threadId)->toBe('t1')
        ->and($message->receivedAt->timestamp)->toBe(1766491200);
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'metadataHeaders=From&metadataHeaders=Subject'));
});

it('reads a bare sender address', function () {
    Http::fake([GMAIL_API.'/messages/m1*' => Http::response([
        'id' => 'm1', 'threadId' => 't1', 'internalDate' => '0',
        'payload' => ['headers' => [['name' => 'From', 'value' => 'jobs@tailspin.example']]],
    ])]);

    $message = app(GmailClient::class)->message(connectedAccount(), 'm1');

    expect($message->fromName)->toBeNull()->and($message->fromEmail)->toBe('jobs@tailspin.example')->and($message->subject)->toBeNull();
});

it('fails on a message in an unexpected shape instead of storing empty fields', function () {
    Http::fake([GMAIL_API.'/messages/m1*' => Http::response(['id' => 'm1', 'threadId' => ['t1']])]);

    expect(fn () => app(GmailClient::class)->message(connectedAccount(), 'm1'))
        ->toThrow(UnexpectedValueException::class, 'Gmail answered in an unexpected shape: threadId');
});

it('prefers the plain-text part of a multipart body', function () {
    Http::fake([GMAIL_API.'/messages/m1*' => Http::response(['payload' => ['mimeType' => 'multipart/mixed', 'parts' => [
        ['mimeType' => 'multipart/alternative', 'parts' => [
            ['mimeType' => 'text/plain', 'body' => ['data' => b64url("Hi Marko,\n\nWe’d like to invite you.")]],
            ['mimeType' => 'text/html', 'body' => ['data' => b64url('<p>HTML version</p>')]],
        ]],
    ]]])]);

    expect(app(GmailClient::class)->body(connectedAccount(), 'm1'))->toBe("Hi Marko,\nWe’d like to invite you.");
});

it('falls back to stripped HTML and caps the body at 8000 characters', function () {
    $html = '<style>p{color:red}</style><p>Thank&nbsp;you &amp; good luck</p>'.str_repeat('<div>x</div>', 9000);
    Http::fake([GMAIL_API.'/messages/m1*' => Http::response(['payload' => ['mimeType' => 'text/html', 'body' => ['data' => b64url($html)]]])]);

    $body = app(GmailClient::class)->body(connectedAccount(), 'm1');

    expect($body)->toStartWith("Thank you & good luck\nx")
        ->not->toContain('color')->not->toContain('<')
        ->and(mb_strlen($body))->toBe(8000);
});

it('revokes the refresh token and ignores failures', function () {
    Http::fake(['oauth2.googleapis.com/revoke' => Http::response('', 500)]);

    app(GmailClient::class)->revoke(connectedAccount());

    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'revoke') && $r['token'] === 'rt');
});

it('treats a Gmail rate limit as passing, not as refused access', function () {
    Http::fake([GMAIL_API.'/messages*' => Http::response(['error' => ['errors' => [['reason' => 'userRateLimitExceeded']]]], 403)]);

    expect(fn () => app(GmailClient::class)->search(connectedAccount(), aSearch(), 10))->toThrow(RequestException::class);
});

it('treats a missing permission as refused access', function () {
    Http::fake([GMAIL_API.'/messages*' => Http::response(['error' => ['errors' => [['reason' => 'insufficientPermissions']]]], 403)]);

    expect(fn () => app(GmailClient::class)->search(connectedAccount(), aSearch(), 10))->toThrow(MailAuthFailed::class, 'insufficientPermissions');
});

it('treats a Google server error on the token endpoint as passing', function () {
    $account = connectedAccount(['access_token' => null]);
    Http::fake(['oauth2.googleapis.com/token' => Http::response('', 503)]);

    expect(fn () => app(GmailClient::class)->search($account, aSearch(), 10))->toThrow(RequestException::class);
});

it('converts a body in another charset to UTF-8', function () {
    $text = (string) iconv('UTF-8', 'WINDOWS-1250', 'Hvala, gospođo Čolić');
    Http::fake([GMAIL_API.'/messages/m1*' => Http::response(['payload' => [
        'mimeType' => 'text/plain',
        'headers' => [['name' => 'Content-Type', 'value' => 'text/plain; charset="windows-1250"']],
        'body' => ['data' => b64url($text)],
    ]])]);

    expect(app(GmailClient::class)->body(connectedAccount(), 'm1'))->toBe('Hvala, gospođo Čolić');
});

it('keeps the body when the charset is unknown', function () {
    Http::fake([GMAIL_API.'/messages/m1*' => Http::response(['payload' => [
        'mimeType' => 'text/plain',
        'headers' => [['name' => 'Content-Type', 'value' => 'text/plain; charset=x-made-up']],
        'body' => ['data' => b64url('Plain words')],
    ]])]);

    expect(app(GmailClient::class)->body(connectedAccount(), 'm1'))->toBe('Plain words');
});

it('drops invalid bytes from a body that claims UTF-8', function () {
    Http::fake([GMAIL_API.'/messages/m1*' => Http::response(['payload' => ['mimeType' => 'text/plain', 'body' => ['data' => b64url("ok \xC3\x28 end")]]])]);

    $body = app(GmailClient::class)->body(connectedAccount(), 'm1');

    expect(mb_check_encoding($body, 'UTF-8'))->toBeTrue()->and(json_encode($body))->not->toBeFalse();
});
