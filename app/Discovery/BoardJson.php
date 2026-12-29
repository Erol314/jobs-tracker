<?php

declare(strict_types=1);

namespace App\Discovery;

use App\Support\LooseJson;
use UnexpectedValueException;

/**
 * Checks a board's JSON against the classes in App\Discovery\Json while reading it (LooseJson, with Valinor). A
 * board's answer is untrusted: static analysis only sees `mixed` there, so the check happens here, once, and the rest
 * of the code works with typed objects. Boards add fields all the time: keys a class does not declare are ignored.
 *
 * A posting is kept when only optional fields are broken (a constructor parameter with a default, such as tags or the
 * date): those fields are dropped, so they take their default, and the drop is logged. A broken required field (id,
 * title, URL) leaves the posting out.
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
    #[\NoDiscard]
    public static function items(string $board, string $class, mixed $items): array
    {
        if (! is_array($items) || ! array_is_list($items)) {
            throw new UnexpectedValueException("{$board} answered without a list of postings");
        }
        $mapped = [];
        foreach ($items as $i => $item) {
            $object = LooseJson::map($class, $item, "{$board}: posting {$i}");
            if ($object !== null) {
                $mapped[] = $object;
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
    #[\NoDiscard]
    public static function one(string $board, string $class, mixed $json): ?object
    {
        return LooseJson::map($class, $json, "{$board}: answer");
    }
}
