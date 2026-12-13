<?php

namespace App\Http\Requests\Admin\Directory;

/** Validation for the `exam-levels` directory module (rules from DirectoryModules). */
class ExamLevelRequest extends DirectoryRequest
{
    protected function module(): string
    {
        return 'exam-levels';
    }
}
