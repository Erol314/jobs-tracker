<?php

declare(strict_types=1);

namespace App\Support;

use CuyZ\Valinor\Mapper\MappingError;
use CuyZ\Valinor\Mapper\TreeMapper;
use Illuminate\Support\Facades\Log;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * Reads untrusted JSON (a job board's postings, Claude's assessment) into a typed class with Valinor, and is lenient
 * where the class allows it: a field that is broken but optional (a constructor parameter with a default) is dropped,
 * so it takes its default, and the drop is logged. That holds inside nested objects too: a broken `eligibility.reason`
 * drops only the reason, when the reason is optional. A broken required field leaves the whole value out.
 *
 * Keys are matched in camelCase (`absolute_url` fills `$absoluteUrl`); keys a class does not declare are ignored.
 */
final class LooseJson
{
    /** @var array<class-string, array<string, ReflectionParameter>> each class's constructor parameters by name */
    private static array $parameters = [];

    /**
     * The object, or null when a required field is broken (logged).
     *
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @param  string  $label  who is logged, e.g. "Greenhouse: posting 3"
     * @return T|null
     */
    #[\NoDiscard]
    public static function map(string $class, mixed $source, string $label): ?object
    {
        return self::attempt($class, $source, $label)[0] ?? null;
    }

    /**
     * The items of a list that fit the class, as they were sent but without their broken optional fields; the ones
     * that do not fit are logged and left out. For a list inside a larger answer, so that one broken item does not
     * cost the whole list.
     *
     * @param  class-string  $class
     * @param  string  $label  who is logged; each item's index is added
     * @return list<array<mixed>>
     */
    #[\NoDiscard]
    public static function fittingItems(string $class, mixed $items, string $label): array
    {
        if (! is_array($items) || ! array_is_list($items)) {
            Log::warning("{$label}: not a list, left out");

            return [];
        }
        $kept = [];
        foreach ($items as $i => $item) {
            $source = self::attempt($class, $item, "{$label} {$i}")[1] ?? null;
            if (is_array($source)) {
                $kept[] = $source;
            }
        }

        return $kept;
    }

    /**
     * A key as the classes name it: `absolute_url` becomes `absoluteUrl`. The mapper uses it for every key.
     *
     * @pure
     */
    public static function camel(string $key): string
    {
        return lcfirst(str_replace('_', '', ucwords($key, '_')));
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

    /**
     * The object and the source it was mapped from (without the dropped fields), or null when it does not fit.
     *
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return array{T, mixed}|null
     */
    private static function attempt(string $class, mixed $source, string $label): ?array
    {
        try {
            return [self::mapper()->map($class, $source), $source];
        } catch (MappingError $e) {
            $broken = self::brokenOptionalPaths($class, $source, $e);
            if ($broken === null || ! is_array($source)) {
                Log::warning("{$label} left out: ".self::reason($e));

                return null;
            }
        }
        foreach ($broken as $path) {
            $source = self::without($source, $path);
        }
        try {
            $object = self::mapper()->map($class, $source);
        } catch (MappingError $e2) {
            Log::warning("{$label} left out: ".self::reason($e2));

            return null;
        }
        Log::warning("{$label}: ".implode(', ', array_map(fn (array $p) => implode('.', $p), $broken))
            .' ignored: '.self::reason($e));

        return [$object, $source];
    }

    /**
     * For each broken value, the path to drop: the deepest optional field that holds it. Null when one of them sits
     * only under required fields, or the source is not an object at all.
     *
     * @param  class-string  $class
     * @return list<list<string>>|null
     */
    private static function brokenOptionalPaths(string $class, mixed $source, MappingError $e): ?array
    {
        if (! is_array($source)) {
            return null;
        }
        $paths = [];
        foreach ($e->messages()->errors() as $message) {
            $path = self::optionalPath($class, $source, explode('.', $message->path()));
            if ($path === null) {
                return null;
            }
            $paths[implode('.', $path)] = $path;
        }

        return $paths === [] ? null : array_values($paths);
    }

    /**
     * Where to cut so that the broken value at $segments goes: inside a nested class when its field there is
     * optional, else at this level when this field is optional.
     *
     * @param  class-string  $class
     * @param  array<mixed>  $source
     * @param  list<string>  $segments
     * @return list<string>|null
     */
    private static function optionalPath(string $class, array $source, array $segments): ?array
    {
        [$key, $rest] = [$segments[0] ?? '', array_slice($segments, 1)];
        $parameter = self::parameters($class)[self::camel($key)] ?? null;
        if ($parameter === null || ! array_key_exists($key, $source)) {
            return null;
        }
        $type = $parameter->getType();
        $inner = $source[$key];
        if ($rest !== [] && is_array($inner) && $type instanceof ReflectionNamedType && ! $type->isBuiltin()) {
            /** @var class-string $nested */
            $nested = $type->getName();
            $deeper = self::optionalPath($nested, $inner, $rest);
            if ($deeper !== null) {
                return [$key, ...$deeper];
            }
        }

        return $parameter->isDefaultValueAvailable() ? [$key] : null;
    }

    /**
     * @param  class-string  $class
     * @return array<string, ReflectionParameter>
     */
    private static function parameters(string $class): array
    {
        if (! isset(self::$parameters[$class])) {
            self::$parameters[$class] = [];
            foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
                self::$parameters[$class][$parameter->getName()] = $parameter;
            }
        }

        return self::$parameters[$class];
    }

    /**
     * @param  array<mixed>  $source
     * @param  list<string>  $path
     * @return array<mixed>
     */
    private static function without(array $source, array $path): array
    {
        [$key, $rest] = [$path[0] ?? '', array_slice($path, 1)];
        if ($rest === []) {
            unset($source[$key]);
        } elseif (is_array($source[$key] ?? null)) {
            $source[$key] = self::without($source[$key], $rest);
        }

        return $source;
    }
}
