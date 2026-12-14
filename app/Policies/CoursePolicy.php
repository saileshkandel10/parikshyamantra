<?php
namespace App\Policies;
use App\Models\Course;
use App\Models\User;
/**
 * Course ownership + co-instructor permissions (Phase 7).
 * Instructor flags decide for course team members: an assistant without
 * can_edit cannot edit even though the Assistant Teacher role holds
 * courses.manage globally. Individual earnings are NEVER exposed by
 * this policy — ledger rows are beneficiary-only (see EarningsService).
 */
class CoursePolicy {
 public function viewAny(User $u): bool { return $u->can('courses.view') || $u->can('courses.manage') || $u->can('courses.review'); }
 public function view(User $u, Course $c): bool {
   if ($c->status==='published') return true;
   return $this->isManager($u) || $u->can('courses.review')
     || $c->isOwner($u) || $c->activeInstructorFor($u) !== null;
 }
 public function create(User $u): bool { return $u->can('courses.manage'); }
 public function update(User $u, Course $c): bool {
   if ($this->isManager($u)) return true;
   if (!$u->can('courses.manage')) return false;
   $i = $c->activeInstructorFor($u);
   if ($i) return $i->instructor_role==='owner' || (bool)$i->can_edit;
   return $c->isOwner($u);
 }
 public function delete(User $u, Course $c): bool {
   return $this->isManager($u) || $c->isOwner($u);
 }
 public function review(User $u, Course $c): bool {
   return $u->can('courses.review') && !$c->isOwner($u);
 }
 public function publish(User $u, Course $c): bool {
   return $u->can('courses.publish') && !$c->isOwner($u);
 }
 public function manageStudents(User $u, Course $c): bool {
   if ($this->isManager($u) || $c->isOwner($u)) return true;
   $i = $c->activeInstructorFor($u);
   return $i && (bool)$i->can_manage_students;
 }
 public function grade(User $u, Course $c): bool {
   if ($this->isManager($u) || $c->isOwner($u)) return true;
   $i = $c->activeInstructorFor($u);
   return $i && (bool)$i->can_grade;
 }
 public function viewStudents(User $u, Course $c): bool { return $this->manageStudents($u,$c) || $this->grade($u,$c); }
 public function viewCourseEarnings(User $u, Course $c): bool {
   if ($u->isCentralAdmin() || $u->can('finance.view') && $u->hasRole('Accountant')) return true;
   if ($c->isOwner($u)) return true;
   $i = $c->activeInstructorFor($u);
   return $i && (bool)$i->can_view_course_earnings;
 }
 public function manageInstructors(User $u, Course $c): bool {
   return $this->isManager($u) || $c->isOwner($u);
 }
 private function isManager(User $u): bool {
   return $u->isCentralAdmin() || $u->hasRole('Academic Manager');
 }
}
