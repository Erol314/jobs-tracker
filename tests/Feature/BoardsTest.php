<?php

declare(strict_types=1);

use App\Discovery\Board;
use App\Discovery\Boards;

final class ExtraTestBoard implements Board
{
    #[Override]
    public function key(): string
    {
        return 'test-extra';
    }

    #[Override]
    public function name(): string
    {
        return 'Test extra';
    }

    #[Override]
    public function homepage(): string
    {
        return 'https://example.com';
    }

    #[Override]
    public function fetch(array $keywords, ?Closure $progress = null): array
    {
        return [];
    }
}

afterEach(fn () => Boards::forgetExtensions());

it('lists boards added with Boards::extend after the built-in ones', function () {
    $builtIn = count(Boards::all());

    Boards::extend(ExtraTestBoard::class);
    Boards::extend(ExtraTestBoard::class);

    expect(Boards::all())->toHaveCount($builtIn + 1)
        ->and(array_key_last(Boards::all()))->toBe('test-extra')
        ->and(Boards::get('test-extra'))->toBeInstanceOf(ExtraTestBoard::class);
});

it('lists only the built-in boards without extensions', function () {
    expect(Boards::all())->not->toHaveKey('test-extra');
});

it('refuses an extension that is not a job board', function () {
    Boards::extend(stdClass::class);

    Boards::all();
})->throws(InvalidArgumentException::class, 'stdClass is not a job board.');
