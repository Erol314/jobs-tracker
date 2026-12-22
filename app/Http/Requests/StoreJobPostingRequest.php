<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreJobPostingRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'url' => ['nullable', 'url:http,https', 'max:2048'],
            'text' => ['nullable', 'string', 'max:100000', 'required_without:url'],
        ];
    }

    public function messages(): array
    {
        return ['text.required_without' => 'Paste a job link or the job description.'];
    }
}
