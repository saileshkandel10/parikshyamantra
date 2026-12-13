<?php

namespace App\Http\Requests\Admin\Directory;

/** Validation for the `topics` directory module (rules from DirectoryModules). */
class TopicRequest extends DirectoryRequest
{
    protected function module(): string
    {
        return 'topics';
    }
}
