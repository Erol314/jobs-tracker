<?php

declare(strict_types=1);

use App\Models\JobPosting;
use App\Models\User;

/** @param array{source?: string} $attrs */
function foundJob(string $title, string $description, array $attrs = []): JobPosting
{
    return JobPosting::create($attrs + ['title' => $title, 'description' => $description, 'source' => 'himalayas']);
}

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    foundJob('Senior PHP developer', 'Laravel and Vue.');
    foundJob('Backend engineer', 'Symfony, some WordPress plugins.');
    foundJob('WordPress developer', 'PHP themes.');
    foundJob('Go engineer', 'Kubernetes.');
});

it('counts what draft keywords would keep, skip and drop', function () {
    $this->getJson('/job-profile/keyword-preview?must_have=php,symfony&must_not=wordpress')
        ->assertOk()
        ->assertExactJson(['total' => 4, 'kept' => 1, 'must_not' => 2, 'no_must_have' => 1, 'days' => 30]);
});

it('drops a job without a must-have before looking at must-nots, as Discovery does', function () {
    // The Go job mentions neither list; the WordPress ones have no must-have "laravel".
    $this->getJson('/job-profile/keyword-preview?must_have=laravel&must_not=wordpress')
        ->assertJson(['kept' => 1, 'must_not' => 0, 'no_must_have' => 3]);
});

it('matches whole words, case-insensitively', function () {
    foundJob('PhpStorm plugin author', 'IDE tooling.');

    $this->getJson('/job-profile/keyword-preview?must_have=PHP')
        ->assertJson(['total' => 5, 'kept' => 2, 'no_must_have' => 3]);
});

it('leaves out jobs added by hand and jobs found before the window', function () {
    foundJob('PHP developer', 'Laravel.', ['source' => 'manual']);
    foundJob('PHP developer', 'Laravel.')->forceFill(['created_at' => now()->subDays(31)])->save();

    $this->getJson('/job-profile/keyword-preview?must_have=php')
        ->assertJson(['total' => 4, 'kept' => 2]);
});

it('keeps nothing without must-have keywords', function () {
    $this->getJson('/job-profile/keyword-preview')
        ->assertJson(['total' => 4, 'kept' => 0, 'no_must_have' => 4]);
});

it('is for signed-in users only', function () {
    auth()->logout();

    $this->getJson('/job-profile/keyword-preview?must_have=php')->assertUnauthorized();
});
