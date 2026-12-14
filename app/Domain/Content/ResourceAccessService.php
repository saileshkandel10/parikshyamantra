<?php
namespace App\Domain\Content;
use App\Domain\Finance\EntitlementService;
use App\Models\Enrollment;
use App\Models\StudyMaterial;
use App\Models\User;
use App\Models\UserMaterialAccess;

/** Authorized access to private study-material files (Phase 10). */
class ResourceAccessService {
    public function canPreview(?User $u, StudyMaterial $m): bool {
        return $u && ($u->isCentralAdmin() || $m->uploaded_by === $u->id || $u->can('content.review'));
    }
    public function canDownload(?User $u, StudyMaterial $m): bool {
        if ($this->canPreview($u,$m)) return true;
        if (!$m->isPubliclyVisible()) return false;
        return match($m->effectiveAccessLevel()) {
            'free' => true,
            'registered' => $u !== null,
            'enrolled' => $u && $m->course_id && Enrollment::where('user_id',$u->id)
                ->where('course_id',$m->course_id)->whereIn('status',['active','completed'])->exists(),
            'paid' => $u && $this->hasPaidAccess($u,$m),
            default => false,
        };
    }
    public function hasPaidAccess(User $u, StudyMaterial $m): bool {
        if (app(EntitlementService::class)->subscriptionFeature($u,'all_materials')) return true;
        // Direct grant — also how package fulfillment grants materials.
        return UserMaterialAccess::where('user_id',$u->id)->where('study_material_id',$m->id)
            ->whereNull('revoked_at')
            ->where(fn($q)=>$q->whereNull('expires_at')->orWhere('expires_at','>',now()))->exists();
    }
}
