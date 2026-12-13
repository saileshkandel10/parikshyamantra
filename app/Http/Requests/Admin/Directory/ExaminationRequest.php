<?php

namespace App\Http\Requests\Admin\Directory;

/** Validation for the `examinations` directory module (rules from DirectoryModules). */
class ExaminationRequest extends DirectoryRequest
{
    protected function module(): string
    {
        return 'examinations';
    }
}
