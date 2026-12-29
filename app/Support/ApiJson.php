<?php

declare(strict_types=1);

namespace App\Support;

use CuyZ\Valinor\Mapper\MappingError;
use UnexpectedValueException;

/**
 * Checks an API's JSON answer (Gmail, Claude) against a typed class while reading it, with the same mapper as the job
 * boards (App\Support\LooseJson). Unlike a board posting, which is skipped, an answer that does not fit is an error:
 * the call that asked for it cannot go on.
 */
final class ApiJson
{
    /**
     * @template T of object
     *
     * @param  string  $api  who answered, for the error, e.g. "Gmail"
     * @param  class-string<T>  $class
     * @return T
     *
     * @throws UnexpectedValueException
     */
    #[\NoDiscard]
    public static function map(string $api, string $class, mixed $json): object
    {
        try {
            return LooseJson::mapper()->map($class, $json);
        } catch (MappingError $e) {
            throw new UnexpectedValueException("{$api} answered in an unexpected shape: ".LooseJson::reason($e), 0, $e);
        }
    }
}
