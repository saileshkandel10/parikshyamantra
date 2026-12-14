<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewTeacherApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('teacher-applications.review') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'teacher_type' => ['nullable', Rule::in(['internal', 'external', 'guest', 'assistant'])],
            'review_notes' => ['nullable', 'string', 'max:2000', 'required_if:decision,rejected'],
        ];
    }
}
