<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

it('signs in with the password, and not with a wrong one', function () {
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
});

it('lets nobody in with a password when the account has none', function (string $password) {
    $user = User::factory()->withoutPassword()->create();

    $this->post('/login', ['email' => $user->email, 'password' => $password])->assertSessionHasErrors();
    $this->assertGuest();
})->with(['', 'password']);

it('stops guessing after five wrong passwords', function () {
    $user = User::factory()->create();
    foreach (range(1, 5) as $try) {
        $this->post('/login', ['email' => $user->email, 'password' => "wrong {$try}"]);
    }

    $this->post('/login', ['email' => strtoupper($user->email), 'password' => 'password'])->assertTooManyRequests();
    $this->assertGuest();
});

it('asks for the second step after the password when two-factor is on', function () {
    $user = User::factory()->withTwoFactor()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect('/two-factor-challenge');
    $this->assertGuest();
    $this->get('/two-factor-challenge')
        ->assertInertia(fn (Assert $page) => $page->component('auth/TwoFactorChallenge'));
});

it('replaces a forgotten password through the link in the email', function () {
    Notification::fake();
    $user = User::factory()->create();

    $this->get('/forgot-password')->assertInertia(fn (Assert $page) => $page->component('auth/ForgotPassword'));
    $this->post('/forgot-password', ['email' => $user->email])->assertSessionHasNoErrors();

    $token = Notification::sent($user, ResetPassword::class)->sole()->token;
    $this->get("/reset-password/{$token}?email={$user->email}")->assertInertia(fn (Assert $page) => $page
        ->component('auth/ResetPassword')->where('email', $user->email)->where('token', $token));
    $this->post('/reset-password', [
        'token' => $token, 'email' => $user->email,
        'password' => 'brand-new-password', 'password_confirmation' => 'brand-new-password',
    ])->assertRedirect('/login');

    $this->post('/login', ['email' => $user->email, 'password' => 'brand-new-password']);
    $this->assertAuthenticatedAs($user);
});

it('asks for a verified address before it shows anything', function () {
    $this->actingAs(User::factory()->unverified()->create());

    $this->get('/board')->assertRedirect('/email/verify');
    $this->get('/email/verify')->assertInertia(fn (Assert $page) => $page->component('auth/VerifyEmail'));
});
