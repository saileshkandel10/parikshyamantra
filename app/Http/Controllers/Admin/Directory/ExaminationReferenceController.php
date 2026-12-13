<?php

namespace App\Http\Controllers\Admin\Directory;

use App\Http\Requests\Admin\Directory\ExaminationReferenceRequest;
use Illuminate\Http\RedirectResponse;

/** Admin CRUD for the `references` directory module (shared DirectoryController). */
class ExaminationReferenceController extends DirectoryController
{
    protected function module(): string
    {
        return 'references';
    }

    public function store(ExaminationReferenceRequest $request): RedirectResponse
    {
        return $this->storeRecord($request);
    }

    public function update(ExaminationReferenceRequest $request, int $id): RedirectResponse
    {
        return $this->updateRecord($request, $id);
    }
}
