<?php

declare(strict_types=1);

namespace App\Discovery;

use App\Discovery\Boards\Arbeitnow;
use App\Discovery\Boards\Ashby;
use App\Discovery\Boards\FourDayWeek;
use App\Discovery\Boards\Greenhouse;
use App\Discovery\Boards\HackerNews;
use App\Discovery\Boards\Himalayas;
use App\Discovery\Boards\Jobicy;
use App\Discovery\Boards\Lever;
use App\Discovery\Boards\RemoteOk;
use App\Discovery\Boards\Remotive;
use App\Discovery\Boards\Rippling;
use App\Discovery\Boards\WeWorkRemotely;
use App\Discovery\Boards\Workable;
use InvalidArgumentException;

final class Boards
{
    /** @var list<class-string<Board>> */
    private const CLASSES = [
        Himalayas::class,
        Remotive::class,
        RemoteOk::class,
        Arbeitnow::class,
        FourDayWeek::class,
        Jobicy::class,
        WeWorkRemotely::class,
        HackerNews::class,
        Greenhouse::class,
        Ashby::class,
        Lever::class,
        Workable::class,
        Rippling::class,
    ];

    /** @var list<class-string> boards added by a local extension (see bootstrap/providers.php), checked in all() */
    private static array $extensions = [];

    /**
     * Adds a board after the built-in ones; adding the same class again does nothing.
     *
     * @param  class-string  $class  a Board; local code isn't type-checked in CI, so all() checks it
     */
    public static function extend(string $class): void
    {
        if (! in_array($class, self::$extensions, true)) {
            self::$extensions[] = $class;
        }
    }

    /** Drops the added boards, so each test starts from the built-in ones. */
    public static function forgetExtensions(): void
    {
        self::$extensions = [];
    }

    /** @return array<string, Board> keyed by board key */
    public static function all(): array
    {
        $boards = [];
        foreach ([...self::CLASSES, ...self::$extensions] as $class) {
            // An extension comes from local code that CI never checks: make sure it really is a board.
            $board = app()->make($class);
            if (! $board instanceof Board) {
                throw new InvalidArgumentException("{$class} is not a job board.");
            }
            $boards[$board->key()] = $board;
        }

        return $boards;
    }

    public static function get(string $key): Board
    {
        return self::all()[$key] ?? throw new InvalidArgumentException("Unknown job board '{$key}'.");
    }
}
