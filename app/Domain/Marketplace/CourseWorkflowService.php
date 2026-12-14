<?php
namespace App\Domain\Marketplace;

use App\Models\Course;
use App\Models\CourseReviewComment;
use App\Models\User;
use App\Notifications\MarketplaceNotification;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Course publication workflow (Phase 7):
 * Draft -> Submitted -> Under Review -> Approved -> Published,
 * with reject / request-changes (comment required) back to the owner.
 * Editing a published course keeps it published (enrolled students are
 * not disrupted); unpublish/archive is an explicit owner/admin action.
 */
class CourseWorkflowService
{
    public function __construct(private AuditLogger $audit) {}

    /** @return list<string> publish-readiness problems (empty = ready) */
    public function readinessProblems(Course $course): array
    {
        $problems = [];
        if (!$course->title_en || !$course->title_ne) $problems[] = 'Bilingual title is required.';
        if (!$course->description_en && !$course->description_ne) $problems[] = 'A course description is required.';
        $hasSectionLesson = $course->sections()->where('is_published', true)
            ->whereHas('lessons', fn ($q) => $q->where('status', 'published'))->exists();
        $hasLesson = $course->publishedLessons()->exists();
        if (!$hasSectionLesson && !$hasLesson) {
            $problems[] = 'Add at least one published section with a published lesson.';
        }
        if (!$course->activeInstructors()->where('instructor_role', 'owner')->exists()
            && $course->owner_type !== 'platform') {
            $problems[] = 'An active owner instructor is required.';
        }
        if ($course->access_type === 'paid') {
            if (!$course->price || (float) $course->price <= 0) $problems[] = 'Paid courses need a price.';
            $share = $course->instructorShareTotal();
            if ($course->owner_type !== 'platform' && abs($share - 100) > 0.01) {
                $problems[] = 'Instructor revenue shares must sum to 100% (currently '.$share.'%).';
            }
        }
        return $problems;
    }

    public function transition(Course $course, string $action, User $actor, ?string $comment = null): Course
    {
        $map = [
            'submit' => [['draft', 'rejected', 'changes_requested'], 'submitted'],
            'start_review' => [['submitted'], 'under_review'],
            'approve' => [['submitted', 'under_review'], 'approved'],
            'publish' => [['approved'], 'published'],
            'reject' => [['submitted', 'under_review'], 'rejected'],
            'request_changes' => [['submitted', 'under_review', 'approved'], 'changes_requested'],
            'unpublish' => [['published'], 'draft'],
            'archive' => [['draft', 'published', 'rejected', 'changes_requested', 'approved'], 'archived'],
        ];
        if (!isset($map[$action])) throw new RuntimeException('Unknown workflow action.');
        [$from, $to] = $map[$action];
        if (!in_array($course->status, $from, true)) {
            throw new RuntimeException("Cannot {$action} a course in status {$course->status}.");
        }
        if (in_array($action, ['reject', 'request_changes'], true) && !trim((string) $comment)) {
            throw new RuntimeException('A comment is required for this decision.');
        }
        if (in_array($action, ['submit', 'publish'], true)) {
            $problems = $this->readinessProblems($course);
            if ($problems) throw new RuntimeException(implode(' ', $problems));
        }

        return DB::transaction(function () use ($course, $action, $to, $actor, $comment) {
            $old = $course->status;
            $course->status = $to;
            if ($action === 'submit') $course->submitted_at = now();
            if ($action === 'approve') $course->approved_at = now();
            if ($action === 'publish') $course->published_at = now();
            $course->save();
            CourseReviewComment::create(['course_id' => $course->id, 'user_id' => $actor->id,
                'action' => $to, 'comment' => $comment]);
            $this->audit->log('courses.'.$action, $actor, $course,
                ['status' => $old], ['status' => $to, 'comment' => $comment]);

            // Notify owner instructors (except the actor) of review outcomes.
            if (in_array($action, ['approve', 'publish', 'reject', 'request_changes'], true)) {
                foreach ($course->activeInstructors()->with('user')->get() as $i) {
                    if ($i->user_id !== $actor->id && $i->user) {
                        $i->user->notify(new MarketplaceNotification(
                            'Course '.str_replace('_', ' ', $to),
                            'Your course "'.$course->title_en.'" is now '.str_replace('_', ' ', $to).'.'
                                .($comment ? ' Reviewer: '.$comment : ''),
                            '/teacher/courses/'.$course->id));
                    }
                }
            }
            return $course->fresh();
        });
    }
}
