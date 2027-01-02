<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Assessment\EmploymentType;
use App\Assessment\LanguageLevel;
use App\Assessment\Seniority;
use App\Enums\HiringRoute;
use App\Location\Cities;
use App\Location\LocationRules;
use App\Location\Regions;
use App\Location\Zone;
use App\Models\Profile;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class JobProfileRequest extends FormRequest
{
    /** Fields the form sends as comma-separated text and the profile stores as lists. */
    private const COMMA_LISTS = ['citizenships', 'relocation_countries', 'target_regions', 'priority_countries',
        'must_have_keywords', 'must_not_keywords'];

    private const COUNTRY_LISTS = ['citizenships', 'relocation_countries', 'target_regions', 'priority_countries'];

    /** @var array{name: string, country: string, lat: float, lng: float}|null the home city, once found */
    private ?array $homeCity = null;

    #[\Override]
    protected function prepareForValidation(): void
    {
        $data = [];
        foreach (self::COMMA_LISTS as $field) {
            $value = $this->input($field, []);
            $list = is_array($value) ? $value : array_values(array_filter(
                array_map(trim(...), explode(',', is_string($value) ? $value : '')),
                fn (string $item) => $item !== '',
            ));
            // Anything but a string is left as sent, for the rules to reject.
            $data[$field] = in_array($field, self::COUNTRY_LISTS, true)
                ? array_map(fn (mixed $c) => is_string($c) ? strtoupper($c) : $c, $list)
                : $list;
        }
        foreach (['residence_country', 'salary_currency'] as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $data[$field] = strtoupper(trim($value));
            }
        }
        $languages = $this->input('languages', []);
        if (is_array($languages)) { // a row left with no language is dropped
            $data['languages'] = array_values(array_filter($languages,
                fn (mixed $l) => ! is_array($l) || filled($l['language'] ?? null)));
        }
        $routes = $this->input('hiring_routes', []);
        $data['hiring_routes'] = is_array($routes) ? array_values($routes) : $routes;
        $this->merge($data);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $country = ['string', 'regex:/^[A-Z]{2}$/'];

        return [
            'citizenships' => ['array'],
            'citizenships.*' => $country,
            'residence_country' => ['nullable', ...$country],
            'timezone' => ['nullable', 'timezone:all'],
            'hiring_routes' => ['array'],
            'hiring_routes.*.route' => ['required', Rule::enum(HiringRoute::class)],
            'hiring_routes.*.notes' => ['nullable', 'string', 'max:500'],
            'has_eu_work_authorization' => ['boolean'],
            'ask_when_route_unsaid' => ['sometimes', 'boolean'],
            'needs_visa_sponsorship' => ['boolean'],
            'relocation_countries' => ['array'],
            'relocation_countries.*' => $country,
            'location_rules' => ['sometimes', 'array:'.implode(',', array_column(Zone::cases(), 'value'))],
            'location_rules.*' => ['array'],
            'location_rules.*.*' => [Rule::in(LocationRules::MODES)],
            'home_city' => ['nullable', 'string', 'max:100'],
            'commute_radius_km' => ['nullable', 'integer', 'min:0', 'max:500'],
            'target_regions' => ['array'],
            'target_regions.*' => ['string', function (string $attribute, string $value, Closure $fail) {
                if (preg_match('/^[A-Z]{2}$/', $value) !== 1 && ! Regions::isGroup($value)) {
                    $fail("\"{$value}\" is neither a 2-letter country code nor one of: ".implode(', ', array_keys(Regions::GROUPS)).'.');
                }
            }],
            'priority_countries' => ['array'],
            'priority_countries.*' => $country,
            'tz_window_center' => ['nullable', 'timezone:all'],
            'tz_window_hours' => ['nullable', 'integer', 'min:0', 'max:12'],
            'languages' => ['array', 'max:20'],
            'languages.*.language' => ['required', 'string', 'max:50'],
            'languages.*.level' => ['nullable', Rule::enum(LanguageLevel::class)],
            'target_roles' => ['nullable', 'string', 'max:1000'],
            'must_have_keywords' => ['array'],
            'must_have_keywords.*' => ['string', 'max:100'],
            'must_not_keywords' => ['array'],
            'must_not_keywords.*' => ['string', 'max:100'],
            'min_salary' => ['nullable', 'integer', 'min:0'],
            'salary_currency' => ['nullable', 'string', 'regex:/^[A-Z]{3}$/'],
            'seniority' => ['nullable', Rule::enum(Seniority::class)],
            'seniority_reach_up' => ['sometimes', 'integer', 'min:0', 'max:5'],
            'seniority_reach_down' => ['sometimes', 'integer', 'min:0', 'max:5'],
            'takes_manager_roles' => ['sometimes', 'boolean'],
            'employment_types' => ['sometimes', 'array'],
            'employment_types.*' => [Rule::enum(EmploymentType::class)],
            'dealbreakers' => ['nullable', 'string', 'max:2000'],
            'cover_letter_sample' => ['nullable', 'string', 'max:8000'],
        ];
    }

    /** @return array<string, string> */
    #[\Override]
    public function messages(): array
    {
        $codes = 'Use 2-letter country codes, like DE.';

        return [
            'residence_country.regex' => $codes,
            ...array_fill_keys(array_map(fn (string $f) => "{$f}.*.regex", self::COUNTRY_LISTS), $codes),
            'timezone.timezone' => 'Use a timezone name like Europe/Belgrade.',
            'tz_window_center.timezone' => 'Use a timezone name like Europe/Paris.',
            'salary_currency.regex' => 'Use a 3-letter currency code, like EUR.',
            '*.*.max' => 'One of these is too long.',
        ];
    }

    /** The home city must be a known city in the country of residence, so its distance to a job can be measured. */
    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator) {
            // Runs after the rules: both fields are strings or empty by now.
            $city = $this->string('home_city')->value();
            $country = $this->string('residence_country')->value();
            if ($city === '' || $validator->errors()->isNotEmpty()) {
                return;
            }
            if ($country === '') {
                $validator->errors()->add('home_city', 'Set your country of residence first.');

                return;
            }
            $this->homeCity = Cities::find($city, $country);
            if ($this->homeCity === null) {
                $validator->errors()->add('home_city', "\"{$city}\" is not in the list of cities over 15,000 people in "
                    ."{$country}. Enter the nearest bigger one.");
            }
        }];
    }

    /** Validated data with empty route notes normalized to '', and the home city stored as the first place. */
    /** @return array<string, mixed> */
    public function profileData(): array
    {
        $data = $this->validated();
        $radius = $data['commute_radius_km'] ?? Profile::DEFAULT_RADIUS_KM;
        // The form edits the home place only; any further places are kept as they are.
        $others = array_slice(Profile::current()->places ?? [], 1);
        $data['places'] = $this->homeCity !== null
            ? [[...$this->homeCity, 'radius_km' => $radius], ...$others] : $others;
        unset($data['home_city'], $data['commute_radius_km']);
        if (isset($data['location_rules'])) {
            $data['location_rules'] = LocationRules::normalize((array) $data['location_rules']);
        }
        $data['hiring_routes'] = array_map(function (mixed $r) {
            $notes = data_get($r, 'notes');

            return ['route' => data_get($r, 'route'), 'notes' => is_string($notes) ? $notes : ''];
        }, (array) ($data['hiring_routes'] ?? []));

        return $data;
    }
}
