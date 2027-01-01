<?php

declare(strict_types=1);

use App\Discovery\AtsLocation;
use App\Discovery\Board;
use App\Discovery\Discovery;
use App\Discovery\FoundPosting;
use App\Discovery\PlaceFilter;
use App\Location\Cities;
use App\Models\JobPosting;
use App\Models\Profile;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    Profile::current()->update([
        'residence_country' => 'RS', 'relocation_countries' => [], 'target_regions' => [],
        'location_rules' => workModes(['remote', 'onsite']), 'must_have_keywords' => ['php'],
        'places' => [[...Cities::find('Belgrade', 'RS'), 'radius_km' => 100]],
    ]);
});

/** @param  list<array{city: ?string, country: ?string}>  $places */
function sitedAt(?string $workplace, array $places, string $id = '1'): FoundPosting
{
    return new FoundPosting(externalId: $id, url: "https://example.test/{$id}", title: 'PHP Developer', company: 'Acme',
        location: null, description: 'PHP', postedAt: null, workplace: $workplace, places: $places);
}

/** A posting as a company board would build it from its location text. */
function postingAt(string $location, string $id): FoundPosting
{
    $parsed = AtsLocation::parse($location);

    return new FoundPosting(externalId: $id, url: "https://example.test/{$id}", title: 'PHP Developer',
        company: "Acme {$id}", location: $location, description: 'PHP', postedAt: null,
        allowedCountries: AtsLocation::allowedCountries($parsed), workplace: $parsed['workplace'],
        places: $parsed['places']);
}

it('keeps remote, near and unknown places and drops far ones', function () {
    $profile = Profile::current();
    $sf = [['city' => 'San Francisco', 'country' => 'US']];
    $nowhere = fn (?string $country) => [['city' => 'Nowhereville', 'country' => $country]];

    expect(PlaceFilter::keeps(sitedAt('remote', []), $profile))->toBeTrue()
        ->and(PlaceFilter::keeps(sitedAt('onsite', [['city' => 'Novi Sad', 'country' => 'RS']]), $profile))->toBeTrue()
        ->and(PlaceFilter::keeps(sitedAt('onsite', $sf), $profile))->toBeFalse()
        ->and(PlaceFilter::keeps(sitedAt('hybrid', [['city' => 'Belgrade', 'country' => 'RS']]), $profile))->toBeFalse()
        ->and(PlaceFilter::keeps(sitedAt('onsite', $nowhere(null)), $profile))->toBeTrue()
        ->and(PlaceFilter::keeps(sitedAt('onsite', $nowhere('RS')), $profile))->toBeTrue()
        ->and(PlaceFilter::keeps(sitedAt('onsite', []), $profile))->toBeTrue()
        ->and(PlaceFilter::keeps(sitedAt(null, $sf), $profile))->toBeTrue();
});

it('keeps an on-site job in a country the owner would move to', function () {
    $profile = Profile::current();
    $profile->update(['relocation_countries' => ['US']]);

    $sf = [['city' => 'San Francisco', 'country' => 'US']];

    expect(PlaceFilter::keeps(sitedAt('onsite', $sf), $profile))->toBeTrue();
});

it('keeps an on-site job past the commute only where the table ticks on-site', function () {
    $profile = Profile::current();
    $nis = [['city' => 'Niš', 'country' => 'RS']]; // about 200 km from Belgrade

    expect(PlaceFilter::keeps(sitedAt('onsite', $nis), $profile))->toBeFalse();

    $profile->update(['location_rules' => [...workModes(['onsite']), 'country' => ['remote', 'onsite']]]);
    expect(PlaceFilter::keeps(sitedAt('onsite', $nis), $profile->fresh()))->toBeTrue();
});

it('keeps a job when any of its places fits', function () {
    $places = [['city' => 'San Francisco', 'country' => 'US'], ['city' => 'Novi Sad', 'country' => 'RS']];

    expect(PlaceFilter::keeps(sitedAt('onsite', $places), Profile::current()))->toBeTrue();
});

it('does not store postings whose place or remote limit rules the owner out', function () {
    $postings = [postingAt('San Francisco, CA', '1'), postingAt('Remote - US', '2'), postingAt('Remote', '3'),
        postingAt('Remote (Europe)', '4')];
    $board = new class($postings) implements Board
    {
        /** @param  list<FoundPosting>  $postings */
        public function __construct(private array $postings) {}

        #[Override]
        public function key(): string
        {
            return 'fake';
        }

        #[Override]
        public function name(): string
        {
            return 'Fake';
        }

        #[Override]
        public function homepage(): string
        {
            return 'https://example.test';
        }

        #[Override]
        public function fetch(array $keywords, ?Closure $progress = null): array
        {
            return $this->postings;
        }
    };

    $r = app(Discovery::class)->run($board);

    expect($r['added'])->toBe(2)
        ->and(JobPosting::orderBy('external_id')->pluck('location_text')->all())->toBe(['Remote', 'Remote (Europe)']);
});
