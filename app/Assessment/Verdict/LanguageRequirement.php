<?php

declare(strict_types=1);

namespace App\Assessment\Verdict;

use App\Assessment\LanguageLevel;

/**
 * A spoken language the posting asks for, as Claude read it. The level is a step on the ladder when the posting
 * states or clearly implies one; "fluent" stands for a high level in vague words (fluent, excellent, business level).
 * A verdict from before this shape lists names only: those read as not required, so no rule acts on them.
 */
final readonly class LanguageRequirement
{
    public string $language;

    public ?LanguageLevel $level;

    /** The posting asks for a high level without naming one. */
    public bool $fluent;

    public function __construct(string $language = '', ?string $level = null, public bool $required = true)
    {
        $this->language = mb_ucfirst(mb_substr(trim($language), 0, 50));
        $this->fluent = $level !== null && strcasecmp($level, 'fluent') === 0;
        $this->level = LanguageLevel::fromText($level);
    }

    /** "German C1", "Fluent English", "Dutch" */
    public function label(): string
    {
        return $this->fluent ? "Fluent {$this->language}"
            : implode(' ', array_filter([$this->language, $this->level?->value], is_string(...)));
    }

    /** @return array{language: string, level: string|null, required: bool} */
    public function toArray(): array
    {
        return ['language' => $this->language, 'level' => $this->fluent ? 'fluent' : $this->level?->value,
            'required' => $this->required];
    }
}
