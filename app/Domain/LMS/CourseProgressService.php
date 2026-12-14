<?php
namespace App\Domain\LMS;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LearningActivity;
use App\Models\LessonProgress;
use App\Models\User;
use App\Notifications\CertificateIssuedNotification;

/** Enrollment progress, completion and automatic certificate issuance. */
class CourseProgressService
{
    public function refresh(Enrollment $enrollment): Enrollment
    {
        $course = $enrollment->course;
        $lessonIds = $course->publishedLessons()->pluck('id');
        $total = $lessonIds->count();
        $done = $total ? LessonProgress::where('user_id',$enrollment->user_id)
            ->whereIn('course_lesson_id',$lessonIds)->where('status','completed')->count() : 0;
        $percent = $total > 0 ? round($done/$total*100,2) : 0;

        $enrollment->progress_percent = $percent;
        if ($total > 0 && $done >= $total && $enrollment->status !== 'completed') {
            $enrollment->status = 'completed';
            $enrollment->completed_at = now();
            $enrollment->save();
            $this->maybeIssueCertificate($enrollment->user, $course);
        } else {
            if ($enrollment->status === 'completed' && $percent < 100) {
                $enrollment->status = 'active';
                $enrollment->completed_at = null;
            }
            $enrollment->save();
        }
        return $enrollment->fresh();
    }

    public function maybeIssueCertificate(User $user, Course $course): ?Certificate
    {
        if (!$course->certificate_enabled) return null;
        $existing = Certificate::where('user_id',$user->id)->where('course_id',$course->id)
            ->where('status','issued')->first();
        if ($existing) return $existing;
        $cert = Certificate::create([
            'user_id'=>$user->id,'course_id'=>$course->id,
            'title_en'=>'Certificate of Completion — '.$course->title_en,
            'title_ne'=>'सम्पन्नता प्रमाणपत्र — '.$course->title_ne,
            'issued_at'=>now(),'status'=>'issued',
        ]);
        $user->notify(new CertificateIssuedNotification($course->title_en, $cert->id));
        app(\App\Domain\Communication\NotificationDispatcher::class)->send($user,'courses',null,
            \App\Mail\BrandedMail::certificateIssued($user->name,$course->title_en));
        return $cert;
    }

    /** Quiz lessons complete when the linked test attempt is submitted. */
    public function syncQuizLessons(User $user, Course $course): void
    {
        $quizLessons = $course->publishedLessons()->where('lesson_type','quiz')
            ->whereNotNull('exam_test_id')->get();
        if ($quizLessons->isEmpty()) return;
        $submittedTestIds = \App\Models\ExamAttempt::where('user_id',$user->id)
            ->whereIn('exam_test_id',$quizLessons->pluck('exam_test_id'))
            ->whereIn('status',['submitted','auto_submitted'])->pluck('exam_test_id')->all();
        $changed = false;
        foreach ($quizLessons as $lesson) {
            if (!in_array($lesson->exam_test_id,$submittedTestIds)) continue;
            $row = LessonProgress::firstOrNew(['user_id'=>$user->id,'course_lesson_id'=>$lesson->id]);
            if ($row->status !== 'completed') {
                $row->fill(['status'=>'completed','completed_at'=>now()])->save();
                LearningActivity::record($user,'lesson_completed',$lesson,['course_id'=>$course->id,'via'=>'quiz']);
                $changed = true;
            }
        }
        if ($changed) {
            $enrollment = Enrollment::where('user_id',$user->id)->where('course_id',$course->id)->first();
            if ($enrollment) $this->refresh($enrollment);
        }
    }

    public function enroll(User $user, Course $course, string $source='self'): Enrollment
    {
        $enrollment = Enrollment::firstOrCreate(
            ['user_id'=>$user->id,'course_id'=>$course->id],
            ['status'=>'active','enrolled_at'=>now(),'progress_percent'=>0]
        );
        if ($enrollment->wasRecentlyCreated) {
            LearningActivity::record($user,'course_enrolled',$course,['source'=>$source]);
        } elseif ($enrollment->status === 'cancelled') {
            $enrollment->update(['status'=>'active','enrolled_at'=>now()]);
            LearningActivity::record($user,'course_enrolled',$course,['source'=>$source]);
        }
        return $enrollment;
    }
}
