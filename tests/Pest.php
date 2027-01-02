<?php

declare(strict_types=1);

use App\Ai\AnswerStatus;
use App\Ai\LlmAnswer;
use App\Assessment\Verdict\Verdict;
use App\Location\Cities;
use App\Location\LocationCheck;
use App\Models\JobPosting;
use App\Models\Profile;
use App\Support\Themes;
use App\Usage\AnthropicPrices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Process\FakeProcessResult;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * What a faked LlmGateway answers: the status from the stop reason, as the Anthropic adapter maps it.
 *
 * @param  array<mixed>|null  $data
 */
function llmAnswer(?array $data, string $stopReason = 'end_turn', string $model = 'claude-haiku-5-5'): LlmAnswer
{
    return new LlmAnswer(
        status: match (true) {
            $stopReason === 'refusal' => AnswerStatus::Refused,
            $data === null => AnswerStatus::Empty,
            default => AnswerStatus::Ok,
        },
        data: $data,
        stopReason: $stopReason,
        model: $model,
        tokens: ['input' => 0, 'output' => 0, 'cache_write' => 0, 'cache_read' => 0],
    );
}

/** What a faked Claude Code run prints at the end: its JSON result line. */
function claudeCodeResult(string $result = 'done', bool $isError = false): FakeProcessResult
{
    return Process::result(json_encode(['is_error' => $isError, 'result' => $result], JSON_THROW_ON_ERROR));
}

/** A new empty file in the temp folder, for a test that deletes it afterwards. */
function tempFile(string $prefix): string
{
    $path = tempnam(sys_get_temp_dir(), $prefix);
    if ($path === false) {
        throw new RuntimeException('Could not create a file in '.sys_get_temp_dir());
    }

    return $path;
}

/**
 * Every warning logged from now on, in order: `$warnings = logWarnings();`, then read `$warnings->getArrayCopy()`.
 *
 * @return ArrayObject<int, string>
 */
function logWarnings(): ArrayObject
{
    $warnings = new ArrayObject;
    Log::listen(function (MessageLogged $e) use ($warnings) {
        if ($e->level === 'warning') {
            $warnings[] = $e->message;
        }
    });

    return $warnings;
}

/** Claude's answer read as the app reads it (Verdict::fromAnswer). */
function readVerdict(array $answer): Verdict
{
    return Verdict::fromAnswer($answer, 'test');
}

/** The saved copy of Anthropic's price page. */
function pricePage(): string
{
    return (string) file_get_contents(database_path('data/anthropic-pricing.md'));
}

/** Anthropic's prices from the saved copy of its price page, as the daily check would store them. */
function anthropicPrices(): void
{
    AnthropicPrices::read(pricePage());
}

/** A full answer, as the API sends it: every key of the schema. */
function fullAnswer(): array
{
    return [
        'company_name' => 'Acme', 'job_title' => 'Laravel Developer', 'location_text' => 'Remote, Europe',
        'eligibility' => [
            'verdict' => 'eligible', 'reason' => 'Hires contractors in Europe.', 'quote' => 'B2B welcome',
            'only_country_limit' => false,
        ],
        'remote_policy' => ['type' => 'remote_regions', 'allowed_regions' => ['Europe']],
        'work_location' => ['city' => null, 'country' => null],
        'company_country' => 'NL',
        'timezone_requirement' => ['utc_from' => -1, 'utc_to' => 2.5, 'quote' => 'CET hours'],
        'contract_types' => ['contractor'], 'visa_sponsorship' => 'unknown', 'relocation' => 'no',
        'languages_required' => [['language' => 'English', 'level' => 'B2', 'required' => true]],
        'salary' => ['min' => 50000, 'max' => 70000, 'currency' => 'EUR', 'period' => 'year'],
        'seniority' => 'senior',
        'manages_people' => false,
        'employment_type' => 'full_time',
        'requirements' => [
            [
                'text' => 'Laravel', 'importance' => 'must', 'category' => 'skill', 'match' => 'strong',
                'evidence' => '5 years',
            ],
        ],
        'domain_overlap' => ['SaaS'], 'red_flags' => [], 'fit_score' => 80, 'summary' => 'Good fit.',
        'company_fact' => ['can_hire' => true, 'routes' => ['contractor'], 'evidence' => 'Contractors across Europe.'],
    ];
}

/** The first theme that shows a wallpaper, or null when none does. */
function wallpaperTheme(): ?string
{
    $theme = collect(array_keys(Themes::all()))
        ->first(fn (string $id) => Themes::showsWallpaper($id));

    return is_string($theme) ? $theme : null;
}

/**
 * The location table a profile had with this old list of work modes (as the 2027_01_04 migration fills it): the
 * office modes within the commute and in relocation countries, remote wherever the owner can be hired or targets.
 *
 * @param  list<string>  $modes
 * @return array<string, list<string>>
 */
function workModes(array $modes): array
{
    $office = array_values(array_intersect(['hybrid', 'onsite'], $modes));

    return ['near' => ['remote', ...$office], 'country' => ['remote'], 'relocate' => ['remote', ...$office],
        'region' => ['remote'], 'world' => []];
}

/** The owner in Belgrade, taking every work mode within 30 km. */
function belgradeProfile(array $overrides = []): Profile
{
    $profile = Profile::current();
    $profile->update(array_replace([
        'residence_country' => 'RS', 'timezone' => 'Europe/Belgrade', 'cv_text' => 'CV',
        'location_rules' => workModes(['remote', 'hybrid', 'onsite']), 'relocation_countries' => [],
        'places' => [[...Cities::find('Belgrade', 'RS'), 'radius_km' => 30]],
    ], $overrides));

    return $profile->fresh();
}

/** The location rule's result for an answer, as the stored array; the fit comes from the answer's fit.score. */
function located(Profile $profile, array $answer, ?JobPosting $job = null): array
{
    return LocationCheck::evaluate($profile, readVerdict($answer), $answer['fit']['score'] ?? 0, $job)->toArray();
}

function placed(string $mode, ?string $city, ?string $country, array $extra = []): array
{
    return [
        'eligibility' => ['verdict' => 'eligible', 'reason' => 'ok', 'quote' => null],
        'remote_policy' => ['type' => $mode, 'allowed_regions' => []],
        'work_location' => ['city' => $city, 'country' => $country],
        'fit' => ['score' => 80],
        ...$extra,
    ];
}
