<?php

namespace App\Http\Controllers\Settings;

use App\Ai\AgentCli;
use App\Ai\ProviderModels;
use App\Ai\Providers\AntigravityCliGateway;
use App\Assessment\Assessments;
use App\Enums\AiProviderType;
use App\Enums\AssessmentMode;
use App\Enums\AssessmentStatus;
use App\Http\Controllers\Controller;
use App\Jobs\RunClaudeCodeCheck;
use App\Mail\Replies;
use App\Models\AiProvider;
use App\Models\AppSetting;
use App\Models\JobAssessment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AiSettingsController extends Controller
{
    public function edit(AgentCli $cli, ProviderModels $models): Response
    {
        $s = AppSetting::current();
        $activeProvider = $s->activeProvider;
        $providers = AiProvider::orderBy('id')->get()->map(fn (AiProvider $p) => [
            'id' => $p->id,
            'name' => $p->name,
            'type' => $p->type->value,
            'base_url' => $p->base_url,
            'has_api_key' => filled($p->api_key),
            'is_local' => $p->isLocalBaseUrl(),
            'is_configured' => $p->isConfigured(),
            'default_model' => $p->default_model,
            'recheck_model' => $p->recheck_model,
        ])->all();

        $mcpCmd = 'claude mcp add --scope user jobs-tracker -- php '.base_path('artisan').' mcp:start jobs-tracker';

        return Inertia::render('settings/Ai', [
            'settings' => [
                'active_provider_id' => $s->active_provider_id,
                'default_model' => $s->default_model,
                'recheck_model' => $s->recheck_model,
                'max_assessments_per_day' => $s->max_assessments_per_day,
                'assessment_mode' => $s->assessment_mode->value,
                'claude_cli_path' => $s->agentCliPath('claude_code'),
                'agy_cli_path' => $s->agentCliPath('antigravity'),
                'auto_check_new_jobs' => $s->auto_check_new_jobs,
                'claude_code_batch_size' => $s->claude_code_batch_size,
            ],
            'providers' => $providers,
            'presets' => AiProvider::PRESETS,
            'models' => $models->list($activeProvider),
            'claudeCli' => $cli->binary(),
            'agyCli' => AntigravityCliGateway::resolveBinary(),
            'waiting' => JobAssessment::where('status', AssessmentStatus::Waiting)->count(),
            'mcpCommand' => $mcpCmd,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'active_provider_id' => ['nullable', 'integer', 'exists:ai_providers,id'],
            'default_model' => ['required', 'string', 'max:100'],
            'recheck_model' => ['required', 'string', 'max:100'],
            'max_assessments_per_day' => ['required', 'integer', 'min:1', 'max:5000'],
            'assessment_mode' => ['required', Rule::enum(AssessmentMode::class)],
            'claude_cli_path' => ['nullable', 'string', 'max:500'],
            'agy_cli_path' => ['nullable', 'string', 'max:500'],
            'auto_check_new_jobs' => ['sometimes', 'boolean'],
            'claude_code_batch_size' => ['sometimes', 'integer', 'min:1', 'max:'.RunClaudeCodeCheck::MAX_BATCH_SIZE],
        ]);

        $settings = AppSetting::current();
        $cliPath = $data['claude_cli_path'] ?? null;
        $agyPath = $data['agy_cli_path'] ?? null;
        $oldAgyPath = $settings->agentCliPath('antigravity');
        unset($data['claude_cli_path'], $data['agy_cli_path']);

        $settings->fill($data);
        if ($request->has('claude_cli_path')) {
            $settings->setAgentCliPath('claude_code', $cliPath);
        }
        if ($request->has('agy_cli_path')) {
            $settings->setAgentCliPath('antigravity', $agyPath);
        }
        $settings->save();
        $settings->unsetRelation('activeProvider');

        if ($request->has('agy_cli_path') && $settings->agentCliPath('antigravity') !== $oldAgyPath) {
            foreach (AiProvider::where('type', AiProviderType::AntigravityCli)->pluck('id') as $id) {
                ProviderModels::forget((int) $id);
            }
        }

        Replies::resume();
        $sent = 0;
        if ($settings->apiReady()) {
            $sent = Assessments::sendWaitingToApi();
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $sent === 0
            ? __('AI settings saved.')
            : __('AI settings saved. :n waiting job(s) sent to the API.', ['n' => $sent])]);

        return to_route('ai-settings.edit');
    }

    public function storeProvider(Request $request): RedirectResponse
    {
        $data = $this->validateProvider($request);
        $provider = AiProvider::create([
            'name' => $data['name'],
            'type' => $data['type'],
            'base_url' => $data['type'] === AiProviderType::OpenAiCompatible->value ? $data['base_url'] : null,
            'api_key' => filled($data['api_key'] ?? null) ? $data['api_key'] : null,
            'default_model' => $data['default_model'],
            'recheck_model' => filled($data['recheck_model'] ?? null) ? $data['recheck_model'] : null,
        ]);

        $settings = AppSetting::current();
        if (($data['set_active'] ?? false) || $settings->active_provider_id === null) {
            $settings->update(['active_provider_id' => $provider->id]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('AI provider added.')]);

        return to_route('ai-settings.edit');
    }

    public function updateProvider(Request $request, AiProvider $aiProvider): RedirectResponse
    {
        $data = $this->validateProvider($request);
        $updates = [
            'name' => $data['name'],
            'type' => $data['type'],
            'base_url' => $data['type'] === AiProviderType::OpenAiCompatible->value ? $data['base_url'] : null,
            'default_model' => $data['default_model'],
            'recheck_model' => filled($data['recheck_model'] ?? null) ? $data['recheck_model'] : null,
        ];

        $modelsChanged = $aiProvider->base_url !== $updates['base_url']
            || $aiProvider->type->value !== $updates['type'];
        if (filled($data['api_key'] ?? null)) {
            $updates['api_key'] = $data['api_key'];
            $modelsChanged = true;
        }

        $aiProvider->update($updates);
        if ($modelsChanged) {
            ProviderModels::forget($aiProvider->id);
        }

        $settings = AppSetting::current();
        if (($data['set_active'] ?? false) && $settings->active_provider_id !== $aiProvider->id) {
            $settings->update(['active_provider_id' => $aiProvider->id]);
        }

        Replies::resume();
        $sent = 0;
        if ($settings->fresh()->apiReady()) {
            $sent = Assessments::sendWaitingToApi();
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $sent === 0
            ? __('AI provider saved.')
            : __('AI provider saved. :n waiting job(s) sent to the API.', ['n' => $sent])]);

        return to_route('ai-settings.edit');
    }

    public function destroyProvider(AiProvider $aiProvider): RedirectResponse
    {
        if (AiProvider::count() <= 1) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Keep at least one AI provider.')]);

            return to_route('ai-settings.edit');
        }

        ProviderModels::forget($aiProvider->id);
        $settings = AppSetting::current();
        $wasActive = $settings->active_provider_id === $aiProvider->id;
        $aiProvider->delete();

        if ($wasActive) {
            $settings->update(['active_provider_id' => AiProvider::orderBy('id')->value('id')]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('AI provider removed.')]);

        return to_route('ai-settings.edit');
    }

    /** Ask the provider for its model list again instead of waiting for the daily refresh. */
    public function refreshModels(Request $request): RedirectResponse
    {
        $providerId = $request->integer('provider_id') ?: AppSetting::current()->active_provider_id;
        ProviderModels::forget($providerId ?: null);

        return back();
    }

    /** Agent CLI mode: start Claude Code on every waiting job now. */
    public function checkWaiting(): RedirectResponse
    {
        $n = Assessments::runInClaudeCode();
        $message = $n
            ? __('Claude Code is checking :n waiting job(s). Results appear as they are saved.', ['n' => $n])
            : __('No jobs are waiting.');
        Inertia::flash('toast', ['type' => $n ? 'success' : 'info', 'message' => $message]);

        return back();
    }

    /** @return array<string, mixed> */
    private function validateProvider(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::enum(AiProviderType::class)],
            'base_url' => [
                Rule::requiredIf($request->input('type') === AiProviderType::OpenAiCompatible->value),
                'nullable',
                'url:http,https',
                'max:2048',
            ],
            'api_key' => ['nullable', 'string', 'max:500'],
            'default_model' => ['required', 'string', 'max:100'],
            'recheck_model' => ['nullable', 'string', 'max:100'],
            'set_active' => ['sometimes', 'boolean'],
        ]);
    }
}
