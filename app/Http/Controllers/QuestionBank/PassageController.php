<?php

namespace App\Http\Controllers\QuestionBank;

use App\Http\Controllers\Controller;
use App\Models\QuestionPassage;
use App\Policies\QuestionPolicy;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PassageController extends Controller
{
    public function __construct(private QuestionPolicy $policy, private AuditLogger $audit) {}

    private function portal(Request $request): string
    {
        return str_starts_with((string) $request->route()?->getName(), 'teacher.') ? 'teacher' : 'admin';
    }

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user->can('questions.create') || $user->can('questions.view'), 403);

        $query = QuestionPassage::query()->withCount('questions')->with('creator');
        if (! $user->can('questions.view')) {
            $query->where(fn ($q) => $q->where('created_by', $user->id)
                ->orWhereIn('organization_id', $user->activeOrganizations()->pluck('organizations.id')));
        }
        if ($request->filled('search')) {
            $s = $request->string('search');
            $query->where(fn ($q) => $q->where('title_en', 'like', "%{$s}%")->orWhere('title_ne', 'like', "%{$s}%")
                ->orWhere('body_en', 'like', "%{$s}%")->orWhere('body_ne', 'like', "%{$s}%"));
        }
        $passages = $query->latest()->paginate(20)->withQueryString();

        return Inertia::render('QuestionBank/Passages', [
            'portal' => $this->portal($request),
            'passages' => [
                'data' => collect($passages->items())->map(fn (QuestionPassage $p) => [
                    ...$p->only(['id', 'title_en', 'title_ne', 'body_en', 'body_ne', 'source_title', 'source_url', 'organization_id', 'is_active']),
                    'questions_count' => $p->questions_count,
                    'owner' => $p->creator?->name,
                    'can_update' => $this->policy->updatePassage($user, $p),
                ])->all(),
                'links' => $passages->linkCollection()->all(),
                'total' => $passages->total(),
            ],
            'filters' => $request->only(['search']),
            'organizations' => $user->activeOrganizations()->get(['organizations.id', 'organizations.name'])
                ->map(fn ($o) => ['id' => $o->id, 'name' => $o->name])->all(),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->can('questions.create'), 403);
        $data = $this->validated($request);
        $passage = QuestionPassage::create([...$data, 'created_by' => $request->user()->id]);
        $this->audit->log('questions.passage_created', $request->user(), $passage);

        if ($request->wantsJson()) {
            return response()->json(['passage' => $passage->only(['id', 'title_en', 'title_ne', 'body_en', 'body_ne'])]);
        }

        return back()->with('success', 'Passage created.');
    }

    public function update(Request $request, QuestionPassage $passage)
    {
        abort_unless($this->policy->updatePassage($request->user(), $passage), 403);
        $passage->update($this->validated($request));
        $this->audit->log('questions.passage_updated', $request->user(), $passage);

        return back()->with('success', 'Passage updated.');
    }

    public function destroy(Request $request, QuestionPassage $passage)
    {
        abort_unless($this->policy->updatePassage($request->user(), $passage), 403);
        $passage->delete();
        $this->audit->log('questions.passage_deleted', $request->user(), $passage);

        return back()->with('success', 'Passage moved to trash.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title_en' => ['nullable', 'string', 'max:255'],
            'title_ne' => ['nullable', 'string', 'max:255'],
            'body_en' => ['nullable', 'string', 'max:20000'],
            'body_ne' => ['nullable', 'string', 'max:20000'],
            'source_title' => ['nullable', 'string', 'max:255'],
            'source_url' => ['nullable', 'url', 'max:2048'],
            'organization_id' => ['nullable', 'exists:organizations,id'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        if (trim((string) ($data['body_en'] ?? '')) === '' && trim((string) ($data['body_ne'] ?? '')) === '') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'body_en' => 'Passage body is required in at least one language.',
            ]);
        }
        if (! empty($data['organization_id']) && ! $request->user()->isCentralAdmin()
            && ! $request->user()->belongsToOrganization((int) $data['organization_id'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'organization_id' => 'You are not an active member of that organization.',
            ]);
        }
        $data['is_active'] = $data['is_active'] ?? true;

        return $data;
    }
}
