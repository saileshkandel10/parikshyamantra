<?php

namespace App\Http\Requests\Admin\Directory;

/** Validation for the `syllabus-versions` directory module (rules from DirectoryModules). */
class SyllabusVersionRequest extends DirectoryRequest
{
    protected function module(): string
    {
        return 'syllabus-versions';
    }
}
