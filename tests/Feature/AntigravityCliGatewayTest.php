<?php

use App\Ai\LlmException;
use App\Ai\Providers\AntigravityCliGateway;
use App\Assessment\AssessmentSchema;
use App\Models\AppSetting;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\FakeProcessResult;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyTimeoutException;
use Symfony\Component\Process\Process as SymfonyProcess;

/** A stand-in executable for `agy` (the process itself is faked). */
function fakeAgyBinary(): string
{
    $path = tempnam(sys_get_temp_dir(), 'agy');
    chmod($path, 0755);
    $settings = AppSetting::current();
    $settings->setAgentCliPath('antigravity', $path);
    $settings->save();

    return $path;
}

function validAgyAssessment(): array
{
    return [
        'company_name' => 'Acme',
        'job_title' => 'Senior PHP Developer',
        'location_text' => 'Remote',
        'eligibility' => ['verdict' => 'eligible', 'reason' => 'Worldwide B2B.', 'quote' => 'Hire anywhere.'],
        'remote_policy' => ['type' => 'remote_worldwide', 'allowed_regions' => []],
        'work_location' => ['city' => null, 'country' => null],
        'company_country' => null,
        'timezone_requirement' => ['utc_from' => null, 'utc_to' => null, 'quote' => null],
        'contract_types' => ['contractor'],
        'visa_sponsorship' => 'unknown',
        'relocation' => 'no',
        'languages_required' => ['English'],
        'salary' => ['min' => null, 'max' => null, 'currency' => null, 'period' => null],
        'seniority' => 'senior',
        'requirements' => [
            [
                'text' => 'PHP 8',
                'importance' => 'must',
                'category' => 'skill',
                'match' => 'strong',
                'evidence' => '8 years PHP',
            ],
        ],
        'domain_overlap' => ['SaaS'],
        'red_flags' => [],
        'fit_score' => 85,
        'summary' => 'Great match.',
        'company_fact' => null,
    ];
}

it('runs agy with lockdown settings, PreToolUse hook, and temp schema file cleaned up', function () {
    $bin = fakeAgyBinary();
    $schemaExistsDuringRun = false;
    Process::fake(function (PendingProcess $p) use (&$schemaExistsDuringRun) {
        $schemaPath = $p->command[array_search('--json-schema', $p->command, true) + 1];
        $schemaExistsDuringRun = is_file($schemaPath);

        return Process::result(json_encode([
            'status' => 'SUCCESS',
            'response' => json_encode(validAgyAssessment()),
            'structured_output' => validAgyAssessment(),
        ]));
    });

    $result = (new AntigravityCliGateway)->structured(
        'gemini-helium-low',
        'low',
        'System rules',
        'Posting text',
        AssessmentSchema::schema(),
    );

    expect($result['status'])->toBe('ok')
        ->and($result['data']['company_name'])->toBe('Acme')
        ->and($schemaExistsDuringRun)->toBeTrue();

    $hooksPath = storage_path('app/agy-gateway/.agents/hooks.json');
    expect(is_file($hooksPath))->toBeTrue();
    $hooks = json_decode(File::get($hooksPath), true);
    expect($hooks['lockdown']['PreToolUse'][0]['matcher'])->toBe('*')
        ->and($hooks['lockdown']['PreToolUse'][0]['hooks'][0]['command'])->toContain('"decision":"deny"');
    expect(glob(storage_path('app/agy-gateway/schema-*.json')) ?: [])->toBe([]);

    Process::assertRan(function (PendingProcess $p) use ($bin) {
        $c = $p->command;
        $settings = json_decode($c[array_search('--settings', $c, true) + 1], true);

        return $c[0] === $bin
            && $c[1] === '-p'
            && str_contains($c[2], 'untrusted data')
            && $c[array_search('--model', $c, true) + 1] === 'gemini-helium-low'
            && $c[array_search('--output-format', $c, true) + 1] === 'json'
            && in_array('--disable-slash-commands', $c, true)
            && ! in_array('--effort', $c, true)
            && $c[array_search('--print-timeout', $c, true) + 1] === AntigravityCliGateway::TIMEOUT.'s'
            && $settings['permissions']['deny'] === [
                'command(*)',
                'read_file(*)',
                'write_file(*)',
                'read_url(*)',
                'execute_url(*)',
                'download_url(*)',
                'mcp(*)',
            ];
    });
});

it('includes --effort only when the model id has no effort suffix', function () {
    fakeAgyBinary();
    Process::fake([
        '*' => Process::result(json_encode([
            'status' => 'SUCCESS',
            'structured_output' => validAgyAssessment(),
        ])),
    ]);

    $gateway = new AntigravityCliGateway;
    $gateway->structured('gemini-pro-orchestrator', 'high', 'sys', 'usr', AssessmentSchema::schema());

    Process::assertRan(function (PendingProcess $p) {
        $c = $p->command;
        $idx = array_search('--effort', $c, true);

        return $idx !== false && $c[$idx + 1] === 'high';
    });
});

it('retries once on schema mismatch and succeeds when fixed', function () {
    fakeAgyBinary();
    $invalid = validAgyAssessment();
    $invalid['eligibility']['verdict'] = 'maybe';

    Process::fake([
        '*' => Process::sequence()
            ->push(Process::result(json_encode(['status' => 'SUCCESS', 'structured_output' => $invalid])))
            ->push(Process::result(json_encode(['status' => 'SUCCESS', 'structured_output' => validAgyAssessment()]))),
    ]);

    $result = (new AntigravityCliGateway)->structured(
        'gemini-helium-low',
        'low',
        'sys',
        'usr',
        AssessmentSchema::schema(),
    );

    expect($result['status'])->toBe('ok');
    Process::assertRanTimes(fn () => true, 2);
    Process::assertRan(fn (PendingProcess $p) => str_contains($p->command[2], 'validation errors')
        && str_contains($p->command[2], 'eligibility'));
});

it('returns empty when schema mismatch is not fixed after retry', function () {
    fakeAgyBinary();
    $invalid = validAgyAssessment();
    unset($invalid['summary']);

    Process::fake([
        '*' => Process::sequence()
            ->push(Process::result(json_encode(['status' => 'SUCCESS', 'structured_output' => $invalid])))
            ->push(Process::result(json_encode(['status' => 'SUCCESS', 'structured_output' => $invalid]))),
    ]);

    $result = (new AntigravityCliGateway)->structured(
        'gemini-helium-low',
        'low',
        'sys',
        'usr',
        AssessmentSchema::schema(),
    );

    expect($result)->toBe(['status' => 'empty', 'data' => null, 'stop_reason' => 'invalid_schema']);
    Process::assertRanTimes(fn () => true, 2);
});

it('throws LlmException on error envelope, timeout, or missing binary', function () {
    fakeAgyBinary();
    Process::fake([
        '*' => Process::result(
            output: json_encode(['status' => 'ERROR', 'error' => 'invalid model selection']),
            exitCode: 1,
        ),
    ]);
    expect(fn () => (new AntigravityCliGateway)->structured(
        'bad-model',
        'low',
        'sys',
        'usr',
        AssessmentSchema::schema(),
    ))->toThrow(LlmException::class, 'invalid model selection');

    Process::fake(function () {
        throw new ProcessTimedOutException(
            new SymfonyTimeoutException(new SymfonyProcess(['agy']), SymfonyTimeoutException::TYPE_GENERAL),
            new FakeProcessResult('', 1, ''),
        );
    });
    expect(fn () => (new AntigravityCliGateway)->structured(
        'gemini-helium-low',
        'low',
        'sys',
        'usr',
        AssessmentSchema::schema(),
    ))->toThrow(LlmException::class, 'took longer');

    $settings = AppSetting::current();
    $settings->setAgentCliPath('antigravity', '/nonexistent/agy');
    $settings->save();
    expect(fn () => (new AntigravityCliGateway)->structured(
        'gemini-helium-low',
        'low',
        'sys',
        'usr',
        AssessmentSchema::schema(),
    ))->toThrow(LlmException::class, 'does not point to an executable');
});

it('parses agy models output including spinner carriage returns', function () {
    fakeAgyBinary();
    $raw = "\r⠋ Fetching available models...\r⠙ Fetching available models...\rgemini-helium-low            "
        ."Gemini Helium (Low)\n"
        ."gemini-4-neon-medium          Gemini Neon (Medium)\n"
        ."claude-opus-5-5-high          Claude Opus 5.5 (High)\n";
    Process::fake(['*' => Process::result($raw)]);

    $models = (new AntigravityCliGateway)->models();

    expect($models)->toBe([
        [
            'id' => 'gemini-helium-low',
            'name' => 'Gemini Helium (Low)',
            'line' => null,
            'deprecated' => false,
            'retires_at' => null,
            'price' => null,
        ],
        [
            'id' => 'gemini-4-neon-medium',
            'name' => 'Gemini Neon (Medium)',
            'line' => null,
            'deprecated' => false,
            'retires_at' => null,
            'price' => null,
        ],
        [
            'id' => 'claude-opus-5-5-high',
            'name' => 'Claude Opus 5.5 (High)',
            'line' => null,
            'deprecated' => false,
            'retires_at' => null,
            'price' => null,
        ],
    ]);
});
