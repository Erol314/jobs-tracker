<?php

declare(strict_types=1);

namespace App\Assessment;

use App\Enums\Eligibility;

/** JSON schema for Claude's structured assessment of one job posting. */
class AssessmentSchema
{
    /** @return array<string, mixed> */
    public static function schema(): array
    {
        return self::object(self::properties());
    }

    /** @return array<string, mixed> */
    private static function properties(): array
    {
        $str = ['type' => 'string'];
        $nullableStr = ['type' => ['string', 'null']];
        $strList = ['type' => 'array', 'items' => $str];
        $yesNo = ['type' => 'string', 'enum' => ['yes', 'no', 'unknown']];

        return [
            'company_name' => $nullableStr,
            'job_title' => $nullableStr,
            'location_text' => $nullableStr,
            'eligibility' => self::object([
                'verdict' => ['type' => 'string', 'enum' => array_column(Eligibility::cases(), 'value')],
                'reason' => $str,
                'quote' => $nullableStr,
                'only_country_limit' => ['type' => 'boolean'],
            ]),
            'remote_policy' => self::object([
                'type' => ['type' => 'string', 'enum' => ['remote_worldwide', 'remote_regions', 'hybrid', 'onsite', 'unknown']],
                'allowed_regions' => $strList,
            ]),
            'work_location' => self::object(['city' => $nullableStr, 'country' => $nullableStr]),
            'company_country' => $nullableStr,
            'timezone_requirement' => self::object([
                'utc_from' => ['type' => ['number', 'null']],
                'utc_to' => ['type' => ['number', 'null']],
                'quote' => $nullableStr,
            ]),
            'contract_types' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['employment', 'contractor', 'eor', 'unknown']]],
            'visa_sponsorship' => $yesNo,
            'relocation' => $yesNo,
            'languages_required' => ['type' => 'array', 'items' => self::object([
                'language' => $str,
                'level' => ['type' => ['string', 'null'],
                    'enum' => [...array_column(LanguageLevel::cases(), 'value'), 'fluent', null]],
                'required' => ['type' => 'boolean'],
            ])],
            'salary' => self::object([
                'min' => ['type' => ['integer', 'null']],
                'max' => ['type' => ['integer', 'null']],
                'currency' => $nullableStr,
                'period' => $nullableStr,
            ]),
            'seniority' => $nullableStr,
            'manages_people' => ['type' => 'boolean'],
            'employment_type' => ['type' => ['string', 'null'],
                'enum' => [...array_column(EmploymentType::cases(), 'value'), null]],
            'requirements' => ['type' => 'array', 'items' => self::object([
                'text' => $str,
                'importance' => ['type' => 'string', 'enum' => array_keys(FitScore::IMPORTANCE)],
                'category' => ['type' => 'string', 'enum' => FitScore::CATEGORIES],
                'match' => ['type' => 'string', 'enum' => array_keys(FitScore::MATCH)],
                'evidence' => $nullableStr,
            ])],
            'domain_overlap' => $strList,
            'red_flags' => $strList,
            'fit_score' => ['type' => 'integer', 'description' => '0-100, your estimate; used only when the posting lists no requirements'],
            'summary' => $str,
            'company_fact' => [
                'anyOf' => [
                    self::object(['can_hire' => ['type' => 'boolean'], 'routes' => $strList, 'evidence' => $str]),
                    ['type' => 'null'],
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private static function object(array $properties): array
    {
        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }
}
