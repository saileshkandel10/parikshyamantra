<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewInstitutionApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('institution-applications.review') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'review_notes' => ['nullable', 'string', 'max:2000', 'required_if:decision,rejected'],
        ];
    }
}
