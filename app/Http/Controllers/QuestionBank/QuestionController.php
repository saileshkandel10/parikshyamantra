<?php

namespace App\Http\Controllers\QuestionBank;

use App\Domain\Identity\Roles;
use App\Domain\QuestionBank\DuplicateQuestionService;
use App\Domain\QuestionBank\QuestionImportExportService;
use App\Domain\QuestionBank\QuestionSerializer;
use App\Domain\QuestionBank\QuestionService;
use App\Http\Controllers\Controller;
use App\Http\Requests\QuestionBank\QuestionRequest;
use App\Models\Examination;
use App\Models\ExaminationCategory;
use App\Models\ExaminationReference;
use App\Models\Question;
use App\Models\QuestionImage;
use App\Models\QuestionOption;
use App\Models\QuestionPassage;
use App\Models\Subject;
use App\Models\SyllabusItem;
use App\Models\Tag;
use App\Models\User;
use App\Policies\QuestionPolicy;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Shared by /admin/questions and /teacher/questions (portal route
 * default). Authorization always via QuestionPolicy; answer keys are
 * stripped by QuestionSerializer unless canViewAnswerKey().
 */
class QuestionController extends Controller
{
    public function __construct(
        private QuestionService $questions,
        private DuplicateQuestionService $duplicates,
        private QuestionSerializer $serializer,
        private QuestionPolicy $policy,
        private AuditLogger $audit,
    ) {}

    private function portal(Request $request): string
    {
        return str_starts_with((string) $request->route()?->getName(), 'teacher.') ? 'teacher' : 'admin';
    }

    public function index(Request $request)
    {
        $this->authorize('viewAny', Question::class);
        $user = $request->user();
        $portal = $this->portal($request);

        $query = Question::query()->visibleTo($user)
            ->with(['translations', 'subject', 'topic', 'creator', 'tags', 'publishedVersion']);

        if ($request->filled('search')) {
            $search = $request->string('search');
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhereHas('translations', fn ($t) => $t->where('stem', 'like', "%{$search}%"));
            });
        }
        foreach (['type', 'status', 'difficulty', 'subject_id', 'topic_id'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->input($filter));
            }
        }
        if ($request->filled('tag')) {
            $query->whereHas('tags', fn ($t) => $t->where('slug', $request->input('tag')));
        }
        if ($request->input('scope') === 'mine') {
            $query->where('created_by', $user->id);
        } elseif ($request->input('scope') === 'assigned') {
            $query->whereHas('reviews', fn ($r) => $r->where('reviewer_id', $user->id));
        }

        $questions = $query->latest('updated_at')->paginate(20)->withQueryString();

        return Inertia::render('QuestionBank/Index', [
            'portal' => $portal,
            'questions' => [
                'data' => collect($questions->items())->map(fn (Question $q) => $this->serializer->listItem($q, $portal))->all(),
                'links' => $questions->linkCollection()->all(),
                'total' => $questions->total(),
                'current_page' => $questions->currentPage(),
                'last_page' => $questions->lastPage(),
            ],
            'filters' => $request->only(['search', 'type', 'status', 'difficulty', 'subject_id', 'topic_id', 'tag', 'scope']),
            'subjects' => Subject::where('is_active', true)->orderBy('name_en')->get(['id', 'name_en', 'name_ne']),
            'tags' => Tag::orderBy('name_en')->get(['id', 'name_en', 'slug']),
            'can' => [
                'create' => $user->can('questions.create'),
                'import' => $user->can('questions.import'),
                'export' => $user->can('questions.export'),
            ],
        ]);
    }

    public function create(Request $request)
    {
        $this->authorize('create', Question::class);

        return Inertia::render('QuestionBank/Form', [
            'portal' => $this->portal($request),
            'question' => null,
            'lookups' => $this->lookups($request),
        ]);
    }

    public function store(QuestionRequest $request)
    {
        $this->authorize('create', Question::class);
        $data = $this->withUploads($request, $request->payload());
        $this->guardDuplicates($request, $data);

        $question = $this->questions->create($request->user(), $data, $request->input('change_note'));
        if ($request->boolean('confirm_duplicate')) {
            $this->audit->log('questions.duplicate_override', $request->user(), $question);
        }

        return redirect()->route($this->portal($request).'.questions.show', $question->id)
            ->with('success', 'Question created as draft (version 1).');
    }

    public function show(Request $request, Question $question)
    {
        $this->authorize('view', $question);
        $portal = $this->portal($request);
        $user = $request->user();
        $question->load(['translations', 'options.translations', 'matchPairs', 'images', 'tags',
            'passage', 'subject', 'topic', 'creator', 'publishedVersion',
            'versions.creator', 'reviews.reviewer', 'reviewComments.user']);

        $canKey = $this->policy->canViewAnswerKey($user, $question);

        return Inertia::render('QuestionBank/Show', [
            'portal' => $portal,
            'question' => $this->serializer->detail($user, $question, $portal),
            'versions' => $question->versions->map(fn ($v) => [
                'id' => $v->id,
                'version_number' => $v->version_number,
                'content_hash' => substr($v->content_hash, 0, 12),
                'change_note' => $v->change_note,
                'created_by' => $v->creator?->name,
                'created_at' => $v->created_at?->toDateTimeString(),
                'is_published' => $v->id === $question->published_version_id,
                // Snapshot contains answer keys: only for key viewers.
                'snapshot' => $canKey ? $v->snapshot : null,
            ])->values()->all(),
            'reviews' => $question->reviews->map(fn ($r) => [
                'id' => $r->id, 'reviewer' => $r->reviewer?->name, 'status' => $r->status,
                'comment' => $r->comment, 'reviewed_at' => $r->reviewed_at?->toDateTimeString(),
                'created_at' => $r->created_at?->toDateTimeString(),
            ])->values()->all(),
            'comments' => $question->reviewComments->map(fn ($c) => [
                'id' => $c->id, 'user' => $c->user?->name, 'body' => $c->body,
                'created_at' => $c->created_at?->toDateTimeString(),
            ])->values()->all(),
            'reviewers' => $user->can('questions.assign-reviewer')
                ? User::role(QuestionPolicy::reviewerRoles())->orderBy('name')->get(['id', 'name', 'email'])
                : [],
            'can' => [
                'update' => $user->can('update', $question),
                'delete' => $user->can('delete', $question),
                'submit' => $user->can('submit', $question),
                'review' => $user->can('review', $question),
                'publish' => $user->can('publish', $question),
                'assign_reviewer' => $user->can('assignReviewer', $question),
                'comment' => $user->can('comment', $question),
            ],
        ]);
    }

    public function edit(Request $request, Question $question)
    {
        $this->authorize('update', $question);
        $portal = $this->portal($request);
        $question->load(['translations', 'options.translations', 'matchPairs', 'images', 'tags', 'passage', 'publishedVersion']);

        return Inertia::render('QuestionBank/Form', [
            'portal' => $portal,
            'question' => $this->serializer->detail($request->user(), $question, $portal),
            'lookups' => $this->lookups($request),
        ]);
    }

    public function update(QuestionRequest $request, Question $question)
    {
        $this->authorize('update', $question);
        $data = $this->withUploads($request, $request->payload(), $question);
        $this->guardDuplicates($request, $data, $question->id);

        $question = $this->questions->update($request->user(), $question, $data, $request->input('change_note'));
        if ($request->boolean('confirm_duplicate')) {
            $this->audit->log('questions.duplicate_override', $request->user(), $question);
        }

        return redirect()->route($this->portal($request).'.questions.show', $question->id)
            ->with('success', "Question updated (version {$question->current_version}).");
    }

    public function destroy(Request $request, Question $question)
    {
        $this->authorize('delete', $question);
        $question->delete();
        $this->audit->log('questions.deleted', $request->user(), $question);

        return redirect()->route($this->portal($request).'.questions.index')
            ->with('success', 'Question moved to trash.');
    }

    public function bulk(Request $request)
    {
        $validated = $request->validate([
            'action' => ['required', Rule::in(['submit', 'delete'])],
            'ids' => ['required', 'array', 'max:100'],
            'ids.*' => ['integer'],
        ]);
        $done = 0;
        foreach (Question::whereIn('id', $validated['ids'])->get() as $question) {
            if ($validated['action'] === 'submit' && $request->user()->can('submit', $question)) {
                $this->questions->transition($request->user(), $question, 'submit');
                $done++;
            } elseif ($validated['action'] === 'delete' && $request->user()->can('delete', $question)) {
                $question->delete();
                $this->audit->log('questions.deleted', $request->user(), $question);
                $done++;
            }
        }

        return back()->with('success', "{$done} question(s) processed.");
    }

    public function transition(Request $request, Question $question)
    {
        $validated = $request->validate([
            'action' => ['required', Rule::in(['submit', 'start_review', 'approve', 'reject', 'request_correction', 'publish'])],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);
        $action = $validated['action'];

        match ($action) {
            'submit' => $this->authorize('submit', $question),
            'publish' => $this->authorize('publish', $question),
            default => $this->authorize('review', $question),
        };

        $this->questions->transition($request->user(), $question, $action, $validated['comment'] ?? null);

        return back()->with('success', 'Question status updated.');
    }

    public function assignReviewer(Request $request, Question $question)
    {
        $this->authorize('assignReviewer', $question);
        $validated = $request->validate(['reviewer_id' => ['required', 'exists:users,id']]);
        $reviewer = User::findOrFail($validated['reviewer_id']);
        if (! $reviewer->hasAnyRole(QuestionPolicy::reviewerRoles())) {
            return back()->withErrors(['reviewer_id' => 'Selected user is not a reviewer or manager.']);
        }
        $this->questions->assignReviewer($request->user(), $question, $reviewer);

        return back()->with('success', "Assigned to {$reviewer->name} for review.");
    }

    public function comment(Request $request, Question $question)
    {
        $this->authorize('comment', $question);
        $validated = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $question->reviewComments()->create(['user_id' => $request->user()->id, 'body' => $validated['body']]);

        return back()->with('success', 'Comment added.');
    }

    public function reviewQueue(Request $request)
    {
        $user = $request->user();
        abort_unless($user->can('questions.review'), 403);
        $portal = $this->portal($request);

        $query = Question::query()->whereIn('status', ['submitted', 'under_review'])
            ->with(['translations', 'subject', 'creator', 'tags', 'publishedVersion', 'reviews.reviewer']);
        if (! $user->can('questions.view')) {
            // Reviewers see ONLY their assigned queue.
            $query->whereHas('reviews', fn ($r) => $r->where('reviewer_id', $user->id)->where('status', 'assigned'));
        } elseif ($request->input('filter') === 'unassigned') {
            $query->whereDoesntHave('reviews', fn ($r) => $r->where('status', 'assigned'));
        }

        $questions = $query->oldest('submitted_at')->paginate(20)->withQueryString();

        return Inertia::render('QuestionBank/ReviewQueue', [
            'portal' => $portal,
            'questions' => [
                'data' => collect($questions->items())->map(fn (Question $q) => [
                    ...$this->serializer->listItem($q, $portal),
                    'assignees' => $q->reviews->where('status', 'assigned')->map(fn ($r) => $r->reviewer?->name)->values()->all(),
                    'submitted_at' => $q->submitted_at?->toDateTimeString(),
                ])->all(),
                'links' => $questions->linkCollection()->all(),
                'total' => $questions->total(),
            ],
            'filter' => $request->input('filter'),
            'canAssign' => $user->can('questions.assign-reviewer'),
        ]);
    }

    /** Duplicate check for the form warning modal. Never leaks private stems. */
    public function checkDuplicates(Request $request)
    {
        $validated = $request->validate([
            'subject_id' => ['required', 'exists:subjects,id'],
            'stem_en' => ['nullable', 'string'],
            'stem_ne' => ['nullable', 'string'],
            'exclude_id' => ['nullable', 'integer'],
        ]);
        $found = $this->duplicates->find(
            (int) $validated['subject_id'],
            ['en' => $validated['stem_en'] ?? null, 'ne' => $validated['stem_ne'] ?? null],
            $validated['exclude_id'] ?? null,
        );

        $present = fn ($items) => $items->map(function ($item) use ($request) {
            $q = $item['question'];
            $visible = $request->user()->can('view', $q);

            return [
                'id' => $visible ? $q->id : null,
                'similarity' => round($item['similarity'], 3),
                'stem_en' => $visible ? $q->stem('en') : null,
                'stem_ne' => $visible ? $q->stem('ne') : null,
                'status' => $visible ? $q->status : null,
            ];
        })->values()->all();

        return response()->json([
            'exact' => $present($found['exact']),
            'similar' => $present($found['similar']),
            'exact_count' => $found['exact']->count(),
            'similar_count' => $found['similar']->count(),
        ]);
    }

    public function image(Request $request, Question $question, QuestionImage $image)
    {
        $this->authorize('view', $question);
        abort_unless($image->question_id === $question->id, 404);

        return Storage::disk('private')->response($image->path);
    }

    public function optionImage(Request $request, Question $question, QuestionOption $option)
    {
        $this->authorize('view', $question);
        abort_unless($option->question_id === $question->id && $option->image_path, 404);

        return Storage::disk('private')->response($option->image_path);
    }

    public function importPage(Request $request)
    {
        abort_unless($request->user()->can('questions.import'), 403);

        return Inertia::render('QuestionBank/Import', [
            'portal' => $this->portal($request),
            'columns' => QuestionImportExportService::COLUMNS,
            'report' => session('import_report'),
            'xlsxAvailable' => class_exists(\ZipArchive::class),
        ]);
    }

    public function import(Request $request, QuestionImportExportService $importer)
    {
        abort_unless($request->user()->can('questions.import'), 403);
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:10240']]);
        $file = $request->file('file');

        try {
            $report = $importer->import($request->user(), $file->getRealPath(), $file->getClientOriginalExtension());
        } catch (\RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        return back()->with('import_report', $report)
            ->with('success', "Import finished: {$report['imported']} imported, {$report['skipped']} skipped.");
    }

    public function importTemplate(Request $request, QuestionImportExportService $importer)
    {
        abort_unless($request->user()->can('questions.import'), 403);

        return response($importer->templateCsv(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="question-import-template.csv"',
        ]);
    }

    public function export(Request $request, QuestionImportExportService $exporter)
    {
        abort_unless($request->user()->can('questions.export'), 403);
        $user = $request->user();
        $format = $request->input('format', 'csv');

        $query = Question::query()->visibleTo($user)
            ->with(['translations', 'options.translations', 'matchPairs', 'subject', 'topic', 'tags']);
        if ($request->filled('ids')) {
            $ids = array_filter(array_map('intval', explode(',', (string) $request->input('ids'))));
            $query->whereIn('id', $ids);
        }
        foreach (['type', 'status', 'difficulty', 'subject_id'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->input($filter));
            }
        }
        $questions = $query->latest('id')->limit(5000)->get();

        if ($format === 'json') {
            return response($exporter->exportJson($user, $questions), 200, [
                'Content-Type' => 'application/json; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="questions.json"',
            ]);
        }

        return response($exporter->exportCsv($user, $questions), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="questions.csv"',
        ]);
    }

    // ---- helpers ----

    private function guardDuplicates(QuestionRequest $request, array $data, ?int $excludeId = null): void
    {
        if ($request->boolean('confirm_duplicate')) {
            return;
        }
        $found = $this->duplicates->find((int) $data['subject_id'], [
            'en' => $data['translations']['en']['stem'] ?? null,
            'ne' => $data['translations']['ne']['stem'] ?? null,
        ], $excludeId);
        if ($found['exact']->isNotEmpty()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'translations' => 'An identical question already exists in this subject. Tick "save anyway" to override.',
            ]);
        }
    }

    /** Store uploaded images on the private disk and merge into payload. */
    private function withUploads(QuestionRequest $request, array $data, ?Question $question = null): array
    {
        $imagePaths = collect($request->input('existing_images', []))
            ->filter(fn ($i) => str_starts_with((string) ($i['path'] ?? ''), 'questions/'))
            ->map(fn ($i) => ['path' => $i['path'], 'alt_en' => $i['alt_en'] ?? null, 'alt_ne' => $i['alt_ne'] ?? null])
            ->values()->all();

        foreach ($request->file('images', []) as $i => $file) {
            $imagePaths[] = [
                'path' => $file->store('questions/images', 'private'),
                'alt_en' => $request->input("image_alts.{$i}.alt_en"),
                'alt_ne' => $request->input("image_alts.{$i}.alt_ne"),
            ];
        }
        $data['image_paths'] = $imagePaths;

        foreach ($request->file('option_images', []) as $index => $file) {
            if ($file && isset($data['options'][$index])) {
                $data['options'][$index]['image_path'] = $file->store('questions/options', 'private');
            }
        }
        // Only accept pre-existing option image paths under our prefix.
        foreach ($data['options'] ?? [] as $i => $option) {
            if (! empty($option['image_path']) && ! str_starts_with($option['image_path'], 'questions/')) {
                $data['options'][$i]['image_path'] = null;
            }
        }

        return $data;
    }

    private function lookups(Request $request): array
    {
        $user = $request->user();

        return [
            'subjects' => Subject::where('is_active', true)->with(['topics' => fn ($q) => $q->where('is_active', true)->with(['subtopics' => fn ($s) => $s->where('is_active', true)])])
                ->orderBy('name_en')->get(['id', 'name_en', 'name_ne', 'slug']),
            'categories' => ExaminationCategory::where('is_active', true)->orderBy('sort_order')->get(['id', 'name_en', 'name_ne']),
            'examinations' => Examination::where('is_active', true)->orderBy('name_en')->get(['id', 'name_en', 'name_ne', 'examination_category_id']),
            'syllabusItems' => SyllabusItem::where('is_active', true)->orderBy('sort_order')->limit(500)
                ->get(['id', 'title_en', 'title_ne', 'subject_id', 'topic_id']),
            'references' => ExaminationReference::where('is_active', true)->orderBy('title_en')->limit(500)
                ->get(['id', 'title_en', 'title_ne']),
            'passages' => QuestionPassage::where('is_active', true)
                ->where(fn ($q) => $q->where('created_by', $user->id)
                    ->orWhereIn('organization_id', $user->activeOrganizations()->pluck('organizations.id')))
                ->when($user->can('questions.view'), fn ($q) => $q->orWhereRaw('1=1'))
                ->latest()->limit(200)->get(['id', 'title_en', 'title_ne', 'body_en', 'body_ne']),
            'organizations' => $user->activeOrganizations()->get(['organizations.id', 'organizations.name'])
                ->map(fn ($o) => ['id' => $o->id, 'name' => $o->name])->all(),
            'tags' => Tag::orderBy('name_en')->pluck('name_en')->all(),
        ];
    }
}
