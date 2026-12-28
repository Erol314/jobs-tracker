<?php

namespace App\Discovery\Json;

/** A story found by hn.algolia.com/api/v1/search_by_date (the monthly "Who is hiring?" threads). */
final readonly class HackerNewsStory
{
    public function __construct(
        public string $objectID,
        public ?string $title = null,
    ) {}
}
