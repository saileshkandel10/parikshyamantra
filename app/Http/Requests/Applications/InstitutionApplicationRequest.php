<?php

namespace App\Http\Requests\Applications;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InstitutionApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'contact_email' => strtolower(trim((string) $this->input('contact_email'))),
            'contact_phone' => PhoneNumber::normalize($this->input('contact_phone')) ?? $this->input('contact_phone'),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'organization_name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(['institution', 'consultancy'])],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'district' => ['nullable', 'string', 'max:100'],
            'contact_email' => ['required', 'email', 'max:255'],
            'contact_phone' => [
                'nullable', 'string', 'max:20',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($value && PhoneNumber::normalize($value) === null) {
                        $fail('Enter a valid Nepali mobile number (e.g. 98XXXXXXXX).');
                    }
                },
            ],
            'website' => ['nullable', 'url', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ];
    }
}
