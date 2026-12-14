<?php
namespace App\Policies;
use App\Domain\Content\ResourceAccessService;
use App\Models\StudyMaterial;
use App\Models\User;
class StudyMaterialPolicy {
 public function viewAny(User $u): bool { return $u->can('materials.view') || $u->can('materials.manage'); }
 public function view(User $u, StudyMaterial $m): bool {
   return $m->isPubliclyVisible() || $this->update($u,$m);
 }
 public function create(User $u): bool { return $u->can('materials.manage'); }
 public function update(User $u, StudyMaterial $m): bool {
   return $u->can('materials.manage') && ($u->isCentralAdmin() || $u->hasAnyRole(['Academic Manager','Examination Manager','Content Editor']) || $m->uploaded_by===$u->id);
 }
 public function delete(User $u, StudyMaterial $m): bool { return $this->update($u,$m); }
 /** Download gate (Phase 10): free/registered/enrolled/paid via ResourceAccessService. */
 public function download(User $u, StudyMaterial $m): bool {
   return app(ResourceAccessService::class)->canDownload($u,$m);
 }
}
