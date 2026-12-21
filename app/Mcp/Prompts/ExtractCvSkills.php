<?php

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Prompt;

#[Description('Extract the skills from my active CV and save them to my jobs tracker profile.')]
class ExtractCvSkills extends Prompt
{
    public function handle(Request $request): Response
    {
        return Response::text('Call get-cv on the jobs-tracker MCP server, extract the skills from the CV text as its '
            .'how_to_extract_skills field says (even when skills are already saved: I want them refreshed), save them '
            .'with save-cv-skills, and show me the list.');
    }
}
