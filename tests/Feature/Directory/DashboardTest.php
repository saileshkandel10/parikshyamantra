<?php

namespace Tests\Feature\Directory;

use App\Domain\Identity\Roles;
use App\Models\AuditLog;
use App\Models\Examination;
use App\Models\InstitutionApplication;
use App\Models\Organization;
use App\Models\TeacherApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_real_counts_pending_and_recent_activity(): void
    {
        $admin = $this->makeUser(Roles::ADMIN);
        User::factory()->withRoles(Roles::STUDENT)->count(3)->create();
        User::factory()->withRoles(Roles::INTERNAL_TEACHER)->create();
        // Multi-role teacher counted once.
        User::factory()->withRoles(Roles::EXTERNAL_TEACHER, Roles::ASSISTANT_TEACHER)->create();
        Organization::factory()->count(2)->create();
        Examination::factory()->count(4)->create();

        $applicant = User::factory()->create();
        TeacherApplication::create([
            'user_id' => $applicant->id, 'preferred_type' => 'external',
            'qualification' => 'MSc', 'experience_years' => 3, 'subjects' => 'Math',
            'status' => TeacherApplication::STATUS_PENDING,
        ]);
        InstitutionApplication::create([
            'user_id' => $applicant->id, 'organization_name' => 'Test Institute',
            'type' => 'institution', 'contact_email' => 'institute@example.com',
            'status' => InstitutionApplication::STATUS_PENDING,
        ]);
        AuditLog::create(['actor_id' => $admin->id, 'action' => 'directory.categories.created']);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Dashboard')
                ->where('stats.students', 3)
                ->where('stats.teachers', 2)
                ->where('stats.institutions', 2)
                ->where('stats.examinations', 4)
                ->where('stats.courses', 0)
                ->where('stats.tests', 0)
                ->where('stats.revenue', 0)
                ->where('stats.pending_approvals.teacher', 1)
                ->where('stats.pending_approvals.institution', 1)
                ->where('stats.pending_approvals.total', 2)
                ->has('recent_activity', 1)
                ->where('recent_activity.0.action', 'directory.categories.created')
                ->has('breakdowns.examinations_by_category')
                ->has('breakdowns.users_by_group', 4));
    }

    public function test_revenue_card_is_gated_by_finance_permission(): void
    {
        $examManager = $this->makeUser(Roles::EXAMINATION_MANAGER);
        $this->actingAs($examManager)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.revenue', null)
                ->where('stats.examinations', 0));

        $accountant = $this->makeUser(Roles::ACCOUNTANT);
        $this->actingAs($accountant)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.revenue', 0)
                // Accountant has no directory.view: examinations hidden.
                ->where('stats.examinations', null)
                ->where('recent_activity', null));
    }

    public function test_guest_and_student_cannot_see_admin_dashboard(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));

        $student = $this->makeUser(Roles::STUDENT);
        $this->actingAs($student)->get(route('admin.dashboard'))->assertForbidden();
    }
}
