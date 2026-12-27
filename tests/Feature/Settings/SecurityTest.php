<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

it('opens only after the password was asked for again', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/settings/security')->assertRedirect('/user/confirm-password');
    $this->get('/user/confirm-password')->assertInertia(fn (Assert $page) => $page
        ->component('auth/ConfirmPassword')->where('hasPassword', true));
    $this->post('/user/confirm-password', ['password' => 'password'])->assertRedirect('/settings/security');
    $this->get('/settings/security')->assertInertia(fn (Assert $page) => $page
        ->component('settings/Security')
        ->where('canManagePasskeys', true)->where('passkeys', [])
        ->where('canManageTwoFactor', true)->where('twoFactorEnabled', false));
});

it('changes the password only for who knows the old one', function () {
    $user = User::factory()->create();
    $change = fn (string $current) => $this->actingAs($user->refresh())->put('/settings/password', [
        'current_password' => $current, 'password' => 'new-password', 'password_confirmation' => 'new-password',
    ]);

    $change('wrong-password')->assertSessionHasErrors('current_password');
    expect(Hash::check('password', (string) $user->refresh()->password))->toBeTrue();

    $change('password')->assertSessionHasNoErrors();
    expect(Hash::check('new-password', (string) $user->refresh()->password))->toBeTrue();
});
