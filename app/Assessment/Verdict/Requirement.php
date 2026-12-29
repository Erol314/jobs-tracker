<?php

declare(strict_types=1);

namespace App\Assessment\Verdict;

use App\Assessment\FitScore;

/**
 * One requirement of the posting, as Claude matched it against the CV. Values the score does not know are read as
 * the safe side: an unknown importance counts as important, an unknown match as none.
 */
final readonly class Requirement
{
    public string $text;

    /** @var key-of<FitScore::IMPORTANCE> */
    public string $importance;

    public string $category;

    /** @var key-of<FitScore::MATCH> */
    public string $match;

    public ?string $evidence;

    public function __construct(
        string $text = '',
        string $importance = 'important',
        string $category = 'other',
        string $match = 'none',
        ?string $evidence = null,
    ) {
        $this->text = mb_substr(trim($text), 0, 300);
        $this->importance = isset(FitScore::IMPORTANCE[$importance]) ? $importance : 'important';
        $this->category = in_array($category, FitScore::CATEGORIES, true) ? $category : 'other';
        $this->match = isset(FitScore::MATCH[$match]) ? $match : 'none';
        $evidence = $evidence === null ? '' : trim($evidence);
        $this->evidence = $evidence === '' ? null : mb_substr($evidence, 0, 300);
    }

    /** @return array{text: string, importance: string, category: string, match: string, evidence: string|null} */
    public function toArray(): array
    {
        return ['text' => $this->text, 'importance' => $this->importance, 'category' => $this->category,
            'match' => $this->match, 'evidence' => $this->evidence];
    }
}
