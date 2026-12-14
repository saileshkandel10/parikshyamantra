<?php
namespace App\Http\Controllers\AI;

use App\Domain\AI\AiService;
use App\Domain\AI\AiSettings;
use App\Domain\AI\AssistantService;
use App\Domain\AI\QuestionGeneratorService;
use App\Domain\AI\StudyPlannerService;
use App\Domain\AI\SummarizerService;
use App\Domain\Analytics\AdminAnalyticsService;
use App\Domain\Analytics\TeacherAnalyticsService;
use App\Domain\Examination\ResultService;
use App\Domain\Student\RecommendationService;
use App\Domain\Student\StudentAnalyticsService;
use App\Http\Controllers\Controller;
use App\Models\AiConversation;
use App\Models\AiSummary;
use App\Models\AttemptQuestion;
use App\Models\Examination;
use App\Models\Question;
use App\Models\QuestionExplanationDraft;
use App\Models\StudentExamGoal;
use App\Models\StudyMaterial;
use App\Models\StudyPlan;
use App\Models\StudyPlanTask;
use App\Models\Subject;
use App\Models\Topic;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Phase 11 — analytics pages + AI learning tools. */
class AnalyticsAiController extends Controller
{
    public function __construct(
        private StudentAnalyticsService $studentAnalytics,
        private TeacherAnalyticsService $teacherAnalytics,
        private AdminAnalyticsService $adminAnalytics,
        private AiService $ai,
        private AssistantService $assistant,
        private SummarizerService $summarizer,
        private StudyPlannerService $planner,
        private QuestionGeneratorService $generator,
        private RecommendationService $recommendations,
    ) {}

    private function days(Request $r): ?int
    {
        $range = $r->query('range', 'all');
        return in_array($range, ['7', '30', '90'], true) ? (int) $range : null;
    }

    // ---------------------------------------------------------- analytics
    public function studentAnalytics(Request $r)
    {
        $days = $this->days($r);
        return Inertia::render('Student/Analytics', [
            'summary' => $this->studentAnalytics->summary($r->user()),
            'overallAccuracy' => $this->studentAnalytics->overallAccuracy($r->user()),
            'scoreTrend' => $this->studentAnalytics->scoreTrend($r->user()),
            'subjectPerformance' => $this->studentAnalytics->subjectPerformance($r->user()),
            'difficultyPerformance' => $this->studentAnalytics->difficultyPerformance($r->user()),
            'detailed' => $this->studentAnalytics->detailed($r->user(), $days),
            'revisionDue' => $this->studentAnalytics->revisionDue($r->user()),
            'recommendations' => $this->recommendationCards($r),
            'range' => $r->query('range', 'all'),
        ]);
    }

    public function studentAnalyticsExport(Request $r)
    {
        $d = $this->studentAnalytics->detailed($r->user(), $this->days($r));
        return response()->streamDownload(function () use ($d) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['section', 'label', 'attempted', 'correct', 'accuracy_percent', 'marks', 'obtained', 'avg_time_seconds', 'negative_loss']);
            foreach (['subjects', 'topics', 'difficulty'] as $section) {
                foreach ($d[$section] as $row) {
                    fputcsv($out, [$section, $row['label'], $row['attempted'], $row['correct'], $row['accuracy'],
                        $row['marks'], $row['obtained'], $row['avg_time_seconds'], $row['negative_loss']]);
                }
            }
            fclose($out);
        }, 'my-analytics.csv', ['Content-Type' => 'text/csv']);
    }

    private function recommendationCards(Request $r): array
    {
        $recs = $this->recommendations->forUser($r->user(), 4);
        $map = fn ($rows, $url) => collect($rows)->map(fn ($x) => [
            'title' => $x['item']->title_en ?? 'Item', 'reason' => $x['reason'], 'url' => $url($x['item']),
        ])->values()->all();
        return [
            'courses' => $map($recs['courses'], fn ($c) => '/student/courses/' . $c->id),
            'tests' => $map($recs['tests'], fn ($t) => '/student/tests/' . $t->id),
            'materials' => $map($recs['materials'], fn ($m) => '/resources/' . $m->slug),
        ];
    }

    public function teacherAnalytics(Request $r)
    {
        return Inertia::render('Teacher/Analytics', [
            'analytics' => $this->teacherAnalytics->forTeacher($r->user(), $this->days($r)),
            'range' => $r->query('range', 'all'),
        ]);
    }

    public function adminAnalytics(Request $r)
    {
        abort_unless($r->user()->can('analytics.view'), 403);
        $days = $this->days($r) ?? 30;
        return Inertia::render('Admin/Analytics', [
            'analytics' => $this->adminAnalytics->overview($days, $r->user()->can('finance.view')),
            'canRevenue' => $r->user()->can('finance.view'),
            'range' => (string) $days,
        ]);
    }

    public function adminAnalyticsExport(Request $r)
    {
        abort_unless($r->user()->can('analytics.view'), 403);
        $a = $this->adminAnalytics->overview($this->days($r) ?? 30, $r->user()->can('finance.view'));
        return response()->streamDownload(function () use ($a) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['metric', 'value']);
            foreach ($a['summary'] as $k => $v) fputcsv($out, [$k, $v]);
            fputcsv($out, []);
            fputcsv($out, ['date', 'registrations']);
            foreach ($a['registrations_trend'] as $row) fputcsv($out, [$row['date'], $row['count']]);
            fputcsv($out, []);
            fputcsv($out, ['date', 'attempts', 'avg_score']);
            foreach ($a['attempts_trend'] as $row) fputcsv($out, [$row['date'], $row['count'], $row['avg_score']]);
            if ($a['revenue']) {
                fputcsv($out, []);
                fputcsv($out, ['date', 'revenue', 'orders']);
                foreach ($a['revenue']['trend'] as $row) fputcsv($out, [$row['date'], $row['total'], $row['orders']]);
            }
            fclose($out);
        }, 'admin-analytics.csv', ['Content-Type' => 'text/csv']);
    }

    // ---------------------------------------------------------- assistant
    public function assistantPage(Request $r)
    {
        $conversations = AiConversation::where('user_id', $r->user()->id)->latest()->limit(20)->get();
        $current = null;
        if ($r->query('conversation')) {
            $current = AiConversation::where('user_id', $r->user()->id)->with('messages')
                ->find($r->query('conversation'));
        }
        $current ??= $conversations->first()?->load('messages');
        return Inertia::render('Student/Assistant', [
            'mode' => $this->ai->mode(), 'modeLabel' => $this->ai->modeLabel(),
            'disclaimer' => config('ai.disclaimer'),
            'conversations' => $conversations,
            'conversation' => $current,
            'context' => $this->assistant->context($r->user()),
        ]);
    }

    public function assistantSend(Request $r)
    {
        abort_unless($r->user()->can('ai.use'), 403);
        $data = $r->validate(['message' => 'required|string|max:4000', 'conversation_id' => 'nullable|integer']);
        $conversation = ($data['conversation_id'] ?? null)
            ? AiConversation::where('user_id', $r->user()->id)->findOrFail($data['conversation_id'])
            : AiConversation::create(['user_id' => $r->user()->id,
                'title' => mb_substr($data['message'], 0, 80)]);
        $conversation->messages()->create(['role' => 'user', 'content' => $data['message']]);
        try {
            $this->assistant->reply($r->user(), $conversation, $data['message']);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        return redirect()->route('student.assistant', ['conversation' => $conversation->id]);
    }

    public function assistantNew(Request $r)
    {
        $c = AiConversation::create(['user_id' => $r->user()->id, 'title' => 'New conversation']);
        return redirect()->route('student.assistant', ['conversation' => $c->id]);
    }

    // ---------------------------------------------------------- summaries
    public function summariesPage(Request $r)
    {
        return Inertia::render('Student/Summaries', [
            'mode' => $this->ai->mode(), 'modeLabel' => $this->ai->modeLabel(),
            'disclaimer' => config('ai.disclaimer'),
            'summaries' => AiSummary::where('user_id', $r->user()->id)->latest()->limit(20)->get(),
            'materials' => StudyMaterial::where('status', 'published')->orderBy('title_en')->limit(100)
                ->get(['id', 'title_en', 'access_level']),
        ]);
    }

    public function summarize(Request $r)
    {
        abort_unless($r->user()->can('ai.use'), 403);
        $data = $r->validate([
            'title' => 'nullable|string|max:200',
            'text' => 'nullable|string|max:30000',
            'study_material_id' => 'nullable|integer|exists:study_materials,id',
            'file' => 'nullable|file|mimes:txt,md,pdf|max:5120',
        ]);
        $text = trim((string) ($data['text'] ?? ''));
        $sourceType = 'text';
        if (!empty($data['study_material_id'])) {
            $material = StudyMaterial::findOrFail($data['study_material_id']);
            // Only summarize materials the user may access.
            abort_unless($this->canAccessMaterial($r, $material), 403);
            $text = trim(($material->description_en ?? '') . "\n" . ($material->body_en ?? $material->content_en ?? ''));
            if (mb_strlen($text) < 100) {
                return back()->with('error', 'This material has no readable text to summarize. Paste the text instead.');
            }
            $sourceType = 'material';
            $data['title'] = $data['title'] ?: $material->title_en;
        }
        if ($r->hasFile('file')) {
            $file = $r->file('file');
            $text = $file->getClientOriginalExtension() === 'pdf'
                ? $this->extractPdfText($file->getRealPath())
                : (string) file_get_contents($file->getRealPath());
            if (mb_strlen(trim($text)) < 50) {
                return back()->with('error', 'Could not extract readable text from that file.');
            }
            $data['title'] = $data['title'] ?: $file->getClientOriginalName();
        }
        if (mb_strlen($text) < 100) {
            return back()->with('error', 'Please provide at least a paragraph of notes to summarize.');
        }
        try {
            $result = $this->summarizer->summarize($r->user(), $text);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        AiSummary::create([
            'user_id' => $r->user()->id,
            'title' => $data['title'] ?: 'Untitled summary',
            'source_type' => $sourceType,
            'study_material_id' => $data['study_material_id'] ?? null,
            'source_text' => mb_substr($text, 0, 30000),
            'summary' => $result['summary'], 'key_points' => $result['key_points'],
            'flashcards' => $result['flashcards'], 'self_check' => $result['self_check'],
            'mode' => $result['mode'],
        ]);
        return back()->with('success', 'Summary created (' . $result['mode'] . ' mode).');
    }

    private function canAccessMaterial(Request $r, StudyMaterial $material): bool
    {
        if ($material->status !== 'published') return false;
        $level = $material->effectiveAccessLevel();
        if (in_array($level, ['free', 'registered'], true)) return true;
        return app(\App\Domain\Finance\EntitlementService::class)->hasMaterialAccess($r->user(), $material);
    }

    /** Minimal PDF text extraction (uncompressed + FlateDecode streams). */
    private function extractPdfText(string $path): string
    {
        $raw = (string) file_get_contents($path);
        $text = '';
        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $raw, $m)) {
            foreach ($m[1] as $stream) {
                $decoded = @gzuncompress($stream);
                $content = $decoded !== false ? $decoded : $stream;
                if (preg_match_all('/\((?:\\\\.|[^\\\\()])*\)\s*Tj/', $content, $t)) {
                    foreach ($t[0] as $chunk) {
                        $inner = substr($chunk, 1, strrpos($chunk, ')') - 1);
                        $text .= stripcslashes($inner) . ' ';
                    }
                }
            }
        }
        return trim(preg_replace('/\s+/', ' ', $text));
    }

    // ---------------------------------------------------------- planner
    public function plannerPage(Request $r)
    {
        $plan = StudyPlan::where('user_id', $r->user()->id)->where('status', 'active')
            ->with(['tasks.subject:id,name_en', 'tasks.topic:id,name_en', 'examination:id,name_en'])->latest()->first();
        $goal = StudentExamGoal::where('user_id', $r->user()->id)->orderByDesc('is_primary')->first();
        return Inertia::render('Student/Planner', [
            'plan' => $plan,
            'progress' => $plan ? $this->planner->progress($plan) : null,
            'examinations' => Examination::where('is_active', true)->orderBy('name_en')->limit(100)->get(['id', 'name_en']),
            'goal' => $goal ? ['examination_id' => $goal->examination_id,
                'target_date' => $goal->target_date?->toDateString()] : null,
            'revisionDue' => $this->studentAnalytics->revisionDue($r->user()),
            'recommendations' => $this->recommendationCards($r),
        ]);
    }

    public function plannerGenerate(Request $r)
    {
        abort_unless($r->user()->can('ai.use'), 403);
        $data = $r->validate([
            'examination_id' => 'nullable|integer|exists:examinations,id',
            'target_date' => 'required|date|after:today',
            'daily_minutes' => 'required|integer|min:15|max:720',
        ]);
        try {
            $this->planner->generate($r->user(), $data['examination_id'] ?? null, $data['target_date'], $data['daily_minutes']);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', 'Study plan generated.');
    }

    public function plannerTaskUpdate(Request $r, StudyPlanTask $task)
    {
        abort_unless($task->plan->user_id === $r->user()->id, 403);
        $data = $r->validate(['status' => 'required|in:pending,done,skipped']);
        $task->update(['status' => $data['status'],
            'completed_at' => $data['status'] === 'done' ? now() : null]);
        return back();
    }

    // ------------------------------------------------- question generation
    public function aiQuestionsPage(Request $r, string $portal = 'teacher')
    {
        abort_unless($r->user()->can('ai.generate-questions'), 403);
        return Inertia::render('Teacher/AiQuestions', [
            'portal' => $portal,
            'mode' => $this->ai->mode(), 'modeLabel' => $this->ai->modeLabel(),
            'disclaimer' => config('ai.disclaimer'),
            'subjects' => Subject::orderBy('name_en')->get(['id', 'name_en']),
            'topics' => Topic::orderBy('name_en')->limit(500)->get(['id', 'name_en', 'subject_id']),
            'drafts' => session('ai_drafts'),
            'draftInput' => session('ai_draft_input'),
            'explanationDrafts' => QuestionExplanationDraft::where('status', 'pending')
                ->when(!$r->user()->can('questions.review'), fn ($q) => $q->where('created_by', $r->user()->id))
                ->with('question.translations', 'creator:id,name')->latest()->limit(20)->get(),
            'myQuestions' => Question::where('created_by', $r->user()->id)->latest()->limit(30)
                ->with('translations')->get(['id', 'status', 'source', 'ai_review_required', 'created_at']),
        ]);
    }

    public function aiQuestionsGenerate(Request $r)
    {
        abort_unless($r->user()->can('ai.generate-questions'), 403);
        $data = $r->validate([
            'subject_id' => 'required|integer|exists:subjects,id',
            'topic_id' => 'nullable|integer|exists:topics,id',
            'type' => 'required|in:single_choice,multiple_select,true_false',
            'difficulty' => 'required|in:easy,medium,hard,expert',
            'count' => 'required|integer|min:1|max:20',
            'source_text' => 'nullable|string|max:20000',
        ]);
        try {
            $drafts = $this->generator->generate($r->user(), $data);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with(['ai_drafts' => $drafts, 'ai_draft_input' => $data,
            'success' => count($drafts) . ' draft(s) generated for preview. Nothing is published — review before saving.']);
    }

    public function aiQuestionsSave(Request $r)
    {
        abort_unless($r->user()->can('ai.generate-questions'), 403);
        $data = $r->validate([
            'input' => 'required|array',
            'input.subject_id' => 'required|integer|exists:subjects,id',
            'input.topic_id' => 'nullable|integer',
            'input.type' => 'required|in:single_choice,multiple_select,true_false',
            'input.difficulty' => 'required|in:easy,medium,hard,expert',
            'drafts' => 'required|array|min:1|max:20',
        ]);
        $saved = $this->generator->saveDrafts($r->user(), $data['input'], $data['drafts']);
        return back()->with('success', count($saved) . ' AI draft question(s) saved as DRAFT with review required. '
            . 'They must pass the normal review workflow before publication.');
    }

    // ------------------------------------------------- explanation drafts
    public function explanationGenerate(Request $r, Question $question)
    {
        abort_unless($r->user()->can('ai.use') && ($r->user()->can('questions.review') || $question->created_by === $r->user()->id), 403);
        $question->load('translations', 'options.translations');
        $stem = $question->stem('en') ?? $question->stem('ne') ?? '';
        $correct = $question->options->where('is_correct', true)
            ->map(fn ($o) => $o->translations->firstWhere('locale', 'en')?->body)->filter()->implode(', ');
        if ($this->ai->configured()) {
            try {
                $text = $this->ai->chat($r->user(), 'explanations', [
                    ['role' => 'system', 'content' => 'Explain exam answers clearly. Never claim this is an official government answer.'],
                    ['role' => 'user', 'content' => "Question: {$stem}\nCorrect answer: {$correct}\nWrite a clear explanation for students."],
                ]);
            } catch (\RuntimeException $e) {
                return back()->with('error', $e->getMessage());
            }
            $mode = 'ai';
        } else {
            $this->ai->logBasic($r->user(), 'explanations', $stem);
            $text = "The correct answer is: {$correct}. (Basic-mode draft — a reviewer must write/verify the full explanation before approval.)";
            $mode = 'basic';
        }
        QuestionExplanationDraft::create([
            'question_id' => $question->id, 'created_by' => $r->user()->id,
            'explanation_en' => $text, 'source' => $mode === 'ai' ? 'ai_generated' : 'basic_generated',
            'status' => 'pending',
        ]);
        return back()->with('success', 'Explanation draft created — it applies only after reviewer approval.');
    }

    public function explanationReview(Request $r, QuestionExplanationDraft $draft)
    {
        abort_unless($r->user()->can('questions.review') || $r->user()->isCentralAdmin(), 403);
        $data = $r->validate(['action' => 'required|in:approve,reject',
            'explanation_en' => 'nullable|string|max:5000', 'note' => 'nullable|string|max:500']);
        if ($data['action'] === 'approve') {
            $text = trim((string) ($data['explanation_en'] ?? $draft->explanation_en));
            abort_if($text === '', 422, 'Explanation text is required to approve.');
            $draft->question->translations()->updateOrCreate(['locale' => 'en'], ['explanation' => $text]);
            if ($draft->explanation_ne) {
                $draft->question->translations()->updateOrCreate(['locale' => 'ne'], ['explanation' => $draft->explanation_ne]);
            }
            $draft->update(['status' => 'approved', 'explanation_en' => $text,
                'reviewed_by' => $r->user()->id, 'reviewed_at' => now(), 'review_note' => $data['note'] ?? null]);
            return back()->with('success', 'Explanation approved and applied to the question.');
        }
        $draft->update(['status' => 'rejected', 'reviewed_by' => $r->user()->id,
            'reviewed_at' => now(), 'review_note' => $data['note'] ?? null]);
        return back()->with('success', 'Explanation draft rejected.');
    }

    /** Student "Explain this" — only after result + answer-key release. */
    public function explainAttemptQuestion(Request $r, AttemptQuestion $attemptQuestion, ResultService $results)
    {
        $attempt = $attemptQuestion->attempt;
        abort_unless($attempt->user_id === $r->user()->id, 403);
        abort_unless($attempt->isTerminal() && $attempt->result_released_at && $results->answerKeyReleased($attempt),
            403, 'Explanations are available only after the result and answer key are released.');
        $question = $attemptQuestion->question()->with('translations', 'options.translations')->first();
        $approved = $question?->stem('en') ? ($question->translations->firstWhere('locale', 'en')?->explanation) : null;
        if ($approved) {
            return response()->json(['explanation' => $approved, 'source' => 'approved',
                'disclaimer' => config('ai.disclaimer')]);
        }
        $stem = data_get($attemptQuestion->snapshot, 'translations.en.stem', '');
        $key = $attemptQuestion->key_override ?: $attemptQuestion->answer_key;
        if ($this->ai->configured()) {
            try {
                $text = $this->ai->chat($r->user(), 'explanations', [
                    ['role' => 'system', 'content' => 'Explain exam answers. Never claim an official government answer.'],
                    ['role' => 'user', 'content' => "Question: {$stem}\nAnswer key: " . json_encode($key) . "\nExplain why this is correct."],
                ]);
            } catch (\RuntimeException $e) {
                return response()->json(['error' => $e->getMessage()], 422);
            }
        } else {
            $this->ai->logBasic($r->user(), 'explanations', (string) $stem);
            $text = 'No approved explanation yet for this question. Review the released answer key and your course materials, '
                . 'or ask your teacher. (Basic mode — connect an AI key for generated explanations.)';
        }
        return response()->json(['explanation' => $text, 'source' => $this->ai->mode(),
            'disclaimer' => config('ai.disclaimer')]);
    }

    // ---------------------------------------------------------- AI settings
    public function aiSettingsPage(Request $r)
    {
        abort_unless($r->user()->can('ai.manage') || $r->user()->isCentralAdmin(), 403);
        $key = (string) config('ai.api_key');
        return Inertia::render('Admin/AiSettings', [
            'status' => [
                'configured' => $this->ai->configured(),
                'provider' => config('ai.provider'), 'model' => config('ai.model'),
                'base_url' => config('ai.base_url'),
                'key_masked' => $key !== '' ? substr($key, 0, 3) . '…' . substr($key, -4) : null,
                'mode_label' => $this->ai->modeLabel(),
            ],
            'features' => collect(AiSettings::FEATURES)
                ->mapWithKeys(fn ($f) => [$f => AiSettings::featureEnabled($f)])->all(),
            'daily_limit' => AiSettings::dailyLimit(),
            'usage_today' => \App\Models\AiUsageLog::whereDate('created_at', now()->toDateString())->count(),
            'usage_by_feature' => \App\Models\AiUsageLog::where('created_at', '>=', now()->subDays(30))
                ->selectRaw('feature, COUNT(*) as c, SUM(tokens_estimated) as tokens')->groupBy('feature')->get(),
        ]);
    }

    public function aiSettingsUpdate(Request $r)
    {
        abort_unless($r->user()->can('ai.manage') || $r->user()->isCentralAdmin(), 403);
        $data = $r->validate([
            'features' => 'required|array',
            'daily_limit' => 'required|integer|min:1|max:10000',
        ]);
        foreach (AiSettings::FEATURES as $f) {
            AiSettings::set('feature.' . $f, (bool) ($data['features'][$f] ?? false));
        }
        AiSettings::set('daily_user_limit', $data['daily_limit']);
        return back()->with('success', 'AI settings saved.');
    }
}
