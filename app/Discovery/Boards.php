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
    ];

    /** @return array<string, Board> keyed by board key */
    public static function all(): array
    {
        $boards = [];
        foreach (self::CLASSES as $class) {
            $board = app($class);
            $boards[$board->key()] = $board;
        }

        return $boards;
    }

    public static function get(string $key): Board
    {
        return self::all()[$key] ?? throw new InvalidArgumentException("Unknown job board '{$key}'.");
    }
}
