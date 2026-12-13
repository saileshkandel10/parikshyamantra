<?php

namespace App\Http\Controllers\Admin\Directory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Directory\AttachSyllabusSubjectRequest;
use App\Models\Subject;
use App\Models\SyllabusVersion;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Attach / update marks / detach subjects on a syllabus version
 * (syllabus_version_subject pivot). Managed from the version detail page.
 */
class SyllabusVersionSubjectController extends Controller
{
    public function __construct(protected AuditLogger $audit) {}

    public function store(AttachSyllabusSubjectRequest $request, int $id): RedirectResponse
    {
        $version = SyllabusVersion::withTrashed()->findOrFail($id);
        $this->authorize('update', [$version, 'syllabus-versions']);

        $subjectId = (int) $request->input('subject_id');
        if (! $subjectId) {
            throw ValidationException::withMessages(['subject_id' => 'Select a subject to attach.']);
        }
        $subject = Subject::findOrFail($subjectId);

        if ($version->subjects()->where('subjects.id', $subject->id)->exists()) {
            throw ValidationException::withMessages(['subject_id' => 'This subject is already attached to the syllabus version.']);
        }

        DB::transaction(fn () => $version->subjects()->attach($subject->id, $request->pivotData()));

        $this->audit->log('directory.syllabus-versions.subject-attached', $request->user(), $version,
            null, ['subject_id' => $subject->id, ...$request->pivotData()]);

        return back()->with('success', "Subject “{$subject->name_en}” attached.");
    }

    public function update(AttachSyllabusSubjectRequest $request, int $id, int $subjectId): RedirectResponse
    {
        $version = SyllabusVersion::withTrashed()->findOrFail($id);
        $this->authorize('update', [$version, 'syllabus-versions']);
        abort_unless($version->subjects()->where('subjects.id', $subjectId)->exists(), 404);

        DB::transaction(fn () => $version->subjects()->updateExistingPivot($subjectId, $request->pivotData()));

        $this->audit->log('directory.syllabus-versions.subject-updated', $request->user(), $version,
            null, ['subject_id' => $subjectId, ...$request->pivotData()]);

        return back()->with('success', 'Subject marks updated.');
    }

    public function destroy(Request $request, int $id, int $subjectId): RedirectResponse
    {
        $version = SyllabusVersion::withTrashed()->findOrFail($id);
        $this->authorize('update', [$version, 'syllabus-versions']);
        abort_unless($version->subjects()->where('subjects.id', $subjectId)->exists(), 404);

        DB::transaction(fn () => $version->subjects()->detach($subjectId));

        $this->audit->log('directory.syllabus-versions.subject-detached', $request->user(), $version,
            ['subject_id' => $subjectId], null);

        return back()->with('success', 'Subject detached from the syllabus version.');
    }
}
