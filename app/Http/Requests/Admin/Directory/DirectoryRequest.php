<?php

namespace App\Http\Requests\Admin\Directory;

use App\Domain\Examination\DirectoryModules;
use App\Domain\Examination\DirectoryService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Base Form Request for directory modules. Concrete requests only declare
 * their module key; rules are built from the DirectoryModules field spec
 * (bilingual names required, slug format + scoped uniqueness incl. trashed
 * rows, URL/email formats, exists checks, enum options, file limits) and
 * cross-field invariants are checked by DirectoryService.
 */
abstract class DirectoryRequest extends FormRequest
{
    abstract protected function module(): string;

    public function authorize(): bool
    {
        // Controllers authorize via DirectoryPolicy; the request only validates.
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $spec = DirectoryModules::get($this->module());
        $modelClass = $spec['model'];
        $table = (new $modelClass)->getTable();
        $recordId = $this->route('id') ? (int) $this->route('id') : null;
        $rules = [];

        foreach ($spec['fields'] as $field) {
            $name = $field['name'];
            $fieldRules = [];

            if (! empty($field['required'])) {
                $fieldRules[] = 'required';
            } elseif (! empty($field['nullable'])) {
                $fieldRules[] = 'nullable';
            } else {
                $fieldRules[] = 'sometimes';
            }

            switch ($field['type']) {
                case 'checkbox':
                    $fieldRules[] = 'boolean';
                    break;
                case 'number':
                    $fieldRules[] = ($field['step'] ?? '1') === '1' ? 'integer' : 'numeric';
                    if (isset($field['min'])) {
                        $fieldRules[] = 'min:'.$field['min'];
                    }
                    break;
                case 'date':
                    $fieldRules[] = 'date';
                    break;
                case 'file':
                    $fieldRules[] = 'file';
                    $fieldRules[] = 'mimes:pdf,jpg,jpeg,png,webp';
                    $fieldRules[] = 'max:10240'; // 10 MB
                    break;
                case 'select':
                    if (! empty($field['options'])) {
                        $fieldRules[] = Rule::in(array_keys($field['options']));
                    } elseif (! empty($field['model'])) {
                        $relatedTable = (new $field['model'])->getTable();
                        $fieldRules[] = Rule::exists($relatedTable, 'id')->whereNull('deleted_at');
                    } elseif (! empty($field['reference_target'])) {
                        $fieldRules[] = 'integer';
                    }
                    break;
                default: // text / textarea
                    $fieldRules[] = 'string';
                    $fieldRules[] = 'max:'.($field['max'] ?? ($field['type'] === 'textarea' ? 5000 : 255));
                    if (($field['format'] ?? null) === 'url') {
                        $fieldRules[] = 'url:http,https';
                    }
                    if (($field['format'] ?? null) === 'email') {
                        $fieldRules[] = 'email';
                    }
                    if (! empty($field['slug'])) {
                        $fieldRules[] = 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/';
                    }
                    if (! empty($field['unique'])) {
                        $unique = Rule::unique($table, $name);
                        foreach ($field['unique_scope'] ?? [] as $scopeColumn) {
                            $unique->where($scopeColumn, $this->input($scopeColumn));
                        }
                        if ($recordId) {
                            $unique->ignore($recordId);
                        }
                        $fieldRules[] = $unique;
                    }
            }

            $rules[$name] = $fieldRules;
        }

        if ($this->module() === 'references') {
            $rules['remove_document'] = ['sometimes', 'boolean'];
        }

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $spec = DirectoryModules::get($this->module());
            $record = $this->route('id')
                ? $spec['model']::withTrashed()->find((int) $this->route('id'))
                : null;

            app(DirectoryService::class)->validateCrossFields(
                $this->module(),
                $this->validated(),
                $record,
                $validator,
                $this->hasFile('document'),
            );
        });
    }

    /**
     * Validated data ready for persistence: checkboxes defaulted, empty
     * strings nulled, file inputs removed (handled by the controller).
     *
     * @return array<string, mixed>
     */
    public function directoryData(): array
    {
        $spec = DirectoryModules::get($this->module());
        $data = $this->validated();
        unset($data['document'], $data['remove_document']);

        foreach ($spec['fields'] as $field) {
            if ($field['type'] === 'checkbox') {
                $data[$field['name']] = $this->boolean($field['name']);
            } elseif (array_key_exists($field['name'], $data) && $data[$field['name']] === '') {
                $data[$field['name']] = null;
            }
        }

        if (array_key_exists('sort_order', $data) && $data['sort_order'] === null) {
            $data['sort_order'] = 0;
        }

        return $data;
    }
}
