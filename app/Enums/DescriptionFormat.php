<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How a job description is stored. Boards and fetched pages give HTML, kept as Markdown so its headings and lists
 * survive. Text pasted by hand, and every description saved before this, is plain text, formatted by guessing.
 */
enum DescriptionFormat: string
{
    case Text = 'text';
    case Markdown = 'markdown';
}
