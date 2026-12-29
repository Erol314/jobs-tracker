<?php

declare(strict_types=1);

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Prompt;

#[Description('Read my active CV (residence, languages, skills, domains) and save it to my jobs tracker profile.')]
class ExtractCv extends Prompt
{
    public function handle(Request $request): Response
    {
        return Response::text('Call get-cv on the jobs-tracker MCP server, read the CV text as its how_to_extract '
            .'field says (even when details are already saved: I want them refreshed), save the result with '
            .'save-cv-details, then suggest search keywords as its how_to_suggest_keywords field says and save them with '
            .'save-keyword-suggestions. Show me a short summary: residence, languages, seniority, core skills, domains, '
            .'and the suggested keywords.');
    }
}
