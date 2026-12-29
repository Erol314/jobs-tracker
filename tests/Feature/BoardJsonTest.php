<?php

declare(strict_types=1);

use App\Discovery\BoardJson;
use App\Discovery\Json\GreenhouseJob;
use App\Support\LooseJson;

/** @return array<string, mixed> a Greenhouse job with every field right */
function boardJsonJob(array $overrides = []): array
{
    return ['id' => 7, 'absolute_url' => 'https://job-boards.greenhouse.io/acme/jobs/7', 'title' => 'PHP Developer',
        'location' => ['name' => 'Belgrade'], 'departments' => [['name' => 'Engineering']], ...$overrides];
}

it('drops broken optional fields, even nested ones, and keeps the posting', function () {
    $warnings = logWarnings();

    $job = BoardJson::one('Greenhouse', GreenhouseJob::class, boardJsonJob([
        'location' => ['name' => 5], 'departments' => 'Engineering', 'first_published' => false,
    ]));

    expect($job)->toBeInstanceOf(GreenhouseJob::class)
        ->and($job->title)->toBe('PHP Developer')
        ->and($job->location)->toBeNull()
        ->and($job->departments)->toBe([])
        ->and($job->firstPublished)->toBeNull()
        ->and($warnings->getArrayCopy())->toHaveCount(1)
        ->and($warnings[0])->toStartWith('Greenhouse: answer: location, departments, first_published ignored: ');
});

it('leaves the posting out when a required field is broken too', function () {
    $warnings = logWarnings();

    expect(BoardJson::one('Greenhouse', GreenhouseJob::class, boardJsonJob(['departments' => 'x', 'title' => null])))
        ->toBeNull()
        ->and($warnings->getArrayCopy())->toHaveCount(1)
        ->and($warnings[0])->toStartWith('Greenhouse: answer left out: ');
});

it('leaves out a posting that is not an object', function () {
    $warnings = logWarnings();

    expect(BoardJson::items('Greenhouse', GreenhouseJob::class, [boardJsonJob(), 'PHP Developer']))->toHaveCount(1)
        ->and($warnings[0])->toStartWith('Greenhouse: posting 1 left out: ');
});

it('turns board keys into the camelCase the classes use', function (string $key, string $camel) {
    expect(LooseJson::camel($key))->toBe($camel);
})->with([
    ['absolute_url', 'absoluteUrl'],
    ['created_at_i', 'createdAtI'],
    ['jobUrl', 'jobUrl'],
    ['objectID', 'objectID'],
]);
