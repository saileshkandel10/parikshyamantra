<?php

namespace App\Http\Requests\Admin\Directory;

/** Validation for the `subjects` directory module (rules from DirectoryModules). */
class SubjectRequest extends DirectoryRequest
{
    protected function module(): string
    {
        return 'subjects';
    }
}
