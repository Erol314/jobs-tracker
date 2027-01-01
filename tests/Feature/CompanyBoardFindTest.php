<?php

declare(strict_types=1);

use App\Discovery\Boards\Greenhouse;
use App\Discovery\Boards\Rippling;
use App\Discovery\FoundPosting;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * A Greenhouse board listing these titles, ids from 1, and each job in full at its own address.
 *
 * @param  array<int, string>|int  $titles  or the status the board answers with
 */
function findOnGreenhouse(array|int $titles): void
{
    Http::fake(function (Request $request) use ($titles) {
        if (is_int($titles)) {
            return Http::response([], $titles);
        }
        $jobs = array_map(fn (string $title, int $i) => [
            'id' => $i + 1, 'absolute_url' => 'https://job-boards.greenhouse.io/acme/jobs/'.($i + 1), 'title' => $title,
            'location' => ['name' => 'Remote'], 'content' => '&lt;p&gt;We use PHP.&lt;/p&gt;',
            'first_published' => '2026-12-20T10:00:00-05:00', 'updated_at' => '2026-12-22T10:00:00-05:00',
        ], $titles, array_keys($titles));
        $id = (int) basename((string) parse_url($request->url(), PHP_URL_PATH));

        return Http::response($id > 0 ? ($jobs[$id - 1] ?? []) : ['jobs' => $jobs]);
    });
}

it('finds the job by title on a Greenhouse board', function () {
    findOnGreenhouse(['Backend Engineer', 'Security Engineer']);

    $p = (new Greenhouse)->find('acme', 'Security Engineer');

    expect($p)->toBeInstanceOf(FoundPosting::class)
        ->and($p instanceof FoundPosting ? $p->url : null)->toBe('https://job-boards.greenhouse.io/acme/jobs/2')
        ->and($p instanceof FoundPosting ? $p->location : null)->toBe('Remote');
});

it('matches a title with extra brackets or words', function (string $onBoard, string $asked) {
    findOnGreenhouse([$onBoard]);

    expect((new Greenhouse)->find('acme', $asked))->toBeInstanceOf(FoundPosting::class);
})->with([
    'brackets on the board' => ['Security Engineer (Remote)', 'Security Engineer'],
    'brackets asked' => ['Security Engineer', 'Security Engineer (Remote, EU)'],
    'longer on the board' => ['Senior Security Engineer', 'Security Engineer'],
]);

it('takes the job with the same words over related ones', function () {
    findOnGreenhouse(['Senior Security Engineer', 'Security Engineer']);

    $p = (new Greenhouse)->find('acme', 'Security Engineer');

    expect($p instanceof FoundPosting ? $p->title : null)->toBe('Security Engineer');
});

it('finds nothing when two jobs match, none does, or there is no board', function (array|int $board) {
    findOnGreenhouse($board);

    expect((new Greenhouse)->find('acme', 'Security Engineer'))->toBeNull();
})->with([
    'two related' => [['Senior Security Engineer', 'Lead Security Engineer']],
    'none' => [['Backend Engineer']],
    'empty board' => [[]],
    'no board' => [404],
]);

it('says the host could not be asked when it limits or fails', function (int $status) {
    findOnGreenhouse($status);

    expect((new Greenhouse)->find('acme', 'Security Engineer'))->toBeFalse();
})->with([429, 500]);

it('reads the details of the matching Rippling job only', function () {
    Http::fake(function (Request $request) {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        $item = fn (string $id, string $name) => ['uuid' => $id, 'name' => $name,
            'url' => "https://ats.rippling.com/acme/jobs/{$id}", 'workLocation' => ['id' => 'x', 'label' => 'Remote']];

        return str_ends_with($path, '/board/acme/jobs')
            ? Http::response([$item('r1', 'Product Designer'), $item('r2', 'Security Engineer')])
            : Http::response([
                'uuid' => 'r2', 'name' => 'Security Engineer', 'url' => 'https://ats.rippling.com/acme/jobs/r2',
                'description' => ['role' => '<p>Work from anywhere.</p>'], 'workLocations' => ['Remote'],
                'createdOn' => '2026-12-18T04:00:00.000000-08:00',
            ]);
    });

    $p = (new Rippling)->find('acme', 'Security Engineer');

    expect($p instanceof FoundPosting ? $p->url : null)->toBe('https://ats.rippling.com/acme/jobs/r2')
        ->and($p instanceof FoundPosting ? $p->description : null)->toContain('Work from anywhere');
    Http::assertSentCount(2);
});
