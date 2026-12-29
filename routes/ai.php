<?php

declare(strict_types=1);

use App\Mcp\Servers\JobsTrackerServer;
use Laravel\Mcp\Facades\Mcp;

// Local stdio server for Claude Code: `claude mcp add jobs-tracker -- php <path>/artisan mcp:start jobs-tracker`
Mcp::local('jobs-tracker', JobsTrackerServer::class);
