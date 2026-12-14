<?php
namespace App\Policies;
use App\Models\ExamTest;
use App\Models\User;
class ExamTestPolicy {
 public function viewAny(User $u): bool { return $u->can('tests.view')||$u->can('tests.create')||$u->can('tests.review'); }
 public function view(User $u, ExamTest $t): bool {
   if ($u->isCentralAdmin()||$u->can('tests.view')) return true;
   if ($t->created_by===$u->id) return true;
   if ($u->can('tests.review') && in_array($t->status,['submitted','under_review','approved'],true)) return true;
   return $t->visibility==='organization' && $t->organization_id && $u->belongsToOrganization($t->organization_id);
 }
 public function create(User $u): bool { return $u->can('tests.create'); }
 public function update(User $u, ExamTest $t): bool { return $u->can('tests.update') && ($t->created_by===$u->id || $u->can('tests.view')); }
 public function delete(User $u, ExamTest $t): bool { return $u->can('tests.delete') && ($t->created_by===$u->id || $u->can('tests.view')) && $t->status!=='published'; }
 public function review(User $u, ExamTest $t): bool { return $u->can('tests.review') && ($t->created_by!==$u->id || $u->isSuperAdmin()); }
 public function publish(User $u, ExamTest $t): bool { return $u->can('tests.publish') && ($t->created_by===$u->id || $u->can('tests.view')); }
 public function viewResults(User $u, ExamTest $t): bool { return $u->can('tests.results.view') && ($t->created_by===$u->id || $u->can('tests.view')); }
}
