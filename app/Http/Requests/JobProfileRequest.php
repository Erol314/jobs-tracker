<?php

namespace App\Http\Requests;

use App\Enums\HiringRoute;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class JobProfileRequest extends FormRequest
{
    /** Fields the form sends as comma-separated text and the profile stores as lists. */
    private const COMMA_LISTS = ['citizenships', 'relocation_countries', 'onsite_cities', 'languages',
        'must_have_keywords', 'must_not_keywords'];

    private const COUNTRY_LISTS = ['citizenships', 'relocation_countries'];

    protected function prepareForValidation(): void
    {
        $data = [];
        foreach (self::COMMA_LISTS as $field) {
            $value = $this->input($field, []);
            $list = is_array($value) ? $value : array_values(array_filter(array_map('trim', explode(',', (string) $value)), 'strlen'));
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
            'onsite_cities' => ['array'],
            'onsite_cities.*' => ['string', 'max:100'],
            'languages' => ['array'],
            'languages.*' => ['string', 'max:100'],
            'cv_text' => ['nullable', 'string', 'max:50000'],
            'target_roles' => ['nullable', 'string', 'max:1000'],
            'must_have_keywords' => ['array'],
            'must_have_keywords.*' => ['string', 'max:100'],
            'must_not_keywords' => ['array'],
            'must_not_keywords.*' => ['string', 'max:100'],
            'min_salary' => ['nullable', 'integer', 'min:0'],
            'salary_currency' => ['nullable', 'string', 'regex:/^[A-Z]{3}$/'],
            'seniority' => ['nullable', 'string', 'max:50'],
            'dealbreakers' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** Validated data with empty route notes normalized to ''. */
    public function profileData(): array
    {
        $data = $this->validated();
        $data['hiring_routes'] = array_map(fn ($r) => ['route' => $r['route'], 'notes' => (string) ($r['notes'] ?? '')], $data['hiring_routes']);

        return $data;
    }
}
