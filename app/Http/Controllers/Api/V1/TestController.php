<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Examination\AttemptService;
use App\Domain\Examination\EvaluationService;
use App\Domain\Examination\ResultService;
use App\Http\Controllers\Api\V1\Concerns\StudentQueries;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ApiPresenter;
use App\Models\AttemptQuestion;
use App\Models\ExamAttempt;
use App\Models\ExamTest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;

class TestController extends Controller
{
    use StudentQueries;

    public function __construct(
        private AttemptService $attempts,
        private EvaluationService $evaluation,
        private ResultService $results,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $page = $this->visibleTests($user)
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($x) => $x
                ->where('title_en', 'like', '%'.$request->search.'%')
                ->orWhere('title_ne', 'like', '%'.$request->search.'%')))
            ->when($request->filled('type'), fn ($q) => $q->where('test_type', $request->type))
            ->when($request->boolean('free'), fn ($q) => $q->where('access_type', 'free'))
            ->with(['category'])->withCount('testQuestions')
            ->latest('published_at')->latest('id')
            ->paginate(ApiPresenter::perPage($request->input('per_page')));

        return ApiPresenter::paginated($page, fn (ExamTest $t) => ApiPresenter::test($t, $user));
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $user = $request->user();
        $test = $this->visibleTests($user)->where('slug', $slug)
            ->with(['category'])->withCount('testQuestions')->first();
        if (! $test) {
            return ApiPresenter::error('Test not found.', 404);
        }

        $submitted = ExamAttempt::where('user_id', $user->id)->where('exam_test_id', $test->id)
            ->whereIn('status', ['submitted', 'auto_submitted'])->whereNotNull('result_released_at');
        $inProgress = ExamAttempt::where('user_id', $user->id)->where('exam_test_id', $test->id)
            ->where('status', 'in_progress')->first();

        $data = ApiPresenter::test($test, $user);
        // Instruction fields for the pre-test screen. Never any answers:
        // this payload is built from the test row only.
        $data['instructions'] = $test->instructions_en;
        $data['instructions_en'] = $test->instructions_en;
        $data['instructions_ne'] = $test->instructions_ne;
        $data['passing_marks'] = $test->passing_marks !== null ? (float) $test->passing_marks : null;
        $data['passing_percentage'] = $test->passing_percentage !== null ? (float) $test->passing_percentage : null;
        $data['negative_marking_mode'] = $test->negative_marking_mode;
        $data['negative_marks'] = $test->negative_marks_global !== null
            ? (float) $test->negative_marks_global : null;
        $data['attempts_max'] = $data['max_attempts'];
        $data['attempts_limit'] = $data['max_attempts'];
        $data['available'] = $data['is_available'];
        $data['availability'] = [
            'is_available' => $data['is_available'],
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'],
        ];
        $data['best_score'] = ($best = (clone $submitted)->max('score')) !== null ? (float) $best : null;
        $data['best_percentage'] = ($bestPct = (clone $submitted)->max('percentage')) !== null ? (float) $bestPct : null;
        $data['in_progress_attempt_id'] = $inProgress?->id;

        return ApiPresenter::ok($data);
    }

    /**
     * Own attempt history (Mobile Phase 6), newest first. Score and
     * percentage stay null until the result is released.
     */
    public function attempts(Request $request): JsonResponse
    {
        $page = ExamAttempt::where('user_id', $request->user()->id)
            ->when($request->filled('status'),
                fn ($q) => $q->where('status', $request->input('status')))
            ->with(['test:id,slug,title_en,title_ne'])
            ->orderByDesc('submitted_at')->orderByDesc('id')
            ->paginate(ApiPresenter::perPage($request->input('per_page')));

        return ApiPresenter::paginated($page, function (ExamAttempt $a) {
            $released = $a->result_released_at !== null;

            return [
                'id' => $a->id,
                'test' => $a->test ? [
                    'id' => $a->test->id,
                    'slug' => $a->test->slug,
                    'title' => $a->test->title_en,
                    'title_en' => $a->test->title_en,
                    'title_ne' => $a->test->title_ne,
                ] : null,
                'test_slug' => $a->test?->slug,
                'test_title' => $a->test?->title_en,
                'attempt_number' => (int) $a->attempt_number,
                'status' => $a->status,
                'result_released' => $released,
                'score' => $released && $a->score !== null ? (float) $a->score : null,
                'percentage' => $released && $a->percentage !== null ? (float) $a->percentage : null,
                'total_marks' => (float) $a->total_marks,
                'passed' => $released ? $a->passed : null,
                'started_at' => $a->started_at?->toIso8601String(),
                'submitted_at' => $a->submitted_at?->toIso8601String(),
            ];
        });
    }

    /** Start or resume an attempt (AttemptService enforces all rules). */
    public function startAttempt(Request $request, string $slug): JsonResponse
    {
        $user = $request->user();
        $test = ExamTest::where('slug', $slug)->first();
        if (! $test || $test->status !== 'published' || ! $test->published_version_id) {
            return ApiPresenter::error('Test not found.', 404);
        }

        try {
            $attempt = $this->attempts->start($user, $test, $request);
        } catch (HttpException $e) {
            return ApiPresenter::error($e->getMessage(), $e->getStatusCode(),
                $test->access_type === 'paid' && $e->getStatusCode() === 403
                    ? ['checkout_url' => url('/student/cart')] : []);
        }

        return ApiPresenter::ok($this->attemptPayload($attempt));
    }

    /**
     * Bulk save. Body: {answers:{qid:[option_ids]|value|{mapping}},
     * marked:[qid], time_spent:{qid:seconds}}. qid = attempt_question
     * id from the start payload. Revision-safe via AttemptService
     * (each row saved at its current server revision).
     */
    public function saveAnswers(Request $request, int $id): JsonResponse
    {
        $attempt = $this->ownAttempt($request, $id);
        if ($attempt instanceof JsonResponse) {
            return $attempt;
        }
        $data = $request->validate([
            'answers' => ['nullable', 'array'],
            'marked' => ['nullable', 'array'],
            'marked.*' => ['integer'],
            'time_spent' => ['nullable', 'array'],
        ]);
        $answers = $data['answers'] ?? [];
        $markedProvided = array_key_exists('marked', $data) && $data['marked'] !== null;
        $markedSet = array_map('intval', $data['marked'] ?? []);
        $timeSpent = $data['time_spent'] ?? [];

        $rows = $attempt->questions()->get()->keyBy('id');
        $revisions = [];

        try {
            foreach ($rows as $aq) {
                $hasAnswer = array_key_exists((string) $aq->id, $answers) || array_key_exists($aq->id, $answers);
                $marked = $markedProvided ? in_array($aq->id, $markedSet, true) : (bool) $aq->is_marked_for_review;
                $time = (int) ($timeSpent[(string) $aq->id] ?? $timeSpent[$aq->id] ?? $aq->time_spent_seconds ?? 0);
                if (! $hasAnswer && $marked === (bool) $aq->is_marked_for_review
                    && $time <= (int) ($aq->time_spent_seconds ?? 0)) {
                    continue;
                }
                $answer = $hasAnswer
                    ? $this->normalizeAnswer($aq, $answers[(string) $aq->id] ?? $answers[$aq->id] ?? null)
                    : $aq->answer;
                if ($answer instanceof JsonResponse) {
                    return $answer;
                }
                $fresh = AttemptQuestion::findOrFail($aq->id);
                $saved = $this->attempts->saveAnswer(
                    $attempt, $fresh, $answer, $marked,
                    (int) $fresh->client_revision, $request, $time);
                $revisions[$aq->id] = (int) $saved->client_revision;
                $aq->forceFill($saved->only(['answer', 'is_marked_for_review', 'time_spent_seconds', 'client_revision']));
            }
        } catch (HttpException $e) {
            $message = $e->getMessage();
            if ($e->getStatusCode() === 409 && str_starts_with($message, '{')) {
                $decoded = json_decode($message, true);

                return ApiPresenter::error($decoded['message'] ?? 'Stale revision', 409, $decoded);
            }

            return ApiPresenter::error($message, $e->getStatusCode());
        }

        $attempt->refresh();

        return ApiPresenter::ok([
            'saved' => true,
            'attempt_id' => $attempt->id,
            'server_time' => now()->toIso8601String(),
            'expires_at' => $attempt->expires_at->toIso8601String(),
            'remaining_seconds' => max(0, (int) now()->diffInSeconds($attempt->expires_at, false)),
            'revisions' => (object) $revisions,
            'answers' => (object) $this->answersMap($attempt),
            'marked' => $attempt->questions()->where('is_marked_for_review', true)->pluck('id')
                ->map(fn ($i) => (int) $i)->values()->all(),
        ]);
    }

    /** Idempotent submit -> result (score hidden until result release). */
    public function submitAttempt(Request $request, int $id): JsonResponse
    {
        $attempt = $this->ownAttempt($request, $id);
        if ($attempt instanceof JsonResponse) {
            return $attempt;
        }
        $data = $request->validate(['idempotency_key' => ['nullable', 'string', 'max:100']]);

        $done = $this->attempts->submit($attempt,
            $data['idempotency_key'] ?? $request->header('Idempotency-Key'), $request);

        return ApiPresenter::ok($this->resultPayload($done));
    }

    /** Fetch a submitted attempt's result (same shape as submit). */
    public function attemptResult(Request $request, int $id): JsonResponse
    {
        $attempt = $this->ownAttempt($request, $id);
        if ($attempt instanceof JsonResponse) {
            return $attempt;
        }
        if (! $attempt->isTerminal()) {
            return ApiPresenter::error('This attempt has not been submitted yet.', 409, [
                'attempt_id' => $attempt->id,
                'status' => $attempt->status,
                'result_released' => false,
            ]);
        }

        return ApiPresenter::ok($this->resultPayload($attempt));
    }

    private function resultPayload(ExamAttempt $done): array
    {
        $this->results->maybeRelease($done);
        $done->refresh();

        if (! $done->result_released_at) {
            return [
                'attempt_id' => $done->id,
                'status' => $done->status,
                'result_released' => false,
                'message' => 'Attempt submitted. The result will be released by the examiner.',
                'score' => null, 'total_marks' => (float) $done->total_marks,
                'percentage' => null, 'correct' => null, 'incorrect' => null,
                'unattempted' => null, 'passed' => null,
                'subject_breakdown' => [], 'rank' => null, 'percentile' => null,
                'total_students' => null, 'submitted_at' => $done->submitted_at?->toIso8601String(),
            ];
        }

        $breakdown = collect($this->evaluation->subjectAnalysis($done))->map(function ($row) {
            $attempted = $row['correct'] + $row['incorrect'];
            $count = $attempted + $row['unattempted'];

            return [
                'subject' => $row['subject_en'],
                'subject_en' => $row['subject_en'],
                'subject_ne' => $row['subject_ne'],
                'subject_id' => $row['subject_id'],
                'correct' => $row['correct'],
                'incorrect' => $row['incorrect'],
                'unattempted' => $row['unattempted'],
                'total' => $count,
                'total_marks' => (float) $row['total'],
                'obtained' => (float) $row['obtained'],
                'accuracy' => $attempted > 0 ? round($row['correct'] / $attempted * 100, 1) : null,
            ];
        })->values()->all();

        $rank = $this->results->rankAndPercentile($done);

        return [
            'attempt_id' => $done->id,
            'status' => $done->status,
            'result_released' => true,
            'score' => $done->score !== null ? (float) $done->score : null,
            'total_marks' => (float) $done->total_marks,
            'percentage' => $done->percentage !== null ? (float) $done->percentage : null,
            'correct' => (int) $done->correct_count,
            'incorrect' => (int) $done->incorrect_count,
            'unattempted' => (int) $done->unattempted_count,
            'passed' => $done->passed,
            'subject_breakdown' => $breakdown,
            'rank' => $rank['rank'],
            'percentile' => $rank['percentile'],
            'total_students' => $rank['total_students'],
            'submitted_at' => $done->submitted_at?->toIso8601String(),
        ];
    }

    // ------------------------------------------- signed question images

    public function questionImage(int $attempt, int $attemptQuestion, int $index)
    {
        $aq = AttemptQuestion::where('exam_attempt_id', $attempt)->findOrFail($attemptQuestion);
        $path = $aq->snapshot['images'][$index]['path'] ?? null;
        abort_unless($path && Storage::disk('private')->exists($path), 404);

        return Storage::disk('private')->response($path);
    }

    public function optionImage(int $attempt, int $attemptQuestion, int $key)
    {
        $aq = AttemptQuestion::where('exam_attempt_id', $attempt)->findOrFail($attemptQuestion);
        $path = collect($aq->snapshot['options'] ?? [])->firstWhere('key', $key)['image_path'] ?? null;
        abort_unless($path && Storage::disk('private')->exists($path), 404);

        return Storage::disk('private')->response($path);
    }

    // ------------------------------------------------------------- helpers

    private function ownAttempt(Request $request, int $id): ExamAttempt|JsonResponse
    {
        $attempt = ExamAttempt::find($id);
        if (! $attempt) {
            return ApiPresenter::error('Attempt not found.', 404);
        }
        if ($attempt->user_id !== $request->user()->id) {
            $this->attempts->logEvent($attempt, 'unauthorized_access', $request,
                ['by' => $request->user()->id]);

            return ApiPresenter::error('This attempt belongs to another student.', 403);
        }

        return $attempt;
    }

    private function attemptPayload(ExamAttempt $attempt): array
    {
        $attempt->loadMissing(['test', 'questions']);
        $test = $attempt->test;

        return [
            'attempt_id' => $attempt->id,
            'id' => $attempt->id,
            'status' => $attempt->status,
            'test' => $test ? [
                'id' => $test->id, 'slug' => $test->slug,
                'title' => $test->title_en, 'title_en' => $test->title_en, 'title_ne' => $test->title_ne,
            ] : null,
            'started_at' => $attempt->started_at->toIso8601String(),
            'expires_at' => $attempt->expires_at->toIso8601String(),
            'server_time' => now()->toIso8601String(),
            'duration_seconds' => max(0, (int) now()->diffInSeconds($attempt->expires_at, false)),
            'total_marks' => (float) $attempt->total_marks,
            'questions' => $attempt->questions->map(
                fn (AttemptQuestion $aq) => ApiPresenter::attemptQuestion($aq))->values()->all(),
            'answers' => (object) $this->answersMap($attempt),
            'marked' => $attempt->questions->where('is_marked_for_review', true)
                ->pluck('id')->map(fn ($i) => (int) $i)->values()->all(),
        ];
    }

    /** @return array<int, mixed> qid => contract answer value (answered only) */
    private function answersMap(ExamAttempt $attempt): array
    {
        $map = [];
        foreach ($attempt->questions()->get() as $aq) {
            $value = ApiPresenter::answerValue($aq->answer);
            if ($value !== null && $value !== []) {
                $map[$aq->id] = $value;
            }
        }

        return $map;
    }

    /** Contract value -> stored answer shape; validates option keys. */
    private function normalizeAnswer(AttemptQuestion $aq, mixed $value): array|JsonResponse|null
    {
        if ($value === null || $value === [] || $value === '') {
            return null;
        }
        $type = $aq->snapshot['type'] ?? null;

        if (is_array($value) && array_key_exists('mapping', $value)) {
            return ['mapping' => array_map('intval', (array) $value['mapping'])];
        }
        if (is_array($value) && array_key_exists('selected', $value)) {
            $value = $value['selected'];
        }
        if (is_array($value) && array_key_exists('value', $value)) {
            $value = $value['value'];
        }

        if ($type === 'numerical') {
            if (! is_numeric($value)) {
                return ApiPresenter::error('Numerical answer must be a number.', 422, [
                    'errors' => ['answers' => ['Numerical answer must be a number.']],
                ]);
            }

            return ['value' => $value + 0];
        }
        if ($type === 'matching') {
            if (! is_array($value)) {
                return ApiPresenter::error('Matching answer must be an object of left:right pairs.', 422, [
                    'errors' => ['answers' => ['Matching answer must be an object of left:right pairs.']],
                ]);
            }

            return ['mapping' => array_map('intval', $value)];
        }

        // Choice types: list of option ids (snapshot keys).
        $selected = array_values(array_unique(array_map('intval', (array) $value)));
        $validKeys = collect($aq->snapshot['options'] ?? [])->pluck('key')->map(fn ($k) => (int) $k)->all();
        if (array_diff($selected, $validKeys) !== []) {
            return ApiPresenter::error('Invalid option for question '.$aq->id.'.', 422, [
                'errors' => ['answers' => ['Invalid option for question '.$aq->id.'.']],
            ]);
        }

        return $selected === [] ? null : ['selected' => $selected];
    }
}
