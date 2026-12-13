<?php

namespace App\Http\Requests\Admin\Directory;

/** Validation for the `subtopics` directory module (rules from DirectoryModules). */
class SubtopicRequest extends DirectoryRequest
{
    protected function module(): string
    {
        return 'subtopics';
    }
}
