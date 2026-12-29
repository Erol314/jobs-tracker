<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('creates the owner', function () {
    $this->artisan('app:create-owner', ['email' => 'me@example.com'])
        ->expectsQuestion('Password', 'secret-pass-1')
        ->expectsQuestion('Confirm password', 'secret-pass-1')
        ->assertExitCode(0);

    $user = User::where('email', 'me@example.com')->first();
    expect($user)->not->toBeNull()
        ->and($user->name)->toBe('Owner')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check('secret-pass-1', $user->password))->toBeTrue();
});

it('refuses a second owner', function () {
    User::factory()->create();

    $this->artisan('app:create-owner', ['email' => 'b@example.com'])
        ->expectsOutputToContain('An owner already exists')
        ->assertExitCode(1);

    expect(User::count())->toBe(1);
});

it('rejects mismatched passwords', function () {
    $this->artisan('app:create-owner', ['email' => 'me@example.com'])
        ->expectsQuestion('Password', 'secret-pass-1')
        ->expectsQuestion('Confirm password', 'other-pass-2')
        ->assertExitCode(1);

    expect(User::count())->toBe(0);
});

it('rejects short passwords', function () {
    $this->artisan('app:create-owner', ['email' => 'me@example.com'])
        ->expectsQuestion('Password', 'short')
        ->expectsQuestion('Confirm password', 'short')
        ->assertExitCode(1);

    expect(User::count())->toBe(0);
});

it('rejects an invalid email', function () {
    $this->artisan('app:create-owner', ['email' => 'not-an-email'])->assertExitCode(1);
    expect(User::count())->toBe(0);
});
