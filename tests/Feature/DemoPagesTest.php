<?php

declare(strict_types=1);

use App\Models\CvVersion;
use App\Models\JobPosting;
use Database\Seeders\DemoSeeder;
use Database\Seeders\DemoStates;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;

/*
 * The public demo keeps working as the app changes: on its data, with DEMO_MODE on, every page the width check opens
 * (scripts/widths/pages.json, which lists every page) answers, signed in without a password, with the demo banner's
 * prop, and without reaching the internet.
 */
it('opens every page of the public demo', function () {
    Http::preventStrayRequests();
    $this->seed(DemoSeeder::class);
    DemoStates::apply('showcase');
    config(['app.demo' => true]);

    /** @var array{pages: list<array{url: string}>} $list */
    $list = json_decode((string) file_get_contents(base_path('scripts/widths/pages.json')), true,
        flags: JSON_THROW_ON_ERROR);
    $ids = ['{job}' => JobPosting::query()->value('id'), '{cv}' => CvVersion::query()->value('id')];

    foreach ($list['pages'] as $page) {
        $url = strtr($page['url'], array_map(strval(...), $ids));
        // Where the visitor lands: sign-in pages lead to the board (signed in already), Security to the password check
        $response = $this->followingRedirects()->get($url);
        expect([$url => $response->status()])->toBe([$url => 200]);
        $response->assertInertia(fn (AssertableInertia $p) => $p->where('demo', true));
    }
});
