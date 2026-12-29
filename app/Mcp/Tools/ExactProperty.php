<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

/** For a tool that publishes one argument's exact JSON schema (nullable unions included), which the builder cannot. */
trait ExactProperty
{
    /**
     * @param  array<string, mixed>  $input  the tool's inputSchema
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private static function withProperty(array $input, string $name, array $schema): array
    {
        $properties = is_array($input['properties'] ?? null) ? $input['properties'] : [];

        return [...$input, 'properties' => [...$properties, $name => $schema]];
    }
}
