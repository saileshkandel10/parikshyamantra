<?php
namespace App\Policies;
use App\Models\Course;
use App\Models\User;
class CoursePolicy {
 public function viewAny(User $u): bool { return $u->can('courses.view') || $u->can('courses.manage'); }
 public function view(User $u, Course $c): bool {
   return $c->status==='published' || $u->can('courses.manage') && ($u->isCentralAdmin() || $u->can('tests.view') || $c->teacher_id===$u->id);
 }
 public function create(User $u): bool { return $u->can('courses.manage'); }
 public function update(User $u, Course $c): bool {
   return $u->can('courses.manage') && ($u->isCentralAdmin() || $u->hasAnyRole(['Academic Manager','Examination Manager']) || $c->teacher_id===$u->id);
 }
 public function delete(User $u, Course $c): bool { return $this->update($u,$c); }
}
