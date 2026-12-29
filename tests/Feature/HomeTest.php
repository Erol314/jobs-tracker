<?php

declare(strict_types=1);

use App\Models\User;

it('sends guests from the home page to the login page', function () {
    $this->get('/')->assertRedirect('/board');
    $this->get('/board')->assertRedirect(route('login'));
});

it('sends a signed-in owner from the home page to the board', function () {
    $this->actingAs(User::factory()->create())->get('/')->assertRedirect('/board');
});
