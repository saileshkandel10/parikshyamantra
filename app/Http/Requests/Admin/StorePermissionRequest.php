<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePermissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('permissions.manage') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Dotted lowercase capability names, e.g. reports.export
            'name' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9]+([.-][a-z0-9]+)+$/', Rule::unique('permissions', 'name')],
        ];
    }
}
