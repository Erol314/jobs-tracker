<?php

namespace App\Http\Requests;

use App\Enums\HiringRoute;
use App\Location\Cities;
use App\Location\Regions;
use App\Models\Profile;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class JobProfileRequest extends FormRequest
{
    /** Fields the form sends as comma-separated text and the profile stores as lists. */
    private const COMMA_LISTS = ['citizenships', 'relocation_countries', 'target_regions', 'priority_countries',
        'languages', 'must_have_keywords', 'must_not_keywords'];

    private const COUNTRY_LISTS = ['citizenships', 'relocation_countries', 'target_regions', 'priority_countries'];

    /** @var array{name: string, country: string, lat: float, lng: float}|null the home city, once found */
    private ?array $homeCity = null;

    protected function prepareForValidation(): void
    {
        $data = [];
        foreach (self::COMMA_LISTS as $field) {
            $value = $this->input($field, []);
            $list = is_array($value) ? $value : array_values(array_filter(array_map('trim', explode(',', (string) $value)), fn (string $item) => $item !== ''));
            $data[$field] = in_array($field, self::COUNTRY_LISTS, true) ? array_map('strtoupper', $list) : $list;
        }
        foreach (['residence_country', 'salary_currency'] as $field) {
            if (is_string($this->input($field))) {
                $data[$field] = strtoupper(trim($this->input($field)));
            }
        }
        $data['hiring_routes'] = array_values($this->input('hiring_routes', []));
        $data['work_modes'] = $this->input('work_modes', []);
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
            'needs_visa_sponsorship' => ['boolean'],
            'relocation_countries' => ['array'],
            'relocation_countries.*' => $country,
            'work_modes' => ['array'],
            'work_modes.*' => [Rule::in(['remote', 'hybrid', 'onsite'])],
            'home_city' => ['nullable', 'string', 'max:100'],
            'commute_radius_km' => ['nullable', 'integer', 'min:0', 'max:500'],
            'target_regions' => ['array'],
            'target_regions.*' => ['string', function (string $attribute, string $value, Closure $fail) {
                if (! preg_match('/^[A-Z]{2}$/', $value) && ! Regions::isGroup($value)) {
                    $fail("\"{$value}\" is neither a 2-letter country code nor one of: ".implode(', ', array_keys(Regions::GROUPS)).'.');
                }
            }],
            'priority_countries' => ['array'],
            'priority_countries.*' => $country,
            'tz_window_center' => ['nullable', 'timezone:all'],
            'tz_window_hours' => ['nullable', 'integer', 'min:0', 'max:12'],
            'languages' => ['array'],
            'languages.*' => ['string', 'max:100'],
            'target_roles' => ['nullable', 'string', 'max:1000'],
            'must_have_keywords' => ['array'],
            'must_have_keywords.*' => ['string', 'max:100'],
            'must_not_keywords' => ['array'],
            'must_not_keywords.*' => ['string', 'max:100'],
            'min_salary' => ['nullable', 'integer', 'min:0'],
            'salary_currency' => ['nullable', 'string', 'regex:/^[A-Z]{3}$/'],
            'seniority' => ['nullable', 'string', 'max:50'],
            'dealbreakers' => ['nullable', 'string', 'max:2000'],
            'cover_letter_sample' => ['nullable', 'string', 'max:8000'],
        ];
    }

    /** The home city must be a known city in the country of residence, so its distance to a job can be measured. */
    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            $city = $this->input('home_city');
            if (! filled($city) || $validator->errors()->isNotEmpty()) {
                return;
            }
            if (! filled($this->input('residence_country'))) {
                $validator->errors()->add('home_city', 'Set your country of residence first.');

                return;
            }
            $this->homeCity = Cities::find($city, $this->input('residence_country'));
            if (! $this->homeCity) {
                $validator->errors()->add('home_city', "\"{$city}\" is not in the list of cities over 15,000 people in {$this->input('residence_country')}. Enter the nearest bigger one.");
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
        $data['places'] = $this->homeCity ? [[...$this->homeCity, 'radius_km' => $radius], ...$others] : $others;
        unset($data['home_city'], $data['commute_radius_km']);
        $data['hiring_routes'] = array_map(fn ($r) => ['route' => $r['route'], 'notes' => (string) ($r['notes'] ?? '')], $data['hiring_routes']);

        return $data;
    }
}
