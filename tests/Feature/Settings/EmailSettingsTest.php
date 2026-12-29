<?php

declare(strict_types=1);

use App\Mail\Gmail\GmailClient;
use App\Mail\MailAuthFailed;
use App\Models\AppSetting;
use App\Models\MailAccount;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->actingAs(User::factory()->create()));

function withGoogleClient(): void
{
    AppSetting::current()->update(['google_project_id' => 'jobs-tracker-481302', 'google_client_id' => 'cid', 'google_client_secret' => 'stored-secret']);
}

it('saves the client ID and keeps the stored secret when the field is blank', function () {
    withGoogleClient();

    $this->put('/settings/email', ['google_client_id' => '1234-new.apps.googleusercontent.com', 'google_client_secret' => ''])
        ->assertRedirect(route('email-settings.edit'));

    expect(AppSetting::current()->google_client_id)->toBe('1234-new.apps.googleusercontent.com')
        ->and(AppSetting::current()->google_client_secret)->toBe('stored-secret');
});

it('saves a new client secret', function () {
    withGoogleClient();

    $this->put('/settings/email', ['google_client_id' => '1234-abc.apps.googleusercontent.com', 'google_client_secret' => 'new-secret']);

    expect(AppSetting::current()->google_client_secret)->toBe('new-secret');
});

it('saves the project ID on its own, keeping the client', function () {
    withGoogleClient();

    $this->put('/settings/email', ['google_project_id' => 'jobs-tracker-481302'])->assertSessionHasNoErrors();

    expect(AppSetting::current()->google_project_id)->toBe('jobs-tracker-481302')
        ->and(AppSetting::current()->google_client_id)->toBe('cid')
        ->and(AppSetting::current()->google_client_secret)->toBe('stored-secret');
});

it('refuses a project name or number where the project ID belongs', function (string $value) {
    $this->put('/settings/email', ['google_project_id' => $value])->assertSessionHasErrors('google_project_id');

    expect(AppSetting::current()->google_project_id)->toBeNull();
})->with(['Jobs tracker', '481302718263', 'ab', 'Jobs-Tracker-1']);

it('refuses a client ID that is not a Google client ID', function () {
    $this->put('/settings/email', ['google_client_id' => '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ield'])
        ->assertSessionHasErrors(['google_client_id' => 'A client ID ends with .apps.googleusercontent.com. Copy the whole "Client ID" value.']);

    expect(AppSetting::current()->google_client_id)->toBeNull();
});

it('never sends the client secret or tokens to the page', function () {
    withGoogleClient();
    MailAccount::create(['provider' => 'gmail', 'email' => 'marko@example.test', 'refresh_token' => 'rt-secret', 'access_token' => 'at-secret', 'last_error' => 'Gmail access was refused']);

    $response = $this->get('/settings/email')->assertInertia(fn (Assert $page) => $page
        ->component('settings/Email')
        ->where('settings.has_client_secret', true)
        ->where('settings.google_client_id', 'cid')
        ->where('settings.google_project_id', 'jobs-tracker-481302')
        ->where('account.provider', 'Gmail')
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
        ->andReturnUsing(fn () => MailAccount::create(['provider' => 'gmail', 'email' => 'marko@example.test', 'refresh_token' => 'rt']));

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
    $this->mock(GmailClient::class)->shouldReceive('connect')->andThrow(new MailAuthFailed('Gmail read access was not granted.'));

    $this->withSession(['gmail_oauth_state' => 'st'])->get('/gmail/callback?state=st&code=x')
        ->assertInertiaFlash('toast.message', 'Gmail was not connected: Gmail read access was not granted.');
});

it('disconnects: revokes and deletes the account', function () {
    MailAccount::create(['provider' => 'gmail', 'email' => 'marko@example.test', 'refresh_token' => 'rt']);
    $this->mock(GmailClient::class)->shouldReceive('revoke')->once();

    $this->delete('/mail')->assertRedirect(route('email-settings.edit'));

    expect(MailAccount::count())->toBe(0);
});
