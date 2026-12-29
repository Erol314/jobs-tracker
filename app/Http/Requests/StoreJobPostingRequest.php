<?php

declare(strict_types=1);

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

    #[\Override]
    public function messages(): array
    {
        return ['text.required_without' => 'Paste a job link or the job description.'];
    }

    /** The job's link, after validation; null when only the text was pasted. */
    public function postingUrl(): ?string
    {
        return $this->filled('url') ? $this->string('url')->value() : null;
    }

    /** The pasted description, after validation; null when only the link was given. */
    public function postingText(): ?string
    {
        return $this->filled('text') ? $this->string('text')->value() : null;
    }
}
