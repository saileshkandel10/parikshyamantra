<?php

namespace App\Http\Requests\Admin\Directory;

/** Validation for the `syllabus-items` directory module (rules from DirectoryModules). */
class SyllabusItemRequest extends DirectoryRequest
{
    protected function module(): string
    {
        return 'syllabus-items';
    }
}
