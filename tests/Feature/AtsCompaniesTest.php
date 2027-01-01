<?php

declare(strict_types=1);

use App\Discovery\AtsCompanies;
use App\Models\AtsCompany;

/** @param  array<model-property<AtsCompany>, mixed>  $extra */
function greenhouseCompany(string $token, string $origin, ?string $fetched, array $extra = []): AtsCompany
{
    return AtsCompany::create([
        'provider' => 'greenhouse', 'token' => $token, 'name' => ucfirst($token), 'origin' => $origin,
        'last_fetched_at' => $fetched, ...$extra,
    ]);
}

it('adds the default list once and keeps the owner\'s choices', function () {
    $list = json_decode((string) file_get_contents(resource_path('data/ats/greenhouse.json')), true);

    expect(AtsCompanies::syncDefaults('greenhouse'))->toBe(count($list))
        ->and(AtsCompany::where('provider', 'greenhouse')->count())->toBe(count($list));

    $off = AtsCompany::where('provider', 'greenhouse')->first();
    $off->update(['enabled' => false]);

    expect(AtsCompanies::syncDefaults('greenhouse'))->toBe(0)
        ->and($off->fresh()->enabled)->toBeFalse()
        ->and(AtsCompany::where('provider', 'ashby')->count())->toBe(0);
});

it('lists user companies first, then learned ones, then the ones read longest ago', function () {
    greenhouseCompany('recent', 'default', '2026-12-25 10:00:00');
    greenhouseCompany('old', 'default', '2026-12-20 10:00:00');
    greenhouseCompany('never', 'default', null);
    greenhouseCompany('mine', 'user', '2026-12-25 12:00:00');
    greenhouseCompany('learned', 'learned', '2026-12-25 11:00:00');
    greenhouseCompany('gone', 'default', null, ['gone_at' => now()]);
    greenhouseCompany('off', 'default', null, ['enabled' => false]);
    AtsCompany::create(['provider' => 'ashby', 'token' => 'other', 'name' => 'Other', 'origin' => 'default']);

    expect(AtsCompany::due('greenhouse')->pluck('token')->all())->toBe(['mine', 'learned', 'never', 'old', 'recent']);
});

it('ships a default list for each provider', function (string $provider) {
    $list = json_decode((string) file_get_contents(resource_path("data/ats/{$provider}.json")), true);

    expect($list)->not->toBeEmpty()
        ->and(array_keys($list[0]))->toBe(['name', 'token']);
})->with(['greenhouse', 'ashby', 'lever']);
