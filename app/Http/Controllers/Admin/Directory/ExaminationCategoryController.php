<?php

namespace App\Http\Controllers\Admin\Directory;

use App\Http\Requests\Admin\Directory\ExaminationCategoryRequest;
use Illuminate\Http\RedirectResponse;

/** Admin CRUD for the `categories` directory module (shared DirectoryController). */
class ExaminationCategoryController extends DirectoryController
{
    protected function module(): string
    {
        return 'categories';
    }

    public function store(ExaminationCategoryRequest $request): RedirectResponse
    {
        return $this->storeRecord($request);
    }

    public function update(ExaminationCategoryRequest $request, int $id): RedirectResponse
    {
        return $this->updateRecord($request, $id);
    }
}
