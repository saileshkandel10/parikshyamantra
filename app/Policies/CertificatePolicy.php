<?php
namespace App\Policies;
use App\Models\Certificate;
use App\Models\User;
class CertificatePolicy {
 public function viewAny(User $u): bool { return $u->can('certificates.view') || $u->can('certificates.manage'); }
 public function view(User $u, Certificate $c): bool { return $c->user_id===$u->id || $u->can('certificates.manage'); }
 public function create(User $u): bool { return $u->can('certificates.manage'); }
 public function update(User $u, Certificate $c): bool { return $u->can('certificates.manage'); }
}
