<?php

use App\Auth\CodeMail;
use App\Auth\EmailCode;
use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Mailer\Exception\TransportException;

beforeEach(fn () => Mail::fake());

/** The last code that was sent. */
function sentCode(): string
{
    return Mail::sent(CodeMail::class)->last()->code;
}

/** Another code than the one that was sent. */
function wrongCode(): string
{
    return sentCode() === '000000' ? '000001' : '000000';
}

it('makes the account of the first person, without a password', function () {
    $this->get('/login')->assertInertia(fn (Assert $page) => $page->component('auth/Login')
        ->where('newOwner', 'here')->where('code', null)->where('hasPasskeys', false)->where('hasPassword', false));

    $this->post('/login/code', ['email' => 'Ada.Lovelace@Example.com'])->assertRedirect('/login');
    Mail::assertSent(CodeMail::class, fn (CodeMail $mail) => $mail->hasTo('ada.lovelace@example.com')
        && $mail->hasSubject($mail->code.' is your '.config('app.name').' code'));
    $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('code.email', 'ada.lovelace@example.com'));
    expect(User::count())->toBe(0);

    $this->post('/login/code/check', ['code' => sentCode()])->assertRedirect('/board');
    $user = User::sole();
    $this->assertAuthenticatedAs($user);
    expect($user->only('name', 'email', 'password'))
        ->toBe(['name' => 'Ada Lovelace', 'email' => 'ada.lovelace@example.com', 'password' => null])
        ->and($user->hasVerifiedEmail())->toBeTrue();
});

it('signs the owner in, back to the page they wanted, and keeps them signed in', function () {
    $user = User::factory()->create(['email' => 'Me@Example.com']); // as an older app:create-owner stored it
    $this->get('/replies')->assertRedirect('/login');
    $this->post('/login/code', ['email' => 'me@example.com']);

    $this->post('/login/code/check', ['code' => ' '.substr(sentCode(), 0, 3).' '.substr(sentCode(), 3)])
        ->assertRedirect('/replies')->assertCookie(auth()->guard('web')->getRecallerName());
    $this->assertAuthenticatedAs($user);
    $this->get('/settings/security')->assertOk(); // the code was a confirmation as well
});

it('sends nothing to a stranger and lets nobody else in, but looks the same', function () {
    User::factory()->create();
    $this->post('/login/code', ['email' => 'stranger@example.com'])->assertRedirect('/login')
        ->assertSessionHasNoErrors();
    Mail::assertNothingSent();
    $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('code.email', 'stranger@example.com'));

    $this->post('/login/code/check', ['code' => '123456'])->assertSessionHasErrors('code');
    expect(User::count())->toBe(1);
    $this->assertGuest();
});

it('makes one account when two people ask at the same time', function () {
    $this->post('/login/code', ['email' => 'second@example.com']);
    User::factory()->create();

    $this->post('/login/code/check', ['code' => sentCode()])->assertSessionHasErrors('email');
    expect(User::count())->toBe(1);
    $this->assertGuest();
});

it('does not hand the data of a deleted account to the next visitor', function () {
    AppSetting::current()->update(['claude_api_key' => 'sk-secret']);
    $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('newOwner', 'terminal'));

    $this->post('/login/code', ['email' => 'next@example.com']);
    Mail::assertNothingSent();
});

it('gives up a code after five wrong tries, and every code after thirty', function () {
    $email = User::factory()->create()->email;
    $this->post('/login/code', ['email' => $email]);
    foreach (range(1, 4) as $try) {
        $this->post('/login/code/check', ['code' => wrongCode()])->assertSessionHasErrors('code');
    }
    $right = sentCode();
    $this->post('/login/code/check', ['code' => wrongCode()])->assertSessionHasErrors('email');
    $this->post('/login/code/check', ['code' => $right])->assertSessionHasErrors('email');

    foreach (range(1, 5) as $code) {
        $this->post('/login/code', ['email' => $email]);
        foreach (range(1, 5) as $try) {
            $this->post('/login/code/check', ['code' => wrongCode()]);
        }
    }
    $this->post('/login/code', ['email' => $email]);
    $this->post('/login/code/check', ['code' => sentCode()])->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('takes a code once, for ten minutes, and only the newest', function () {
    $email = User::factory()->create()->email;
    $this->post('/login/code', ['email' => $email]);
    $first = sentCode();
    $this->post('/login/code', ['email' => $email]);
    Mail::assertSentCount(1); // a double click

    $this->travel(EmailCode::RESEND_SECONDS)->seconds();
    $this->post('/login/code', ['email' => $email]);
    Mail::assertSentCount(2);
    if ($first !== sentCode()) {
        $this->post('/login/code/check', ['code' => $first])->assertSessionHasErrors('code');
    }

    $asked = session('email_code');
    $this->post('/login/code/check', ['code' => sentCode()])->assertRedirect('/board');
    $this->post('/logout');
    $this->withSession(['email_code' => $asked])->post('/login/code/check', ['code' => sentCode()]);
    $this->assertGuest();

    $this->flushSession()->travel(EmailCode::RESEND_SECONDS)->seconds();
    $this->post('/login/code', ['email' => $email]);
    $this->travel(EmailCode::MINUTES)->minutes();
    $this->post('/login/code/check', ['code' => sentCode()])->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('stops sending after ten codes in an hour', function () {
    $email = User::factory()->create()->email;
    foreach (range(1, 10) as $n) {
        $this->post('/login/code', ['email' => $email])->assertSessionHasNoErrors();
        $this->travel(EmailCode::RESEND_SECONDS)->seconds();
    }
    $this->post('/login/code', ['email' => $email])->assertSessionHasErrors('email');
    Mail::assertSentCount(10);
});

it('still asks for the second step when two-factor is on', function () {
    $user = User::factory()->withTwoFactor()->create();
    $this->post('/login/code', ['email' => $user->email]);

    $this->post('/login/code/check', ['code' => sentCode()])->assertRedirect(route('two-factor.login'))
        ->assertSessionHas('login.id', $user->id);
    $this->assertGuest();
});

it('says so when the email cannot be sent', function () {
    Exceptions::fake();
    Mail::shouldReceive('to->send')->andThrow(new TransportException('Connection refused'));

    $this->post('/login/code', ['email' => User::factory()->create()->email])
        ->assertSessionHasErrors(['email' => 'The email could not be sent. Check the MAIL_ lines in the .env file.']);
    $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('code', null));
    Exceptions::assertReported(TransportException::class);
});

it('writes the code where the app runs only when there is no mail server', function (string $mailer, bool $shown) {
    config(['mail.default' => $mailer]);
    $log = tempnam(sys_get_temp_dir(), 'log');
    $before = ini_set('error_log', $log);
    try {
        $this->post('/login/code', ['email' => User::factory()->create()->email]);
    } finally {
        ini_set('error_log', (string) $before);
    }

    expect(str_contains((string) file_get_contents($log), sentCode()))->toBe($shown);
    $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('reachesInbox', ! $shown))
        ->assertDontSee(sentCode());
    unlink($log);
})->with([['log', true], ['smtp', false]]);

it('lets an owner without a password confirm with a code, set a password and delete the account', function () {
    $user = User::factory()->withoutPassword()->create();
    $this->actingAs($user)->get('/settings/security')->assertRedirect(route('password.confirm'));
    $new = ['password' => 'new-password', 'password_confirmation' => 'new-password'];
    $this->put('/settings/password', $new)->assertRedirect(route('password.confirm'));
    $this->delete('/settings/profile')->assertRedirect(route('password.confirm'));
    expect($user->fresh()?->password)->toBeNull();

    $this->get('/settings/security')->assertRedirect(route('password.confirm'));
    $this->post('/user/confirm-code')->assertRedirect(route('password.confirm'));
    Mail::assertSent(CodeMail::class, fn (CodeMail $mail) => $mail->hasTo($user->email));
    $this->post('/user/confirm-code/check', ['code' => wrongCode()])->assertSessionHasErrors('code');
    $this->post('/user/confirm-code/check', ['code' => sentCode()])->assertRedirect('/settings/security');

    $this->put('/settings/password', $new)->assertSessionHasNoErrors();
    expect(Hash::check('new-password', (string) $user->fresh()?->password))->toBeTrue();
    $user->fresh()?->forceFill(['password' => null])->save();
    $this->actingAs($user->fresh())->delete('/settings/profile')->assertRedirect('/');
    expect(User::count())->toBe(0);
});

/** A stranger at another IP address asks for codes for the owner's address and guesses each one wrong. */
function strangerGuesses(int $codes): void
{
    foreach (range(1, $codes) as $ip) {
        test()->flushSession()->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$ip}"]);
        test()->post('/login/code', ['email' => 'owner@example.com']);
        foreach (range(1, EmailCode::TRIES) as $try) {
            test()->post('/login/code/check', ['code' => wrongCode()]);
        }
    }
    test()->flushSession()->withServerVariables(['REMOTE_ADDR' => '198.51.100.7']);
}

it('does not let strangers elsewhere lock the owner out', function () {
    $user = User::factory()->create(['email' => 'owner@example.com']);
    strangerGuesses(12); // 60 wrong codes from 12 addresses, 12 codes asked for in the hour

    $this->post('/login/code', ['email' => 'owner@example.com'])->assertSessionHasNoErrors();
    $this->post('/login/code/check', ['code' => sentCode()])->assertRedirect('/board');
    $this->assertAuthenticatedAs($user);
});

it('stops all guessing at an address after a hundred wrong codes in a day', function () {
    User::factory()->create(['email' => 'owner@example.com']);
    strangerGuesses(20); // 100 wrong codes

    $this->post('/login/code', ['email' => 'owner@example.com']);
    $this->post('/login/code/check', ['code' => sentCode()])
        ->assertSessionHasErrors(['email' => 'Too many wrong codes for this address today. Try again tomorrow.']);
    $this->assertGuest();
});

it('sends at most thirty codes an hour to one address, from anywhere', function () {
    User::factory()->create(['email' => 'owner@example.com']);
    foreach (range(1, 30) as $ip) {
        $this->flushSession()->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$ip}"])
            ->post('/login/code', ['email' => 'owner@example.com'])->assertSessionHasNoErrors();
    }
    $this->flushSession()->post('/login/code', ['email' => 'owner@example.com'])->assertSessionHasErrors('email');
    Mail::assertSentCount(30);
});
