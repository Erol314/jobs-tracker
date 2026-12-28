<?php

use App\Ai\LlmException;
use App\Ai\Providers\OpenAiCompatibleGateway;
use App\Assessment\AssessmentSchema;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function validAssessmentJson(): string
{
    return json_encode([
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
    ], JSON_THROW_ON_ERROR);
}

function chatResponse(array $message, string $finishReason = 'stop'): array
{
    return [
        'choices' => [[
            'finish_reason' => $finishReason,
            'message' => $message,
        ]],
    ];
}

it('returns ok for a valid structured JSON response', function () {
    Http::fake([
        'https://api.openai.com/v1/chat/completions' => Http::response(
            chatResponse(['role' => 'assistant', 'content' => validAssessmentJson()]),
        ),
    ]);

    $gateway = new OpenAiCompatibleGateway('https://api.openai.com/v1', 'sk-test');
    $result = $gateway->structured('gpt-4.1-mini', 'low', 'sys', 'usr', AssessmentSchema::schema());

    expect($result['status'])->toBe('ok')
        ->and($result['stop_reason'])->toBe('stop')
        ->and($result['data']['company_name'])->toBe('Acme')
        ->and($result['data']['eligibility']['verdict'])->toBe('eligible');

    Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer sk-test')
        && ! array_key_exists('reasoning_effort', $r->data())
        && $r->data()['response_format']['type'] === 'json_schema'
        && $r->data()['response_format']['json_schema']['strict'] === true);
});

it('sends reasoning_effort only for reasoning models', function (string $model, bool $expected) {
    Http::fake([
        '*' => Http::response(chatResponse(['role' => 'assistant', 'content' => validAssessmentJson()])),
    ]);

    $gateway = new OpenAiCompatibleGateway('https://example.test/v1', 'key');
    $gateway->structured($model, 'medium', 'sys', 'usr', AssessmentSchema::schema());

    Http::assertSent(fn (Request $r) => array_key_exists('reasoning_effort', $r->data()) === $expected);
})->with([
    ['o3-mini', true],
    ['gpt-5-mini', true],
    ['gemini-2.5-pro', true],
    ['openai/o1', true],
    ['gpt-4o-mini', false],
    ['llama3.2', false],
]);

it('maps message.refusal to refused', function () {
    Http::fake([
        '*' => Http::response(chatResponse(['role' => 'assistant', 'refusal' => 'Cannot evaluate.'])),
    ]);

    $gateway = new OpenAiCompatibleGateway('https://api.openai.com/v1', 'sk-test');
    $result = $gateway->structured('gpt-4.1-mini', 'low', 'sys', 'usr', AssessmentSchema::schema());

    expect($result)->toBe(['status' => 'refused', 'data' => null, 'stop_reason' => 'refusal']);
    Http::assertSentCount(1);
});

it('maps finish_reason length to empty without retrying', function () {
    Http::fake([
        '*' => Http::response(chatResponse(['role' => 'assistant', 'content' => '{"company_name":'], 'length')),
    ]);

    $gateway = new OpenAiCompatibleGateway('https://api.openai.com/v1', 'sk-test');
    $result = $gateway->structured('gpt-4.1-mini', 'low', 'sys', 'usr', AssessmentSchema::schema());

    expect($result)->toBe(['status' => 'empty', 'data' => null, 'stop_reason' => 'length']);
    Http::assertSentCount(1);
});

it('retries once on invalid JSON and succeeds when fixed', function () {
    Http::fake([
        '*' => Http::sequence()
            ->push(chatResponse(['role' => 'assistant', 'content' => 'not json at all']))
            ->push(chatResponse(['role' => 'assistant', 'content' => validAssessmentJson()])),
    ]);

    $gateway = new OpenAiCompatibleGateway('http://localhost:11434/v1');
    $result = $gateway->structured('llama3.2', 'low', 'sys', 'usr', AssessmentSchema::schema());

    expect($result['status'])->toBe('ok');
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $r) => ! $r->hasHeader('Authorization'));
});

it('retries once with validation errors and succeeds when fixed', function () {
    $invalid = json_decode(validAssessmentJson(), true);
    $invalid['eligibility']['verdict'] = 'maybe';

    Http::fake([
        '*' => Http::sequence()
            ->push(chatResponse(['role' => 'assistant', 'content' => json_encode($invalid)]))
            ->push(chatResponse(['role' => 'assistant', 'content' => validAssessmentJson()])),
    ]);

    $gateway = new OpenAiCompatibleGateway('https://api.openai.com/v1', 'sk-test');
    $result = $gateway->structured('gpt-4.1-mini', 'low', 'sys', 'usr', AssessmentSchema::schema());

    expect($result['status'])->toBe('ok');
    $recorded = Http::recorded();
    expect($recorded)->toHaveCount(2);
    $retryMessages = $recorded[1][0]->data()['messages'];
    $lastMessage = end($retryMessages);
    expect($lastMessage['role'])->toBe('user')
        ->and($lastMessage['content'])->toContain('did not match the JSON schema')
        ->and($lastMessage['content'])->toContain('eligibility');
});

it('returns empty when schema mismatch is not fixed after retry', function () {
    $invalid = json_decode(validAssessmentJson(), true);
    unset($invalid['summary']);

    Http::fake([
        '*' => Http::sequence()
            ->push(chatResponse(['role' => 'assistant', 'content' => json_encode($invalid)]))
            ->push(chatResponse(['role' => 'assistant', 'content' => json_encode($invalid)])),
    ]);

    $gateway = new OpenAiCompatibleGateway('https://api.openai.com/v1', 'sk-test');
    $result = $gateway->structured('gpt-4.1-mini', 'low', 'sys', 'usr', AssessmentSchema::schema());

    expect($result['status'])->toBe('empty')->and($result['data'])->toBeNull();
    Http::assertSentCount(2);
});

it('reads OpenRouter prices, leaves other prices null, and strips Gemini models/ prefix', function () {
    Http::fake([
        'https://openrouter.ai/api/v1/models' => Http::response([
            'data' => [
                [
                    'id' => 'google/gemini-2.5-flash',
                    'name' => 'Gemini 2.5 Flash',
                    'pricing' => ['prompt' => '0.0000003', 'completion' => '0.0000025'],
                ],
            ],
        ]),
        'https://generativelanguage.googleapis.com/v1beta/openai/models' => Http::response([
            'data' => [
                ['id' => 'models/gemini-2.5-flash', 'owned_by' => 'google'],
            ],
        ]),
    ]);

    $openRouter = (new OpenAiCompatibleGateway('https://openrouter.ai/api/v1', 'or-key'))->models();
    expect($openRouter)->toBe([[
        'id' => 'google/gemini-2.5-flash',
        'name' => 'Gemini 2.5 Flash',
        'line' => null,
        'deprecated' => false,
        'retires_at' => null,
        'price' => [0.3, 2.5],
    ]]);

    $gemini = (new OpenAiCompatibleGateway('https://generativelanguage.googleapis.com/v1beta/openai', 'g-key'))
        ->models();
    expect($gemini)->toBe([[
        'id' => 'gemini-2.5-flash',
        'name' => 'gemini-2.5-flash',
        'line' => null,
        'deprecated' => false,
        'retires_at' => null,
        'price' => null,
    ]]);
});

it('throws LlmException on HTTP errors', function () {
    Http::fake([
        '*' => Http::response(['error' => ['message' => 'Invalid API key']], 401),
    ]);

    $gateway = new OpenAiCompatibleGateway('https://api.openai.com/v1', 'bad');
    expect(fn () => $gateway->structured('gpt-4.1-mini', 'low', 'sys', 'usr', AssessmentSchema::schema()))
        ->toThrow(LlmException::class, 'Invalid API key');
});
