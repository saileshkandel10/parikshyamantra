<?php

namespace App\Http\Requests\Admin\Directory;

/** Validation for the `exam-organizations` directory module (rules from DirectoryModules). */
class ExamOrganizationRequest extends DirectoryRequest
{
    protected function module(): string
    {
        return 'exam-organizations';
    }
}
