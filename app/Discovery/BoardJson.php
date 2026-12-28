<?php

namespace App\Discovery;

use CuyZ\Valinor\Mapper\MappingError;
use CuyZ\Valinor\Mapper\TreeMapper;
use Illuminate\Support\Facades\Log;
use ReflectionClass;
use ReflectionParameter;
use UnexpectedValueException;

/**
 * Checks a board's JSON against the classes in App\Discovery\Json while reading it (Valinor). A board's answer is
 * untrusted: static analysis only sees `mixed` there, so the check happens here, once, and the rest of the code works
 * with typed objects. Keys are matched in camelCase (`absolute_url` fills `$absoluteUrl`); keys a class does not
 * declare are ignored, because boards add fields all the time.
 *
 * A posting is kept when only optional fields are broken (a constructor parameter with a default, such as tags or the
 * date): those fields are dropped, so they take their default, and the drop is logged. A broken required field (id,
 * title, URL) leaves the posting out.
 */
final class BoardJson
{
    /** @var array<class-string, list<string>> each class's optional constructor parameters */
    private static array $optional = [];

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
            $object = self::map($class, $item, "{$board}: posting {$i}");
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
    public static function one(string $board, string $class, mixed $json): ?object
    {
        return self::map($class, $json, "{$board}: answer");
    }

    /**
     * A board's key as the classes name it: `absolute_url` becomes `absoluteUrl`. The mapper uses it for every key.
     *
     * @pure
     */
    public static function camel(string $key): string
    {
        return lcfirst(str_replace('_', '', ucwords($key, '_')));
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @param  string  $label  who is logged, e.g. "Greenhouse: posting 3"
     * @return T|null
     */
    private static function map(string $class, mixed $source, string $label): ?object
    {
        try {
            return self::mapper()->map($class, $source);
        } catch (MappingError $e) {
            $broken = self::brokenOptionalKeys($class, $source, $e);
            if ($broken === null || ! is_array($source)) {
                Log::warning("{$label} left out: ".self::reason($e));

                return null;
            }
        }
        try {
            $object = self::mapper()->map($class, array_diff_key($source, array_flip($broken)));
        } catch (MappingError $e) {
            Log::warning("{$label} left out: ".self::reason($e));

            return null;
        }
        Log::warning("{$label}: ".implode(', ', $broken).' ignored: '.self::reason($e));

        return $object;
    }

    /**
     * The source keys of the broken fields when each of them is optional, so dropping them lets the rest map; null
     * when a required field is broken, or the source is not an object at all.
     *
     * @param  class-string  $class
     * @return list<string>|null
     */
    private static function brokenOptionalKeys(string $class, mixed $source, MappingError $e): ?array
    {
        if (! is_array($source)) {
            return null;
        }
        self::$optional[$class] ??= array_values(array_map(
            fn (ReflectionParameter $p) => $p->getName(),
            array_filter(
                (new ReflectionClass($class))->getConstructor()?->getParameters() ?? [],
                fn (ReflectionParameter $p) => $p->isDefaultValueAvailable(),
            ),
        ));
        $broken = [];
        foreach ($e->messages()->errors() as $message) {
            $key = explode('.', $message->path())[0];
            if (! array_key_exists($key, $source) || ! in_array(self::camel($key), self::$optional[$class], true)) {
                return null;
            }
            $broken[] = $key;
        }

        return $broken === [] ? null : array_values(array_unique($broken));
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
