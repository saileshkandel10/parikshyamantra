<?php

namespace App\Http\Controllers\Admin\Directory;

use App\Http\Requests\Admin\Directory\TopicRequest;
use Illuminate\Http\RedirectResponse;

/** Admin CRUD for the `topics` directory module (shared DirectoryController). */
class TopicController extends DirectoryController
{
    protected function module(): string
    {
        return 'topics';
    }

    public function store(TopicRequest $request): RedirectResponse
    {
        return $this->storeRecord($request);
    }

    public function update(TopicRequest $request, int $id): RedirectResponse
    {
        return $this->updateRecord($request, $id);
    }
}
