<?php

namespace App\Http\Controllers\Admin\Directory;

use App\Http\Requests\Admin\Directory\SubtopicRequest;
use Illuminate\Http\RedirectResponse;

/** Admin CRUD for the `subtopics` directory module (shared DirectoryController). */
class SubtopicController extends DirectoryController
{
    protected function module(): string
    {
        return 'subtopics';
    }

    public function store(SubtopicRequest $request): RedirectResponse
    {
        return $this->storeRecord($request);
    }

    public function update(SubtopicRequest $request, int $id): RedirectResponse
    {
        return $this->updateRecord($request, $id);
    }
}
