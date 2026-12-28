<?php

namespace App\Http\Controllers\Settings;

use App\Assessment\Assessments;
use App\Assessment\ClaudeCodeCli;
use App\Assessment\ClaudeModels;
use App\Enums\AssessmentMode;
use App\Enums\AssessmentStatus;
use App\Http\Controllers\Controller;
use App\Jobs\RunClaudeCodeCheck;
use App\Mail\Replies;
use App\Models\AppSetting;
use App\Models\JobAssessment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ClaudeSettingsController extends Controller
{
    public function edit(ClaudeCodeCli $cli, ClaudeModels $models): Response
    {
        $s = AppSetting::current();

        return Inertia::render('settings/Claude', ['settings' => [
            'has_api_key' => filled($s->claude_api_key),
            'default_model' => $s->default_model,
            'recheck_model' => $s->recheck_model,
            'max_assessments_per_day' => $s->max_assessments_per_day,
            'assessment_mode' => $s->assessment_mode->value,
            'claude_cli_path' => $s->claude_cli_path,
            'auto_check_new_jobs' => $s->auto_check_new_jobs,
            'claude_code_batch_size' => $s->claude_code_batch_size,
        ],
            'models' => $models->list($s->claude_api_key),
            'claudeCli' => $cli->binary(),
            'waiting' => JobAssessment::where('status', AssessmentStatus::Waiting)->count(),
            'mcpCommand' => 'claude mcp add --scope user jobs-tracker -- php '.base_path('artisan').' mcp:start jobs-tracker',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'claude_api_key' => ['nullable', 'string', 'max:500'],
            'default_model' => ['required', 'string', 'max:100'],
            'recheck_model' => ['required', 'string', 'max:100'],
            'max_assessments_per_day' => ['required', 'integer', 'min:1', 'max:5000'],
            'assessment_mode' => ['required', Rule::enum(AssessmentMode::class)],
            'claude_cli_path' => ['nullable', 'string', 'max:500'],
            'auto_check_new_jobs' => ['sometimes', 'boolean'],
            'claude_code_batch_size' => ['sometimes', 'integer', 'min:1', 'max:'.RunClaudeCodeCheck::MAX_BATCH_SIZE],
        ]);
        if (blank($data['claude_api_key'] ?? null)) {
            unset($data['claude_api_key']); // empty field = keep the stored key
        } else {
            ClaudeModels::forget(); // another key may see other models
        }

        $settings = AppSetting::current();
        $settings->update($data);
        Replies::resume();
        $sent = 0;
        if ($settings->assessment_mode === AssessmentMode::Api && filled($settings->claude_api_key)) {
            $sent = Assessments::sendWaitingToApi();
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $sent === 0
            ? __('Claude settings saved.')
            : __('Claude settings saved. :n waiting job(s) sent to the API.', ['n' => $sent])]);

        return to_route('claude-settings.edit');
    }

    /** Ask Anthropic for its model list again instead of waiting for the daily refresh. */
    public function refreshModels(): RedirectResponse
    {
        ClaudeModels::forget();

        return back();
    }

    /** Claude Code mode: start Claude Code on every waiting job now. */
    public function checkWaiting(): RedirectResponse
    {
        $n = Assessments::runInClaudeCode();
        Inertia::flash('toast', ['type' => $n ? 'success' : 'info', 'message' => $n
            ? __('Claude Code is checking :n waiting job(s). Results appear on the board as they are saved.', ['n' => $n])
            : __('No jobs are waiting.')]);

        return back();
    }
}
