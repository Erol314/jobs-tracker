<?php

declare(strict_types=1);

use App\Models\User;

it('has no public registration', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', [
        'name' => 'x', 'email' => 'x@x.io', 'password' => 'secret123', 'password_confirmation' => 'secret123',
    ]);
    expect(User::count())->toBe(0);
});
