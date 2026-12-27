<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Hash;

const PASSWORD_QUESTION = 'Password (leave it empty to sign in with codes sent by email)';

it('creates the owner in the terminal', function () {
    $this->artisan('app:create-owner', ['email' => 'me@example.com'])
        ->expectsQuestion(PASSWORD_QUESTION, 'secret-pass-1')
        ->expectsQuestion('Confirm password', 'secret-pass-1')
        ->assertExitCode(0);

    $user = User::sole();
    expect($user->only('name', 'email'))->toBe(['name' => 'Owner', 'email' => 'me@example.com'])
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check('secret-pass-1', (string) $user->password))->toBeTrue();
});

it('creates the owner without a password', function () {
    $this->artisan('app:create-owner', ['email' => 'me@example.com'])
        ->expectsQuestion(PASSWORD_QUESTION, '')->assertExitCode(0);

    expect(User::sole()->password)->toBeNull();
});

it('refuses a second owner', function () {
    User::factory()->create();

    $this->artisan('app:create-owner', ['email' => 'b@example.com'])
        ->expectsOutputToContain('An owner already exists')
        ->assertExitCode(1);

    expect(User::count())->toBe(1);
});

it('refuses a password that is short or typed differently', function (string $password, string $again) {
    $this->artisan('app:create-owner', ['email' => 'me@example.com'])
        ->expectsQuestion(PASSWORD_QUESTION, $password)
        ->expectsQuestion('Confirm password', $again)
        ->assertExitCode(1);

    expect(User::count())->toBe(0);
})->with([['secret-pass-1', 'other-pass-2'], ['short', 'short']]);

it('rejects an invalid email', function () {
    $this->artisan('app:create-owner', ['email' => 'not-an-email'])->assertExitCode(1);
    expect(User::count())->toBe(0);
});

it('rolls back the optional password without losing the owner', function () {
    $user = User::factory()->withoutPassword()->create();
    $migration = require database_path('migrations/2026_12_27_100000_make_password_optional.php');

    $migration->down();
    expect($user->fresh()?->password)->not->toBeNull();
    $migration->up();
});
