<?php

namespace App\Http\Controllers\Admin\Directory;

use App\Http\Requests\Admin\Directory\ExamLevelRequest;
use Illuminate\Http\RedirectResponse;

/** Admin CRUD for the `exam-levels` directory module (shared DirectoryController). */
class ExamLevelController extends DirectoryController
{
    protected function module(): string
    {
        return 'exam-levels';
    }

    public function store(ExamLevelRequest $request): RedirectResponse
    {
        return $this->storeRecord($request);
    }

    public function update(ExamLevelRequest $request, int $id): RedirectResponse
    {
        return $this->updateRecord($request, $id);
    }
}
