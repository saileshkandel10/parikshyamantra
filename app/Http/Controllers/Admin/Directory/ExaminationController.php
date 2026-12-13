<?php

namespace App\Http\Controllers\Admin\Directory;

use App\Http\Requests\Admin\Directory\ExaminationRequest;
use Illuminate\Http\RedirectResponse;

/** Admin CRUD for the `examinations` directory module (shared DirectoryController). */
class ExaminationController extends DirectoryController
{
    protected function module(): string
    {
        return 'examinations';
    }

    public function store(ExaminationRequest $request): RedirectResponse
    {
        return $this->storeRecord($request);
    }

    public function update(ExaminationRequest $request, int $id): RedirectResponse
    {
        return $this->updateRecord($request, $id);
    }
}
