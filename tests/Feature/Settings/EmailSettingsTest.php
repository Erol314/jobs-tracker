<?php

use App\Mail\Gmail\GmailAuthFailed;
use App\Mail\Gmail\GmailClient;
use App\Models\AppSetting;
use App\Models\MailAccount;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->actingAs(User::factory()->create()));

function withGoogleClient(): void
{
    AppSetting::current()->update(['google_client_id' => 'cid', 'google_client_secret' => 'stored-secret']);
}

it('saves the client ID and keeps the stored secret when the field is blank', function () {
    withGoogleClient();

    $this->put('/settings/email', ['google_client_id' => 'new-cid', 'google_client_secret' => ''])
        ->assertRedirect(route('email-settings.edit'));

    expect(AppSetting::current()->google_client_id)->toBe('new-cid')
        ->and(AppSetting::current()->google_client_secret)->toBe('stored-secret');
});

it('saves a new client secret', function () {
    withGoogleClient();

    $this->put('/settings/email', ['google_client_id' => 'cid', 'google_client_secret' => 'new-secret']);

    expect(AppSetting::current()->google_client_secret)->toBe('new-secret');
});

it('never sends the client secret or tokens to the page', function () {
    withGoogleClient();
    MailAccount::create(['email' => 'marko@example.test', 'refresh_token' => 'rt-secret', 'access_token' => 'at-secret', 'last_error' => 'Gmail access was refused']);

    $response = $this->get('/settings/email')->assertInertia(fn (Assert $page) => $page
        ->component('settings/Email')
        ->where('settings.has_client_secret', true)
        ->where('settings.google_client_id', 'cid')
        ->where('redirectUri', route('gmail.callback'))
        ->where('account.email', 'marko@example.test')
        ->where('account.last_error', 'Gmail access was refused'));

    expect($response->getContent())->not->toContain('stored-secret')->not->toContain('rt-secret')->not->toContain('at-secret');
});

it('asks for the client before connecting', function () {
    $this->get('/gmail/connect')->assertRedirect(route('email-settings.edit'));

    expect(session('gmail_oauth_state'))->toBeNull();
});

it('redirects to Google with a state stored in the session', function () {
    withGoogleClient();

    $location = $this->get('/gmail/connect')->assertRedirect()->headers->get('Location');

    parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);
    expect($location)->toStartWith('https://accounts.google.com/')
        ->and($query['state'])->toBe(session('gmail_oauth_state'))
        ->and(strlen($query['state']))->toBe(40);
});

it('rejects a callback with the wrong state', function () {
    $this->mock(GmailClient::class)->shouldNotReceive('connect');

    $this->withSession(['gmail_oauth_state' => 'a'])->get('/gmail/callback?state=b&code=x')->assertForbidden();
    $this->get('/gmail/callback?state=&code=x')->assertForbidden();

    expect(MailAccount::count())->toBe(0);
});

it('connects on a valid callback', function () {
    $this->mock(GmailClient::class)->shouldReceive('connect')->once()->with('x')
        ->andReturnUsing(fn () => MailAccount::create(['email' => 'marko@example.test', 'refresh_token' => 'rt']));

    $this->withSession(['gmail_oauth_state' => 'st'])->get('/gmail/callback?state=st&code=x')
        ->assertRedirect(route('email-settings.edit'))
        ->assertInertiaFlash('toast.type', 'success');

    expect(MailAccount::sole()->email)->toBe('marko@example.test')->and(session('gmail_oauth_state'))->toBeNull();
});

it('shows Google\'s refusal as an error', function () {
    $this->mock(GmailClient::class)->shouldNotReceive('connect');

    $this->withSession(['gmail_oauth_state' => 'st'])->get('/gmail/callback?state=st&error=access_denied')
        ->assertRedirect(route('email-settings.edit'))
        ->assertInertiaFlash('toast.type', 'error');

    expect(MailAccount::count())->toBe(0);
});

it('shows a failed token exchange as an error', function () {
    $this->mock(GmailClient::class)->shouldReceive('connect')->andThrow(new GmailAuthFailed('Gmail read access was not granted.'));

    $this->withSession(['gmail_oauth_state' => 'st'])->get('/gmail/callback?state=st&code=x')
        ->assertInertiaFlash('toast.message', 'Gmail was not connected: Gmail read access was not granted.');
});

it('disconnects: revokes and deletes the account', function () {
    MailAccount::create(['email' => 'marko@example.test', 'refresh_token' => 'rt']);
    $this->mock(GmailClient::class)->shouldReceive('revoke')->once();

    $this->delete('/gmail')->assertRedirect(route('email-settings.edit'));

    expect(MailAccount::count())->toBe(0);
});
