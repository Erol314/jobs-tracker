<?php

namespace App\Discovery;

use CuyZ\Valinor\Mapper\MappingError;
use CuyZ\Valinor\Mapper\TreeMapper;
use Illuminate\Support\Facades\Log;
use UnexpectedValueException;

/**
 * Checks a board's JSON against the classes in App\Discovery\Json while reading it (Valinor). A board's answer is
 * untrusted: static analysis only sees `mixed` there, so the check happens here, once, and the rest of the code works
 * with typed objects. Keys are matched in camelCase (`absolute_url` fills `$absoluteUrl`); keys a class does not
 * declare are ignored, because boards add fields all the time.
 */
final class BoardJson
{
    /**
     * Each posting checked on its own: one that does not fit is logged and left out, so one bad posting never stops
     * a whole board. Throws when the list itself is missing or not a list: then the board's answer is broken.
     *
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return list<T>
     *
     * @throws UnexpectedValueException
     */
    public static function items(string $board, string $class, mixed $items): array
    {
        if (! is_array($items) || ! array_is_list($items)) {
            throw new UnexpectedValueException("{$board} answered without a list of postings");
        }
        $mapped = [];
        foreach ($items as $i => $item) {
            try {
                $mapped[] = self::mapper()->map($class, $item);
            } catch (MappingError $e) {
                Log::warning("{$board}: posting {$i} left out: ".self::reason($e));
            }
        }

        return $mapped;
    }

    /**
     * One object, or null when the JSON does not fit (logged).
     *
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return T|null
     */
    public static function one(string $board, string $class, mixed $json): ?object
    {
        try {
            return self::mapper()->map($class, $json);
        } catch (MappingError $e) {
            Log::warning("{$board}: answer left out: ".self::reason($e));

            return null;
        }
    }

    /** The first few problems, each with the path to the value, e.g. "title: Value 123 is not a valid string." */
    public static function reason(MappingError $e): string
    {
        $lines = [];
        foreach ($e->messages()->errors() as $message) {
            $lines[] = ($message->path() !== '*root*' ? $message->path().': ' : '').$message->toString();
            if (count($lines) === 3) {
                break;
            }
        }

        return implode('; ', $lines);
    }

    /** The app's mapper (AppServiceProvider), typed as Valinor's public interface. */
    public static function mapper(): TreeMapper
    {
        return app(TreeMapper::class);
    }
}
