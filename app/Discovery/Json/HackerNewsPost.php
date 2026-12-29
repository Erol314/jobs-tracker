<?php

declare(strict_types=1);

namespace App\Discovery\Json;

/**
 * A top-level comment of a story, read from hn.algolia.com/api/v1/items/{id}: one job post. A deleted one has no
 * text.
 */
final readonly class HackerNewsPost
{
    public function __construct(
        public int $id,
        public ?string $text = null,
        public ?int $createdAtI = null,
    ) {}
}
