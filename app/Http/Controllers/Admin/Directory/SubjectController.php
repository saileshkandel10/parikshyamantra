<?php

namespace App\Http\Controllers\Admin\Directory;

use App\Http\Requests\Admin\Directory\SubjectRequest;
use Illuminate\Http\RedirectResponse;

/** Admin CRUD for the `subjects` directory module (shared DirectoryController). */
class SubjectController extends DirectoryController
{
    protected function module(): string
    {
        return 'subjects';
    }

    public function store(SubjectRequest $request): RedirectResponse
    {
        return $this->storeRecord($request);
    }

    public function update(SubjectRequest $request, int $id): RedirectResponse
    {
        return $this->updateRecord($request, $id);
    }
}
