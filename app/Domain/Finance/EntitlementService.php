<?php
namespace App\Domain\Finance;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ExamTest;
use App\Models\StudyMaterial;
use App\Models\User;
use App\Models\UserMaterialAccess;
use App\Models\UserSubscription;
use App\Models\UserTestAccess;
/** Who may access paid content: grants, enrollments, subscriptions. */
class EntitlementService
{
    public function activeSubscription(User $user): ?UserSubscription
    {
        return UserSubscription::with('plan')->where('user_id',$user->id)
            ->where('status','active')->where('ends_at','>',now())
            ->latest('ends_at')->first();
    }
    public function subscriptionFeature(User $user, string $feature): bool
    {
        $sub=$this->activeSubscription($user);
        return $sub && !empty($sub->plan?->features[$feature]);
    }
    public function hasTestAccess(User $user, ExamTest $test): bool
    {
        if ($test->access_type!=='paid') return true;
        if ($test->created_by===$user->id || $user->isCentralAdmin()) return true;
        if ($this->subscriptionFeature($user,'all_tests')) return true;
        return UserTestAccess::where('user_id',$user->id)->where('exam_test_id',$test->id)
            ->whereNull('revoked_at')
            ->where(fn($q)=>$q->whereNull('expires_at')->orWhere('expires_at','>',now()))
            ->exists();
    }
    public function hasMaterialAccess(User $user, StudyMaterial $m): bool
    {
        if ($m->effectiveAccessLevel()!=='paid') return false; // free/enrolled handled by policy
        if ($m->uploaded_by===$user->id || $user->isCentralAdmin()) return true;
        if ($this->subscriptionFeature($user,'all_materials')) return true;
        return UserMaterialAccess::where('user_id',$user->id)->where('study_material_id',$m->id)
            ->whereNull('revoked_at')
            ->where(fn($q)=>$q->whereNull('expires_at')->orWhere('expires_at','>',now()))
            ->exists();
    }
    public function hasCourseAccess(User $user, Course $course): bool
    {
        if (Enrollment::where('user_id',$user->id)->where('course_id',$course->id)
            ->whereIn('status',['active','completed'])->exists()) return true;
        return $course->access_type==='paid' && $this->subscriptionFeature($user,'all_courses');
    }
}
