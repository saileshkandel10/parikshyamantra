<?php

namespace App\Http\Controllers\Admin\Directory;

use App\Http\Requests\Admin\Directory\SyllabusVersionRequest;
use Illuminate\Http\RedirectResponse;

/** Admin CRUD for the `syllabus-versions` directory module (shared DirectoryController). */
class SyllabusVersionController extends DirectoryController
{
    protected function module(): string
    {
        return 'syllabus-versions';
    }

    public function store(SyllabusVersionRequest $request): RedirectResponse
    {
        return $this->storeRecord($request);
    }

    public function update(SyllabusVersionRequest $request, int $id): RedirectResponse
    {
        return $this->updateRecord($request, $id);
    }
}
