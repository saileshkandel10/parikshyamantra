<?php

namespace App\Http\Controllers\Admin\Directory;

use App\Http\Requests\Admin\Directory\SyllabusItemRequest;
use Illuminate\Http\RedirectResponse;

/** Admin CRUD for the `syllabus-items` directory module (shared DirectoryController). */
class SyllabusItemController extends DirectoryController
{
    protected function module(): string
    {
        return 'syllabus-items';
    }

    public function store(SyllabusItemRequest $request): RedirectResponse
    {
        return $this->storeRecord($request);
    }

    public function update(SyllabusItemRequest $request, int $id): RedirectResponse
    {
        return $this->updateRecord($request, $id);
    }
}
