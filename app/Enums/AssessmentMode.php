<?php

namespace App\Enums;

enum AssessmentMode: string
{
    /** The queue worker calls the active AI API provider. */
    case Api = 'api';

    /** Jobs wait until the owner runs the check via an agent CLI on their subscription. */
    case AgentCli = 'agent_cli';
}
