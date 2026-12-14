<?php
namespace App\Policies;
use App\Models\Enrollment;
use App\Models\StudyMaterial;
use App\Models\User;
class StudyMaterialPolicy {
 public function viewAny(User $u): bool { return $u->can('materials.view') || $u->can('materials.manage'); }
 public function view(User $u, StudyMaterial $m): bool {
   return $m->status==='published' || $this->update($u,$m);
 }
 public function create(User $u): bool { return $u->can('materials.manage'); }
 public function update(User $u, StudyMaterial $m): bool {
   return $u->can('materials.manage') && ($u->isCentralAdmin() || $u->hasAnyRole(['Academic Manager','Examination Manager','Content Editor']) || $m->uploaded_by===$u->id);
 }
 public function delete(User $u, StudyMaterial $m): bool { return $this->update($u,$m); }
 /** Download gate: free for all students; enrolled needs active enrollment in linked course; paid locked until payments phase. */
 public function download(User $u, StudyMaterial $m): bool {
   if ($m->status!=='published' && !$this->update($u,$m)) return false;
   if ($this->update($u,$m)) return true;
   return match($m->access){
     'free'=>true,
     'enrolled'=>$m->course_id && Enrollment::where('user_id',$u->id)->where('course_id',$m->course_id)
        ->whereIn('status',['active','completed'])->exists(),
     default=>app(\App\Domain\Finance\EntitlementService::class)->hasMaterialAccess($u,$m), // paid: grant/subscription
   };
 }
}
