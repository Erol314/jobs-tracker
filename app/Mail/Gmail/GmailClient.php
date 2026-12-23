<?php

namespace App\Mail\Gmail;

use App\Mail\FoundMessage;
use App\Mail\MailAuthFailed;
use App\Mail\MailProvider;
use App\Mail\MailSearch;
use App\Models\AppSetting;
use App\Models\MailAccount;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/** The Gmail provider: Google's OAuth and the read-only Gmail API. Swapped for a fake or Http::fake() in tests. */
class GmailClient implements MailProvider
{
    public const SCOPE = 'https://www.googleapis.com/auth/gmail.readonly';

    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';

    private const API = 'https://gmail.googleapis.com/gmail/v1/users/me';

    private const BODY_LIMIT = 8000;

    public function key(): string
    {
        return 'gmail';
    }

    public function label(): string
    {
        return 'Gmail';
    }

    public function webUrl(MailAccount $account, string $id): ?string
    {
        return 'https://mail.google.com/mail/?authuser='.rawurlencode($account->email).'#all/'.$id;
    }

    public function redirectUri(): string
    {
        return route('gmail.callback');
    }

    public function authUrl(string $state): string
    {
        return self::AUTH_URL.'?'.http_build_query([
            'client_id' => AppSetting::current()->google_client_id,
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => self::SCOPE,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);
    }

    /**
     * Exchanges the code from Google's redirect and stores the account, replacing any earlier one.
     *
     * @throws MailAuthFailed
     */
    public function connect(string $code): MailAccount
    {
        $settings = AppSetting::current();
        $token = $this->tokenRequest([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'client_id' => $settings->google_client_id,
            'client_secret' => $settings->google_client_secret,
            'redirect_uri' => $this->redirectUri(),
        ]);
        if (blank($token['refresh_token'] ?? null)) {
            throw new MailAuthFailed('Google sent no refresh token.');
        }
        if (! in_array(self::SCOPE, explode(' ', (string) ($token['scope'] ?? '')), true)) {
            throw new MailAuthFailed('Gmail read access was not granted. Tick the Gmail box on Google\'s consent screen.');
        }

        $profile = $this->http()->withToken((string) $token['access_token'])->get(self::API.'/profile');
        if (! $profile->successful() || blank($profile->json('emailAddress'))) {
            throw new MailAuthFailed('Could not read the Gmail address (HTTP '.$profile->status().').');
        }

        MailAccount::query()->delete();

        return MailAccount::create([
            'provider' => $this->key(),
            'email' => $profile->json('emailAddress'),
            'refresh_token' => $token['refresh_token'],
            'access_token' => $token['access_token'],
            'access_token_expires_at' => now()->addSeconds((int) ($token['expires_in'] ?? 3600)),
        ]);
    }

    /**
     * Message IDs matching the search, newest first, at most $max.
     *
     * @return list<string>
     *
     * @throws MailAuthFailed
     * @throws RequestException (rate limits, server errors, a deleted message)
     */
    public function search(MailAccount $account, MailSearch $search, int $max): array
    {
        $query = GmailQuery::build($search);
        if ($query === null) {
            return [];
        }
        $ids = [];
        $pageToken = null;
        do {
            $page = $this->get($account, '/messages', array_filter([
                'q' => $query,
                'maxResults' => min(100, $max - count($ids)),
                'pageToken' => $pageToken,
            ]));
            foreach ((array) $page->json('messages', []) as $message) {
                $ids[] = (string) $message['id'];
            }
            $pageToken = $page->json('nextPageToken');
        } while ($pageToken !== null && count($ids) < $max);

        return array_slice($ids, 0, $max);
    }

    /**
     * @throws MailAuthFailed
     * @throws RequestException (rate limits, server errors, a deleted message)
     */
    public function message(MailAccount $account, string $id): FoundMessage
    {
        // Built by hand: Google wants repeated metadataHeaders=…, not PHP's metadataHeaders[0]=….
        $json = $this->get($account, '/messages/'.rawurlencode($id).'?format=metadata&metadataHeaders=From&metadataHeaders=Subject')->json();

        $headers = [];
        foreach ($json['payload']['headers'] ?? [] as $header) {
            $headers[strtolower($header['name'])] = $header['value'];
        }
        [$fromName, $fromEmail] = self::parseFrom($headers['from'] ?? '');
        $snippet = html_entity_decode((string) ($json['snippet'] ?? ''), ENT_QUOTES | ENT_HTML5);

        return new FoundMessage(
            id: (string) $json['id'],
            threadId: (string) $json['threadId'],
            fromName: $fromName,
            fromEmail: $fromEmail,
            subject: isset($headers['subject']) ? Str::limit($headers['subject'], 250, '…') : null,
            snippet: $snippet === '' ? null : Str::limit($snippet, 497, '…'),
            receivedAt: CarbonImmutable::createFromTimestampMs((int) ($json['internalDate'] ?? 0)),
        );
    }

    /**
     * The message as plain text, for Claude to read once. Never stored.
     *
     * @throws MailAuthFailed
     * @throws RequestException (rate limits, server errors, a deleted message)
     */
    public function body(MailAccount $account, string $id): string
    {
        $payload = (array) $this->get($account, '/messages/'.rawurlencode($id).'?format=full')->json('payload', []);

        $text = self::findPart($payload, 'text/plain');
        if ($text === null) {
            $html = self::findPart($payload, 'text/html') ?? '';
            $html = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html) ?? $html;
            $html = preg_replace('#<(br|/p|/div|/li|/tr|/h\d)\b[^>]*>#i', "\n", $html) ?? $html;
            $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);
        }
        $text = preg_replace(["/[ \t\x{00A0}]+/u", "/\s*\n\s*/"], [' ', "\n"], $text) ?? $text;

        return mb_substr(trim($text), 0, self::BODY_LIMIT);
    }

    public function revoke(MailAccount $account): void
    {
        rescue(fn () => $this->http()->asForm()->post(self::REVOKE_URL, ['token' => $account->refresh_token]), report: false);
    }

    /**
     * @param  array<string, mixed>  $query
     *
     * @throws MailAuthFailed
     * @throws RequestException (rate limits, server errors, a deleted message)
     */
    private function get(MailAccount $account, string $path, array $query = []): Response
    {
        $request = $this->http()->withToken($this->accessToken($account));
        // Guzzle replaces a query string written in the URL with any `query` option, even an empty one.
        $response = $query === [] ? $request->get(self::API.$path) : $request->get(self::API.$path, $query);
        // 401, or a 403 that is not a rate limit (insufficient permissions, Gmail API disabled), needs the owner.
        // Rate limits and server errors are passing: they fail this run, and the next one tries again.
        $reason = (string) $response->json('error.errors.0.reason', '');
        if ($response->status() === 401 || ($response->status() === 403 && ! str_contains(strtolower($reason), 'ratelimit'))) {
            throw new MailAuthFailed('Gmail refused the request (HTTP '.$response->status().($reason === '' ? '' : ", {$reason}").').');
        }

        return $response->throw();
    }

    /**
     * @throws MailAuthFailed
     * @throws RequestException (rate limits, server errors, a deleted message)
     */
    private function accessToken(MailAccount $account): string
    {
        if (filled($account->access_token) && $account->access_token_expires_at?->isAfter(now()->addSeconds(60))) {
            return (string) $account->access_token;
        }

        $settings = AppSetting::current();
        $token = $this->tokenRequest([
            'grant_type' => 'refresh_token',
            'refresh_token' => $account->refresh_token,
            'client_id' => $settings->google_client_id,
            'client_secret' => $settings->google_client_secret,
        ]);
        $account->update([
            'access_token' => $token['access_token'],
            'access_token_expires_at' => now()->addSeconds((int) ($token['expires_in'] ?? 3600)),
        ]);

        return (string) $token['access_token'];
    }

    /**
     * @param  array<string, mixed>  $form
     * @return array<string, mixed>
     *
     * @throws MailAuthFailed
     * @throws RequestException
     */
    private function tokenRequest(array $form): array
    {
        $response = $this->http()->asForm()->post(self::TOKEN_URL, $form);
        // Errors only the owner can fix (revoked or expired grant, wrong client). Anything else is passing.
        if (in_array($response->json('error'), ['invalid_grant', 'invalid_client', 'unauthorized_client'], true)) {
            throw new MailAuthFailed((string) $response->json('error'));
        }
        $response->throw();
        if (blank($response->json('access_token'))) {
            throw new RuntimeException('Google sent no access token.');
        }

        return (array) $response->json();
    }

    private function http(): PendingRequest
    {
        return Http::withUserAgent('jobs-tracker/1.0 (personal job search)')->acceptJson()->timeout(30);
    }

    /** @return array{0: ?string, 1: string} */
    private static function parseFrom(string $from): array
    {
        if (preg_match('/^\s*"?([^"<]*?)"?\s*<([^>]+)>\s*$/', $from, $m)) {
            return [trim($m[1]) === '' ? null : trim($m[1]), strtolower(trim($m[2]))];
        }

        return [null, strtolower(trim($from))];
    }

    /** @param  array<string, mixed>  $part */
    private static function charset(array $part): ?string
    {
        foreach ($part['headers'] ?? [] as $header) {
            if (strcasecmp((string) $header['name'], 'Content-Type') === 0
                && preg_match('/charset\s*=\s*"?([\w.:-]+)/i', (string) $header['value'], $m)) {
                return $m[1];
            }
        }

        return null;
    }

    /** The part's bytes as valid UTF-8, whatever charset it declared; bytes that still do not fit are dropped. */
    private static function toUtf8(string $bytes, ?string $charset): string
    {
        if ($charset !== null && strcasecmp($charset, 'utf-8') !== 0 && strcasecmp($charset, 'us-ascii') !== 0) {
            // iconv, not mbstring: mbstring lacks common mail charsets such as windows-1250. Unknown ones return false.
            $converted = @iconv($charset, 'UTF-8//IGNORE', $bytes);
            if (is_string($converted)) {
                $bytes = $converted;
            }
        }

        return mb_scrub($bytes, 'UTF-8');
    }

    /** @param  array<string, mixed>  $part */
    private static function findPart(array $part, string $mimeType): ?string
    {
        if (($part['mimeType'] ?? null) === $mimeType && isset($part['body']['data'])) {
            $bytes = (string) base64_decode(strtr((string) $part['body']['data'], '-_', '+/'));

            return self::toUtf8($bytes, self::charset($part));
        }
        foreach ($part['parts'] ?? [] as $child) {
            $found = self::findPart((array) $child, $mimeType);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }
}
