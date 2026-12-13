<?php

namespace App\Http\Requests\Institution;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => strtolower(trim((string) $this->input('email')))]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email', Rule::exists('users', 'email')],
            'membership_role' => ['required', Rule::in(['owner', 'admin', 'staff', 'teacher', 'student'])],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['email.exists' => 'No ParikshyaMantra account exists with that email. Ask them to register first.'];
    }
}
