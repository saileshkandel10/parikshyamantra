<?php

namespace App\Http\Requests\Admin\Directory;

/** Validation for the `categories` directory module (rules from DirectoryModules). */
class ExaminationCategoryRequest extends DirectoryRequest
{
    protected function module(): string
    {
        return 'categories';
    }
}
