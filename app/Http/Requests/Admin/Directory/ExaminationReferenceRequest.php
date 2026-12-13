<?php

namespace App\Http\Requests\Admin\Directory;

/** Validation for the `references` directory module (rules from DirectoryModules). */
class ExaminationReferenceRequest extends DirectoryRequest
{
    protected function module(): string
    {
        return 'references';
    }
}
