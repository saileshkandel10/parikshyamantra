<?php
namespace App\Policies;
use App\Models\ExamAttempt;
use App\Models\User;
class ExamAttemptPolicy {
 public function view(User $u, ExamAttempt $a): bool {
   return $a->user_id===$u->id || $u->isCentralAdmin() || ($u->can('tests.results.view') && $a->test->created_by===$u->id) || $u->can('tests.view');
 }
 public function own(User $u, ExamAttempt $a): bool { return $a->user_id===$u->id; }
}
