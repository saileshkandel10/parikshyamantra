<?php

namespace App\Http\Controllers\Admin\Directory;

use App\Http\Requests\Admin\Directory\ExamOrganizationRequest;
use Illuminate\Http\RedirectResponse;

/** Admin CRUD for the `exam-organizations` directory module (shared DirectoryController). */
class ExamOrganizationController extends DirectoryController
{
    protected function module(): string
    {
        return 'exam-organizations';
    }

    public function store(ExamOrganizationRequest $request): RedirectResponse
    {
        return $this->storeRecord($request);
    }

    public function update(ExamOrganizationRequest $request, int $id): RedirectResponse
    {
        return $this->updateRecord($request, $id);
    }
}
