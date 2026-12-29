<?php

declare(strict_types=1);

use App\Discovery\AtsLocation;
use App\Discovery\Countries;

it('reads remote, regions and US states', function (string $in, string $workplace, array $countries, array $regions) {
    $r = AtsLocation::parse($in);

    expect($r['workplace'])->toBe($workplace)
        ->and(array_values(array_filter(array_column($r['places'], 'country'), fn ($c) => $c !== null)))
        ->toBe($countries)
        ->and($r['regions'])->toBe($regions);
})->with([
    ['Remote', 'remote', [], []],
    ['Remote - US', 'remote', ['US'], []],
    ['Remote (Europe)', 'remote', [], ['Europe']],
    ['World Wide - Remote', 'remote', [], []],
    ['San Francisco, CA', 'onsite', ['US'], []],
    ['Belgrade, Serbia; Remote, Germany', 'remote', ['RS', 'DE'], []],
    ['Toronto, ON', 'onsite', ['CA'], []],
    ['Washington, D.C. Metro - hybrid/remote', 'remote', ['US'], []],
    ['Hybrid - London, UK', 'hybrid', ['GB'], []],
    ['EMEA', 'onsite', [], ['EMEA']],
    ['Remote - European Union', 'remote', [], ['EU']],
    ['Remote - US Only', 'remote', ['US'], []],
    ['US-based (Remote)', 'remote', ['US'], []],
    ['Remote (Canada only)', 'remote', ['CA'], []],
    ['Remote, EMEA time zones', 'remote', [], ['EMEA']],
]);

it('keeps the city of each place', function () {
    expect(AtsLocation::parse('Novi Sad, Serbia | Berlin')['places'])->toBe([
        ['city' => 'Novi Sad', 'country' => 'RS'],
        ['city' => 'Berlin', 'country' => null],
    ]);
});

it('lists the countries and regions a remote job is limited to', function () {
    expect(AtsLocation::allowedCountries(AtsLocation::parse('Remote - US')))->toBe(['United States'])
        ->and(AtsLocation::allowedCountries(AtsLocation::parse('Remote (Europe); Remote, Germany')))
        ->toBe(['Germany', 'Europe'])
        ->and(AtsLocation::allowedCountries(AtsLocation::parse('Remote')))->toBeNull()
        ->and(AtsLocation::allowedCountries(AtsLocation::parse('Berlin, Germany')))->toBeNull();
});

it('names a country by its code', function () {
    expect(Countries::name('RS'))->toBe('Serbia')
        ->and(Countries::name('us'))->toBe('United States')
        ->and(Countries::name('XX'))->toBeNull();
});
