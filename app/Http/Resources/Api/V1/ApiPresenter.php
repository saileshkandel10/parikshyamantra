<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Finance\EntitlementService;
use App\Domain\Public\CataloguePresenter;
use App\Models\Article;
use App\Models\AttemptQuestion;
use App\Models\Course;
use App\Models\CourseLesson;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\ExamTest;
use App\Models\LiveClass;
use App\Models\Notice;
use App\Models\StudyMaterial;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Consistent transformers for the /api/v1 student (Flutter) contract.
 *
 * Envelope: {data: ..., meta?: {...}}; errors {message, errors?}.
 * Bilingual fields: `title`/`description` mirror the English value and
 * `title_en`/`title_ne` etc. are always present alongside.
 *
 * SECURITY: attempt-question payloads are built only from the
 * student-safe snapshot (AttemptService/TestBuilderService::
 * studentSafeSnapshot). Correct flags, explanations and answer keys
 * are never read here.
 */
class ApiPresenter
{
    public static function ok(mixed $data, int $status = 200, ?array $meta = null): JsonResponse
    {
        $payload = ['data' => $data];
        if ($meta !== null) {
            $payload['meta'] = $meta;
        }

        return response()->json($payload, $status);
    }

    public static function paginated(LengthAwarePaginator $page, callable $map, array $extraMeta = []): JsonResponse
    {
        return self::ok(
            $page->getCollection()->map($map)->values()->all(),
            200,
            array_merge([
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ], $extraMeta),
        );
    }

    public static function error(string $message, int $status, array $extra = []): JsonResponse
    {
        return response()->json(array_merge(['message' => $message], $extra), $status);
    }

    public static function perPage(mixed $value, int $default = 15): int
    {
        return max(1, min(50, (int) ($value ?: $default)));
    }

    // ------------------------------------------------------------- user

    public static function user(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'roles' => $user->getRoleNames()->values()->all(),
            'avatar_url' => $user->avatar_url,
            'email_verified' => $user->hasVerifiedEmail(),
            'phone_verified' => $user->phone_verified_at !== null,
            'status' => $user->status,
            'preferred_language' => $user->preferred_language ?? 'en',
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            'onboarding_completed' => $user->onboarding_completed_at !== null,
            'onboarding_step' => (int) ($user->onboarding_step ?? 0),
            'terms_accepted' => $user->terms_accepted_at !== null,
        ];
    }

    /** Onboarding/profile fields (PUT /profile shape). */
    public static function profile(User $user): array
    {
        return [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'avatar_url' => $user->avatar_url,
            'date_of_birth' => $user->date_of_birth?->format('Y-m-d'),
            'gender' => $user->gender,
            'province' => $user->province,
            'district' => $user->district,
            'municipality' => $user->municipality,
            'education_level' => $user->education_level,
            'current_qualification' => $user->current_qualification,
            'academic_background' => $user->academic_background,
            'institution_name' => $user->institution_name,
            'graduation_year' => $user->graduation_year !== null ? (int) $user->graduation_year : null,
            'preferred_language' => $user->preferred_language ?? 'en',
            'onboarding_step' => (int) ($user->onboarding_step ?? 0),
            'onboarding_completed' => $user->onboarding_completed_at !== null,
            'onboarding_completed_at' => $user->onboarding_completed_at?->toIso8601String(),
        ];
    }

    /** Study/notification preferences (study_preferences JSON + language). */
    public static function preferences(User $user): array
    {
        $prefs = is_array($user->study_preferences) ? $user->study_preferences : [];

        return [
            'preferred_language' => $user->preferred_language ?? 'en',
            'daily_study_target_minutes' => isset($prefs['daily_study_target_minutes'])
                ? (int) $prefs['daily_study_target_minutes'] : null,
            'preferred_subjects' => array_values((array) ($prefs['preferred_subjects'] ?? [])),
            'notification_preferences' => (object) (array) ($prefs['notification_preferences'] ?? []),
            'preparation_level' => $prefs['preparation_level'] ?? null,
        ];
    }

    /** StudentAnalyticsService::summary() mapped to the contract keys. */
    public static function stats(array $summary): array
    {
        return [
            'enrolled_courses' => (int) ($summary['enrolled_courses'] ?? 0),
            'tests_attempted' => (int) ($summary['tests_attempted'] ?? 0),
            'average_score' => $summary['average_score'] ?? null,
            'learning_progress' => (float) ($summary['learning_progress'] ?? 0),
            'streak' => (int) ($summary['study_streak'] ?? 0),
            'completed_lessons' => (int) ($summary['completed_lessons'] ?? 0),
            'total_lessons' => (int) ($summary['total_lessons'] ?? 0),
        ];
    }

    // ----------------------------------------------------------- course

    public static function category(mixed $category): ?array
    {
        if (! $category) {
            return null;
        }

        return [
            'id' => $category->id,
            'name' => $category->name_en,
            'name_en' => $category->name_en,
            'name_ne' => $category->name_ne ?? null,
            'slug' => $category->slug ?? null,
            'icon' => $category->icon ?? null,
        ];
    }

    public static function course(Course $course, ?Enrollment $enrollment = null, ?User $user = null): array
    {
        $isFree = $course->access_type === 'free';
        $price = $isFree ? 0.0 : (float) ($course->price ?? 0);
        $compare = $course->compare_at_price !== null ? (float) $course->compare_at_price : null;

        return [
            'id' => $course->id,
            'slug' => $course->slug,
            'title' => $course->title_en,
            'title_en' => $course->title_en,
            'title_ne' => $course->title_ne,
            'description' => $course->description_en,
            'description_en' => $course->description_en,
            'description_ne' => $course->description_ne,
            'instructor' => $course->teacher?->name ?? $course->owner?->name,
            'price' => $price,
            'compare_at_price' => ($compare && $compare > $price) ? $compare : null,
            'is_free' => $isFree,
            'access_type' => $course->access_type,
            'currency' => $course->currency ?? 'NPR',
            'lessons_count' => (int) ($course->lessons_count
                ?? ($course->relationLoaded('publishedLessons') ? $course->publishedLessons->count() : $course->publishedLessons()->count())),
            'duration_minutes' => (int) ($course->duration_minutes
                ?? ($course->relationLoaded('publishedLessons')
                    ? $course->publishedLessons->sum('duration_minutes')
                    : $course->publishedLessons()->sum('duration_minutes'))),
            'thumbnail_url' => CataloguePresenter::publicImageUrl($course->thumbnail_path),
            'category' => self::category($course->category),
            'level' => $course->level,
            'language_mode' => $course->language_mode,
            'certificate_enabled' => (bool) $course->certificate_enabled,
            'is_enrolled' => $enrollment !== null,
            'progress' => $enrollment ? (float) $enrollment->progress_percent : null,
        ];
    }

    /** Lesson row for course detail — never includes body/video/file. */
    public static function lessonSummary(CourseLesson $lesson, bool $enrolled, ?string $progressStatus = null): array
    {
        return [
            'id' => $lesson->id,
            'title' => $lesson->title_en,
            'title_en' => $lesson->title_en,
            'title_ne' => $lesson->title_ne,
            'type' => $lesson->lesson_type,
            'lesson_type' => $lesson->lesson_type,
            'duration_minutes' => $lesson->duration_minutes !== null ? (int) $lesson->duration_minutes : null,
            'is_free_preview' => (bool) $lesson->is_free_preview,
            'sort' => (int) $lesson->sort_order,
            'sort_order' => (int) $lesson->sort_order,
            'section_id' => $lesson->course_section_id,
            'is_completed' => $progressStatus === 'completed',
            'progress_status' => $progressStatus ?? 'not_started',
            'accessible' => $enrolled || (bool) $lesson->is_free_preview,
        ];
    }

    /** Full lesson — only call after enrollment / free-preview check. */
    public static function lesson(CourseLesson $lesson, ?string $progressStatus = null): array
    {
        $bodyEn = $lesson->content_en ?? $lesson->body_en;
        $bodyNe = $lesson->content_ne ?? $lesson->body_ne;

        return [
            'id' => $lesson->id,
            'title' => $lesson->title_en,
            'title_en' => $lesson->title_en,
            'title_ne' => $lesson->title_ne,
            'description' => $lesson->description_en,
            'description_en' => $lesson->description_en,
            'description_ne' => $lesson->description_ne,
            'type' => $lesson->lesson_type,
            'lesson_type' => $lesson->lesson_type,
            'body_html' => $bodyEn,
            'body_en' => $bodyEn,
            'body_ne' => $bodyNe,
            'video_url' => $lesson->video_url,
            'embed_url' => $lesson->embedUrl(),
            // Signed, expiring URL to the private file (signature is the
            // authorization; generated only for enrolled/preview users).
            'file_url' => $lesson->file_path
                ? URL::temporarySignedRoute('api.v1.lessons.file', now()->addMinutes(15), ['lesson' => $lesson->id])
                : null,
            'duration_minutes' => $lesson->duration_minutes !== null ? (int) $lesson->duration_minutes : null,
            'is_free_preview' => (bool) $lesson->is_free_preview,
            'is_completed' => $progressStatus === 'completed',
            'progress_status' => $progressStatus ?? 'not_started',
            'exam_test_id' => $lesson->exam_test_id,
            'course' => $lesson->course ? [
                'id' => $lesson->course->id,
                'slug' => $lesson->course->slug,
                'title' => $lesson->course->title_en,
                'title_en' => $lesson->course->title_en,
                'title_ne' => $lesson->course->title_ne,
            ] : null,
        ];
    }

    // ------------------------------------------------------------- test

    public static function test(ExamTest $test, ?User $user = null, ?array $attemptStats = null): array
    {
        $isFree = $test->access_type === 'free';
        $used = $attemptStats['used'] ?? null;
        if ($used === null && $user) {
            $used = ExamAttempt::where('user_id', $user->id)->where('exam_test_id', $test->id)->count();
        }

        return [
            'id' => $test->id,
            'slug' => $test->slug,
            'title' => $test->title_en,
            'title_en' => $test->title_en,
            'title_ne' => $test->title_ne,
            'description' => $test->description_en,
            'description_en' => $test->description_en,
            'description_ne' => $test->description_ne,
            'test_type' => $test->test_type ?? 'mock',
            'questions_count' => (int) ($test->questions_count ?? $test->testQuestions()->count()),
            'duration_minutes' => (int) $test->duration_minutes,
            'total_marks' => $test->total_marks !== null ? (float) $test->total_marks : null,
            'price' => $isFree ? 0.0 : (float) ($test->price ?? 0),
            'is_free' => $isFree,
            'access_type' => $test->access_type,
            'currency' => $test->currency ?? 'NPR',
            'category' => self::category($test->category),
            'attempts_count' => $used !== null ? (int) $used : null,
            'attempts_used' => $used !== null ? (int) $used : null,
            'max_attempts' => $test->max_attempts !== null ? (int) $test->max_attempts : null,
            'attempts_remaining' => $test->max_attempts === null || $used === null
                ? null : max(0, (int) $test->max_attempts - (int) $used),
            'starts_at' => $test->starts_at?->toIso8601String(),
            'ends_at' => $test->ends_at?->toIso8601String(),
            'is_available' => $test->isAvailableNow(),
            'has_access' => $user
                ? app(EntitlementService::class)->hasTestAccess($user, $test)
                : $isFree,
        ];
    }

    /**
     * Student-safe attempt question. `id` is the attempt_question id
     * (the key used in answers/marked maps); option `id` is the stable
     * option key from the snapshot.
     */
    public static function attemptQuestion(AttemptQuestion $aq): array
    {
        $snap = $aq->snapshot ?? [];
        $translations = $snap['translations'] ?? [];
        $passage = $snap['passage'] ?? null;

        $options = collect($snap['options'] ?? [])->map(function ($o) use ($aq) {
            $tr = $o['translations'] ?? [];

            return [
                'id' => (int) ($o['key'] ?? 0),
                'label_en' => is_array($tr['en'] ?? null) ? ($tr['en']['body'] ?? null) : ($tr['en'] ?? null),
                'label_ne' => is_array($tr['ne'] ?? null) ? ($tr['ne']['body'] ?? null) : ($tr['ne'] ?? null),
                'image_url' => ! empty($o['image_path'])
                    ? URL::temporarySignedRoute('api.v1.attempts.option-image', now()->addMinutes(30),
                        ['attempt' => $aq->exam_attempt_id, 'attemptQuestion' => $aq->id, 'key' => (int) ($o['key'] ?? 0)])
                    : null,
            ];
        })->values()->all();

        $images = collect($snap['images'] ?? [])->values()->map(fn ($img, $i) => [
            'url' => URL::temporarySignedRoute('api.v1.attempts.question-image', now()->addMinutes(30),
                ['attempt' => $aq->exam_attempt_id, 'attemptQuestion' => $aq->id, 'index' => $i]),
            'alt_en' => $img['alt_en'] ?? null,
            'alt_ne' => $img['alt_ne'] ?? null,
        ])->all();

        return [
            'id' => $aq->id,
            'question_id' => $aq->question_id,
            'order' => (int) $aq->sort_order,
            'sort_order' => (int) $aq->sort_order,
            'type' => $snap['type'] ?? null,
            'stem_en' => $translations['en']['stem'] ?? null,
            'stem_ne' => $translations['ne']['stem'] ?? null,
            'marks' => (float) $aq->marks,
            'negative_marks' => (float) $aq->negative_marks,
            'options' => $options,
            'passage' => $passage ? [
                'title_en' => $passage['title_en'] ?? null,
                'title_ne' => $passage['title_ne'] ?? null,
                'body_en' => $passage['body_en'] ?? null,
                'body_ne' => $passage['body_ne'] ?? null,
            ] : null,
            'match_lefts' => $snap['match_lefts'] ?? [],
            'match_rights' => $snap['match_rights'] ?? [],
            'numeric_unit_en' => $snap['numeric_unit_en'] ?? null,
            'numeric_unit_ne' => $snap['numeric_unit_ne'] ?? null,
            'images' => $images,
        ];
    }

    /** Stored answer -> contract value: [option_ids] | scalar | {left:right}. */
    public static function answerValue(?array $answer): mixed
    {
        if (! $answer) {
            return null;
        }
        if (array_key_exists('selected', $answer)) {
            return array_map('intval', (array) $answer['selected']);
        }
        if (array_key_exists('value', $answer)) {
            return is_numeric($answer['value']) ? $answer['value'] + 0 : $answer['value'];
        }
        if (array_key_exists('mapping', $answer)) {
            return (object) array_map('intval', (array) $answer['mapping']);
        }

        return null;
    }

    // --------------------------------------------------------- material

    public static function material(StudyMaterial $m, ?User $user = null, bool $detail = false): array
    {
        $level = $m->effectiveAccessLevel();
        $canDownload = $user
            ? app(\App\Domain\Content\ResourceAccessService::class)->canDownload($user, $m)
            : false;

        $data = [
            'id' => $m->id,
            'slug' => $m->slug,
            'title' => $m->title_en,
            'title_en' => $m->title_en,
            'title_ne' => $m->title_ne,
            'description' => $m->description_en,
            'description_en' => $m->description_en,
            'description_ne' => $m->description_ne,
            'access_level' => $level,
            'price' => $m->price !== null ? (float) $m->price : null,
            'is_free' => $level === 'free',
            'category' => self::category($m->resourceCategory),
            'file_type' => $m->material_type,
            'material_type' => $m->material_type,
            'download_count' => (int) ($m->download_count ?? 0),
            'can_download' => $canDownload,
            'has_file' => (bool) $m->file_path,
            'file_size' => $m->file_size !== null ? (int) $m->file_size : null,
            'mime_type' => $m->mime_type,
            'pages' => $m->pages !== null ? (int) $m->pages : null,
            'language' => $m->language,
            'published_at' => $m->published_at?->toIso8601String(),
        ];
        if ($detail) {
            $data['examination'] = $m->examination
                ? ['id' => $m->examination->id, 'name_en' => $m->examination->name_en, 'slug' => $m->examination->slug]
                : null;
            $data['course'] = $m->course
                ? ['id' => $m->course->id, 'slug' => $m->course->slug, 'title' => $m->course->title_en]
                : null;
        }

        return $data;
    }

    // ---------------------------------------------------------- content

    public static function notice(Notice $n, bool $detail = false): array
    {
        $data = [
            'id' => $n->id,
            'slug' => $n->slug,
            'title' => $n->title_en,
            'title_en' => $n->title_en,
            'title_ne' => $n->title_ne,
            'type' => $n->type,
            'is_pinned' => (bool) $n->is_pinned,
            'published_at' => $n->published_at?->toIso8601String(),
        ];
        if ($detail) {
            $data['body_en'] = $n->body_en;
            $data['body_ne'] = $n->body_ne;
            $data['has_attachment'] = (bool) $n->attachment_path;
        }

        return $data;
    }

    public static function article(Article $a, bool $detail = false): array
    {
        $data = [
            'id' => $a->id,
            'slug' => $a->slug,
            'type' => $a->type,
            'title' => $a->title_en,
            'title_en' => $a->title_en,
            'title_ne' => $a->title_ne,
            'excerpt' => $a->excerpt_en,
            'excerpt_en' => $a->excerpt_en,
            'excerpt_ne' => $a->excerpt_ne,
            'cover_url' => $a->cover_image ? Storage::disk('public')->url($a->cover_image) : null,
            'category' => self::category($a->category),
            'author' => $a->author?->name,
            'is_featured' => (bool) $a->is_featured,
            'affairs_date' => $a->affairs_date?->format('Y-m-d'),
            'published_at' => $a->published_at?->toIso8601String(),
        ];
        if ($detail) {
            $data['body_en'] = $a->body_en;
            $data['body_ne'] = $a->body_ne;
        }

        return $data;
    }

    public static function liveClass(LiveClass $l, ?User $user = null): array
    {
        $now = now();
        $isLive = $l->status === 'live'
            || ($l->status === 'scheduled' && $l->starts_at?->lte($now) && $l->ends_at?->gte($now));

        return [
            'id' => $l->id,
            'title' => $l->title_en,
            'title_en' => $l->title_en,
            'title_ne' => $l->title_ne,
            'starts_at' => $l->starts_at?->toIso8601String(),
            'ends_at' => $l->ends_at?->toIso8601String(),
            'teacher' => $l->host?->name,
            'course_title' => $l->course?->title_en,
            'course_slug' => $l->course?->slug,
            'status' => $l->status,
            'is_live' => $isLive,
            'is_enrolled' => $user && $l->course_id
                ? Enrollment::where('user_id', $user->id)->where('course_id', $l->course_id)
                    ->whereIn('status', ['active', 'completed'])->exists()
                : false,
        ];
    }

    public static function notification(mixed $n): array
    {
        $data = is_array($n->data) ? $n->data : [];

        return [
            'id' => $n->id,
            'type' => class_basename($n->type),
            'title' => $data['title'] ?? null,
            'body' => $data['body'] ?? ($data['message'] ?? null),
            'url' => $data['url'] ?? null,
            'data' => (object) $data,
            'is_read' => $n->read_at !== null,
            'read_at' => $n->read_at?->toIso8601String(),
            'created_at' => $n->created_at?->toIso8601String(),
        ];
    }
}
