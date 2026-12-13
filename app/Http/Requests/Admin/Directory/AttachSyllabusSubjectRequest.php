<?php

namespace App\Http\Requests\Admin\Directory;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Marks/weightage validation for attaching a subject to a syllabus version. */
class AttachSyllabusSubjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // controller authorizes via DirectoryPolicy
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'subject_id' => ['sometimes', 'integer', 'exists:subjects,id'],
            'full_marks' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'pass_marks' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'weightage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $full = $this->input('full_marks');
            $pass = $this->input('pass_marks');
            if ($full !== null && $full !== '' && $pass !== null && $pass !== '' && (float) $pass > (float) $full) {
                $validator->errors()->add('pass_marks', 'Pass marks cannot exceed full marks.');
            }
        });
    }

    /** @return array<string, mixed> */
    public function pivotData(): array
    {
        $data = $this->only(['full_marks', 'pass_marks', 'weightage', 'sort_order']);
        foreach ($data as $key => $value) {
            $data[$key] = $value === '' ? null : $value;
        }
        $data['sort_order'] = $data['sort_order'] ?? 0;

        return $data;
    }
}
