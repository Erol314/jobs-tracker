<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Board\StageRules;
use App\Enums\RuleMode;
use App\Enums\StageRule;
use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Automation: the stage rules, each Off / Suggest / Auto with its numbers. */
class AutomationSettingsController extends Controller
{
    public function edit(): Response
    {
        $rules = StageRules::load();

        return Inertia::render('settings/Automation', [
            'rules' => array_map(fn (StageRule $rule) => [
                'key' => $rule->value,
                'mode' => $rules->mode($rule)->value,
                'modes' => array_map(fn (RuleMode $m) => $m->value, $rule->modes()),
                'default_mode' => $rule->defaultMode()->value,
                ...array_intersect_key($rules->all()[$rule->value] ?? [], $rule->defaultNumbers()), // fit, days
            ], StageRule::cases()),
            'existing' => count($rules->existingMatches()),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validation = [];
        foreach (StageRule::cases() as $rule) {
            $modes = array_map(fn (RuleMode $m) => $m->value, $rule->modes());
            $validation["rules.{$rule->value}.mode"] = ['required', Rule::in($modes)];
            foreach (array_keys($rule->defaultNumbers()) as $key) {
                $validation["rules.{$rule->value}.{$key}"] = $key === 'fit'
                    ? ['required', 'integer', 'min:0', 'max:100']
                    : ['required', 'integer', 'min:1', 'max:365'];
            }
        }
        $request->validate($validation);

        $rules = array_map(
            fn (mixed $r) => is_array($r) ? array_map(fn (mixed $v) => is_numeric($v) ? (int) $v : $v, $r) : [],
            $request->array('rules'),
        );
        AppSetting::current()->update(['stage_rules' => $rules]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Automation saved.')]);

        return to_route('automation-settings.edit');
    }

    /** The check rules, run once over the jobs already in the Inbox. */
    public function applyExisting(): RedirectResponse
    {
        $n = StageRules::load()->applyToExisting();
        Inertia::flash('toast', ['type' => $n > 0 ? 'success' : 'info', 'message' => $n > 0
            ? __(':n :jobs moved or marked with a suggestion.', ['n' => $n, 'jobs' => Str::plural('job', $n)])
            : __('No Inbox job matches the rules.')]);

        return back();
    }
}
