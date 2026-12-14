<?php

namespace App\Http\Controllers\Institution;

use App\Domain\Identity\Roles;
use App\Domain\Institution\InstitutionService;
use App\Domain\Institution\OrgPermissions;
use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\ExamTest;
use App\Models\Examination;
use App\Models\ExaminationCategory;
use App\Models\ExaminationSchedule;
use App\Models\InstitutionInvoice;
use App\Models\Organization;
use App\Models\OrganizationCourseAssignment;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationRole;
use App\Models\StudentGroup;
use App\Models\SubscriptionPlan;
use App\Models\TestAssignment;
use App\Models\User;
use App\Notifications\MarketplaceNotification;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Phase 8 institution portal. Every action resolves the organization
 * from the slug, requires active membership (central admin bypass),
 * then checks the organization-role permission key. All queries are
 * scoped to that organization — cross-org ids return 403/404.
 */
class PortalController extends Controller
{
    public function __construct(private InstitutionService $service, private AuditLogger $audit) {}

    private function org(Request $r, Organization $org, ?string $permission = null): Organization
    {
        $user = $r->user();
        abort_unless($user->isCentralAdmin() || $user->belongsToOrganization($org), 403,
            'You are not a member of this institution.');
        if ($permission) {
            abort_unless($user->hasOrgPermission($org, $permission), 403,
                'Your institution role does not allow this action.');
        }
        $this->service->ensureSystemRoles($org);

        return $org;
    }

    private function context(Request $r, Organization $org): array
    {
        return [
            'organization' => $org,
            'myPermissions' => $r->user()->orgPermissions($org),
            'myMembershipRole' => $r->user()->organizationRole($org),
            'myOrganizations' => $r->user()->activeOrganizations()
                ->orderBy('name')->get(['organizations.id', 'organizations.name', 'organizations.slug'])
                ->map(fn ($o) => ['id' => $o->id, 'name' => $o->name, 'slug' => $o->slug,
                    'membership_role' => $o->pivot->membership_role])->values(),
        ];
    }

    private function memberUsers(Organization $org, ?string $role = null)
    {
        return $org->activeMembers()
            ->when($role, fn ($q) => $q->wherePivot('membership_role', $role))
            ->orderBy('name')->get();
    }

    private function attendancePercent(Organization $org, ?int $userId = null, int $days = 30): ?float
    {
        $q = AttendanceRecord::whereHas('session', fn ($s) => $s
            ->where('organization_id', $org->id)
            ->where('session_date', '>=', now()->subDays($days)->toDateString()));
        if ($userId) {
            $q->where('user_id', $userId);
        }
        $total = (clone $q)->count();
        if ($total === 0) {
            return null;
        }
        $present = (clone $q)->whereIn('status', ['present', 'late'])->count();

        return round($present / $total * 100, 1);
    }

    // ------------------------------------------------------------- dashboard
    public function dashboard(Request $r, Organization $organization): Response
    {
        $this->org($r, $organization, 'profile.view');
        $org = $organization;
        $limits = $this->service->limits($org);
        $orgTestIds = ExamTest::where('organization_id', $org->id)->pluck('id');
        $avgScore = ExamAttempt::whereIn('exam_test_id', $orgTestIds)
            ->whereIn('status', ['submitted', 'auto_submitted'])->avg('percentage');

        return Inertia::render('Institution/Org/Dashboard', [
            ...$this->context($r, $org),
            'stats' => [
                'students' => $org->studentMembers()->count(),
                'teachers' => $org->teacherMembers()->count(),
                'groups' => $org->groups()->where('status', 'active')->count(),
                'courses' => OrganizationCourseAssignment::where('organization_id', $org->id)
                    ->where('status', 'active')->distinct('course_id')->count('course_id'),
                'tests' => $orgTestIds->count(),
                'attendance_percent_30d' => $this->attendancePercent($org),
                'avg_score' => $avgScore !== null ? round((float) $avgScore, 1) : null,
                'pending_invoices' => $org->invoices()->whereIn('status', ['issued', 'overdue'])->count(),
            ],
            'subscription' => $org->currentSubscription()?->load('plan'),
            'limits' => ['student_limit' => $limits['student_limit'], 'teacher_limit' => $limits['teacher_limit'],
                'students_used' => $limits['students_used'], 'teachers_used' => $limits['teachers_used']],
            'upcomingSchedules' => $org->schedules()->with(['group:id,name_en', 'test:id,title_en'])
                ->where('starts_at', '>=', now())->where('status', 'scheduled')
                ->orderBy('starts_at')->limit(5)->get(),
            'recentStudents' => $this->memberUsers($org, 'student')->take(5)
                ->map(fn ($u) => $u->only(['id', 'name', 'email'])),
        ]);
    }

    // ------------------------------------------------------------- profile
    public function profile(Request $r, Organization $organization): Response
    {
        $this->org($r, $organization, 'profile.view');

        return Inertia::render('Institution/Org/Profile', [
            ...$this->context($r, $organization),
            'canManage' => $r->user()->hasOrgPermission($organization, 'profile.manage'),
        ]);
    }

    public function updateProfile(Request $r, Organization $organization): RedirectResponse
    {
        $this->org($r, $organization, 'profile.manage');
        $data = $r->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:institution,consultancy',
            'description_en' => 'nullable|string|max:5000',
            'description_ne' => 'nullable|string|max:5000',
            'registration_number' => 'nullable|string|max:100',
            'pan_vat' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:20',
            'website' => 'nullable|url|max:255',
            'address' => 'nullable|string|max:255',
            'district' => 'nullable|string|max:100',
            'province' => 'nullable|string|max:100',
            'established_year_bs' => 'nullable|string|max:10',
            'is_public' => 'boolean',
            'logo' => 'nullable|image|max:2048',
            'cover' => 'nullable|image|max:4096',
        ]);
        foreach (['logo' => 'logo_path', 'cover' => 'cover_path'] as $field => $column) {
            if ($r->hasFile($field)) {
                if ($organization->$column) {
                    Storage::disk('public')->delete($organization->$column);
                }
                $data[$column] = $r->file($field)->store('institutions', 'public');
            }
            unset($data[$field]);
        }
        $data['description'] = $data['description_en'] ?? $organization->description;
        $organization->update($data);
        $this->audit->log('institution.profile-updated', $r->user(), $organization);

        return back()->with('success', 'Institution profile updated.');
    }

    // ------------------------------------------------- members / roles / invites
    public function members(Request $r, Organization $organization): Response
    {
        $this->org($r, $organization, 'members.view');

        return Inertia::render('Institution/Org/Members', [
            ...$this->context($r, $organization),
            'members' => $organization->members()->orderBy('name')->get()->map(fn (User $m) => [
                'id' => $m->id, 'name' => $m->name, 'email' => $m->email,
                'membership_role' => $m->pivot->membership_role,
                'membership_status' => $m->pivot->status,
                'organization_role_id' => $m->pivot->organization_role_id,
                'global_roles' => $m->getRoleNames()->values(),
            ])->values(),
            'roles' => $organization->roles()->orderByDesc('is_system')->orderBy('name')->get(),
            'permissionCatalogue' => OrgPermissions::catalogue(),
            'invitations' => $organization->invitations()->with('role:id,name')
                ->where('status', 'pending')->latest()->get()
                ->map(fn ($i) => [...$i->only(['id', 'email', 'membership_role', 'status']),
                    'role_name' => $i->role?->name,
                    'expires_at' => $i->expires_at->toIso8601String(),
                    'expired' => $i->expires_at->isPast()]),
            'canManageMembers' => $r->user()->hasOrgPermission($organization, 'members.manage'),
            'canManageRoles' => $r->user()->hasOrgPermission($organization, 'roles.manage'),
        ]);
    }

    public function storeRole(Request $r, Organization $organization): RedirectResponse
    {
        $this->org($r, $organization, 'roles.manage');
        $data = $r->validate([
            'name' => 'required|string|max:100',
            'permissions' => 'array',
            'permissions.*' => ['string', Rule::in(OrgPermissions::all())],
        ]);
        $this->guardGrantable($r, $organization, $data['permissions'] ?? []);
        $slug = Str::slug($data['name']);
        abort_if($organization->roles()->where('slug', $slug)->exists(), 422, 'A role with that name already exists.');
        $role = $organization->roles()->create([
            'name' => $data['name'], 'slug' => $slug,
            'permissions' => array_values($data['permissions'] ?? []), 'is_system' => false,
        ]);
        $this->audit->log('institution.role-created', $r->user(), $organization, null, ['role_id' => $role->id]);

        return back()->with('success', 'Institution role created.');
    }

    public function updateRole(Request $r, Organization $organization, OrganizationRole $role): RedirectResponse
    {
        $this->org($r, $organization, 'roles.manage');
        abort_unless($role->organization_id === $organization->id, 404);
        abort_if($role->slug === 'owner', 403, 'The Owner system role cannot be edited.');
        $data = $r->validate([
            'name' => 'required|string|max:100',
            'permissions' => 'array',
            'permissions.*' => ['string', Rule::in(OrgPermissions::all())],
        ]);
        $this->guardGrantable($r, $organization, $data['permissions'] ?? []);
        $role->update(['name' => $data['name'], 'permissions' => array_values($data['permissions'] ?? [])]);
        $this->audit->log('institution.role-updated', $r->user(), $organization, null, ['role_id' => $role->id]);

        return back()->with('success', 'Institution role updated.');
    }

    public function destroyRole(Request $r, Organization $organization, OrganizationRole $role): RedirectResponse
    {
        $this->org($r, $organization, 'roles.manage');
        abort_unless($role->organization_id === $organization->id, 404);
        abort_if($role->is_system, 403, 'System roles cannot be deleted.');
        abort_if(DB::table('organization_user')->where('organization_role_id', $role->id)->exists(),
            422, 'This role is assigned to members. Reassign them first.');
        $role->delete();

        return back()->with('success', 'Institution role deleted.');
    }

    private function guardGrantable(Request $r, Organization $org, array $permissions): void
    {
        if ($r->user()->isCentralAdmin() || $r->user()->organizationRole($org) === 'owner') {
            return;
        }
        $mine = $r->user()->orgPermissions($org);
        if (array_diff($permissions, $mine) !== []) {
            throw ValidationException::withMessages([
                'permissions' => 'You cannot grant institution permissions you do not hold yourself.',
            ]);
        }
    }

    public function updateMemberRole(Request $r, Organization $organization, User $member): RedirectResponse
    {
        $this->org($r, $organization, 'members.manage');
        $data = $r->validate([
            'organization_role_id' => 'required|integer',
            'membership_role' => 'nullable|in:owner,admin,staff,teacher,student',
        ]);
        $role = $organization->roles()->findOrFail($data['organization_role_id']);
        // System roles sync membership_role; custom roles keep the
        // member's current type (student/teacher/staff) unchanged.
        $data['membership_role'] ??= in_array($role->slug, ['owner', 'admin', 'staff', 'teacher', 'student'], true)
            ? $role->slug : null;
        $pivot = DB::table('organization_user')
            ->where('organization_id', $organization->id)->where('user_id', $member->id)->first();
        abort_unless($pivot, 404, 'That user is not a member of this institution.');
        abort_if($pivot->membership_role === 'owner' && ! $r->user()->isSuperAdmin(), 403,
            'The organization owner role cannot be changed here.');
        if ($r->user()->organizationRole($organization) === 'admin'
            && in_array($data['membership_role'], ['owner', 'admin'], true)) {
            abort(403, 'Institution admins cannot grant owner/admin memberships.');
        }
        $this->guardGrantable($r, $organization, $role->permissions ?? []);
        DB::table('organization_user')->where('id', $pivot->id)->update([
            'membership_role' => $data['membership_role'] ?? $pivot->membership_role,
            'organization_role_id' => $role->id, 'updated_at' => now(),
        ]);
        $this->audit->log('institution.member-role-updated', $r->user(), $organization, null,
            ['member_id' => $member->id, 'role_id' => $role->id]);

        return back()->with('success', 'Member role updated.');
    }

    public function removeMember(Request $r, Organization $organization, User $member): RedirectResponse
    {
        $this->org($r, $organization, 'members.manage');
        $pivot = DB::table('organization_user')
            ->where('organization_id', $organization->id)->where('user_id', $member->id)->first();
        abort_unless($pivot, 404);
        abort_if($pivot->membership_role === 'owner', 403, 'The organization owner cannot be removed.');
        abort_if($r->user()->is($member), 403, 'You cannot remove yourself here.');
        DB::table('organization_user')->where('id', $pivot->id)->delete();
        $this->audit->log('institution.member-removed', $r->user(), $organization, null, ['member_id' => $member->id]);

        return back()->with('success', 'Member removed. Their account is unchanged.');
    }

    public function invite(Request $r, Organization $organization): RedirectResponse
    {
        $this->org($r, $organization, 'members.manage');
        $data = $r->validate([
            'email' => 'required|email|max:255',
            'membership_role' => 'required|in:admin,staff,teacher,student',
            'organization_role_id' => 'nullable|integer',
        ]);
        $email = Str::lower(trim($data['email']));
        $existing = User::where('email', $email)->first();
        if ($existing && $existing->belongsToOrganization($organization)) {
            throw ValidationException::withMessages(['email' => 'That user is already a member of this institution.']);
        }
        $role = isset($data['organization_role_id'])
            ? $organization->roles()->findOrFail($data['organization_role_id'])
            : $this->service->systemRole($organization, $data['membership_role']);
        $this->guardGrantable($r, $organization, $role->permissions ?? []);

        $token = Str::random(64);
        $invitation = OrganizationInvitation::updateOrCreate(
            ['organization_id' => $organization->id, 'email' => $email, 'status' => 'pending'],
            ['organization_role_id' => $role->id, 'membership_role' => $data['membership_role'],
             'token_hash' => hash('sha256', $token), 'invited_by' => $r->user()->id,
             'expires_at' => now()->addDays(7), 'accepted_at' => null, 'accepted_by' => null]
        );
        if ($existing) {
            $existing->notify(new MarketplaceNotification(
                'Institution invitation',
                "You were invited to join {$organization->name} as {$data['membership_role']}.",
                route('institution.invitations.show', $token)
            ));
        }
        $this->audit->log('institution.invitation-sent', $r->user(), $organization, null,
            ['invitation_id' => $invitation->id, 'email' => $email]);

        // The accept link is shown once to the inviter to share (no SMTP yet).
        return back()->with('success', 'Invitation created. Share this accept link (valid 7 days): '
            .route('institution.invitations.show', $token));
    }

    public function resendInvitation(Request $r, Organization $organization, OrganizationInvitation $invitation): RedirectResponse
    {
        $this->org($r, $organization, 'members.manage');
        abort_unless($invitation->organization_id === $organization->id, 404);
        abort_unless($invitation->status === 'pending', 422, 'Only pending invitations can be resent.');
        $token = Str::random(64);
        $invitation->update(['token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(7)]);

        return back()->with('success', 'Invitation renewed. New accept link: '
            .route('institution.invitations.show', $token));
    }

    public function revokeInvitation(Request $r, Organization $organization, OrganizationInvitation $invitation): RedirectResponse
    {
        $this->org($r, $organization, 'members.manage');
        abort_unless($invitation->organization_id === $organization->id, 404);
        $invitation->update(['status' => 'revoked']);

        return back()->with('success', 'Invitation revoked.');
    }

    // ------------------------------------------------------------- students
    private function studentRow(Organization $org, User $student): array
    {
        $attempts = ExamAttempt::where('user_id', $student->id)
            ->whereHas('test', fn ($q) => $q->where('organization_id', $org->id))
            ->whereIn('status', ['submitted', 'auto_submitted']);
        $progress = Enrollment::where('user_id', $student->id)
            ->where('organization_id', $org->id)->where('status', 'active')->avg('progress_percent');

        return [
            'id' => $student->id, 'name' => $student->name, 'email' => $student->email,
            'phone' => $student->phone,
            'groups' => $student->studentGroups()->where('student_groups.organization_id', $org->id)
                ->get(['student_groups.id', 'student_groups.name_en', 'student_groups.code']),
            'avg_score' => ($v = (clone $attempts)->avg('percentage')) !== null ? round((float) $v, 1) : null,
            'attempts' => (clone $attempts)->count(),
            'progress_percent' => $progress !== null ? round((float) $progress, 1) : null,
            'attendance_percent' => $this->attendancePercent($org, $student->id, 3650),
            'last_activity_at' => $student->last_login_at?->toIso8601String(),
        ];
    }

    public function students(Request $r, Organization $organization): Response
    {
        $this->org($r, $organization, 'students.view');
        $students = $this->memberUsers($organization, 'student');
        if ($r->filled('search')) {
            $term = Str::lower($r->string('search'));
            $students = $students->filter(fn ($u) => str_contains(Str::lower($u->name.' '.$u->email), $term));
        }
        if ($r->filled('group_id')) {
            $ids = DB::table('group_students')->where('student_group_id', $r->integer('group_id'))->pluck('user_id');
            $students = $students->whereIn('id', $ids);
        }

        return Inertia::render('Institution/Org/Students', [
            ...$this->context($r, $organization),
            'students' => $students->map(fn ($u) => $this->studentRow($organization, $u))->values(),
            'groups' => $organization->groups()->orderBy('name_en')->get(['id', 'name_en', 'code']),
            'filters' => $r->only(['search', 'group_id']),
            'importReport' => $r->session()->get('import_report'),
            'limits' => $this->service->limits($organization),
            'canManage' => $r->user()->hasOrgPermission($organization, 'students.manage'),
            'canImport' => $r->user()->hasOrgPermission($organization, 'students.import'),
        ]);
    }

    public function addStudent(Request $r, Organization $organization): RedirectResponse
    {
        $this->org($r, $organization, 'students.manage');
        $data = $r->validate([
            'email' => 'required|email|exists:users,email',
            'group_id' => 'nullable|integer',
        ]);
        $student = User::where('email', Str::lower(trim($data['email'])))->firstOrFail();
        $this->service->attachMember($organization, $student, 'student');
        if (! empty($data['group_id'])) {
            $group = $organization->groups()->findOrFail($data['group_id']);
            $this->joinGroup($organization, $group, $student);
        }
        $this->audit->log('institution.student-added', $r->user(), $organization, null, ['student_id' => $student->id]);

        return back()->with('success', 'Student added to this institution (existing account reused).');
    }

    public function studentDetail(Request $r, Organization $organization, User $student): Response
    {
        $this->org($r, $organization, 'students.view');
        abort_unless($student->organizationRole($organization) === 'student', 404);

        return Inertia::render('Institution/Org/StudentDetail', [
            ...$this->context($r, $organization),
            'student' => $this->studentRow($organization, $student),
            'enrollments' => Enrollment::where('user_id', $student->id)
                ->where('organization_id', $organization->id)->with('course:id,title_en,slug')->get(),
            'attempts' => ExamAttempt::where('user_id', $student->id)
                ->whereHas('test', fn ($q) => $q->where('organization_id', $organization->id))
                ->with('test:id,title_en')->latest()->limit(20)->get()
                ->map(fn ($a) => $a->only(['id', 'status', 'score', 'percentage', 'passed', 'submitted_at'])
                    + ['test' => $a->test?->only(['id', 'title_en'])]),
            'attendance' => AttendanceRecord::where('user_id', $student->id)
                ->whereHas('session', fn ($q) => $q->where('organization_id', $organization->id))
                ->with('session:id,title,session_date')->latest('id')->limit(30)->get(),
        ]);
    }

    public function removeStudent(Request $r, Organization $organization, User $student): RedirectResponse
    {
        $this->org($r, $organization, 'students.manage');
        abort_unless($student->organizationRole($organization) === 'student', 404);
        DB::table('organization_user')
            ->where('organization_id', $organization->id)->where('user_id', $student->id)->delete();
        DB::table('group_students')->where('user_id', $student->id)
            ->whereIn('student_group_id', $organization->groups()->pluck('id'))->delete();
        $this->audit->log('institution.student-removed', $r->user(), $organization, null, ['student_id' => $student->id]);

        return back()->with('success', 'Student removed from this institution. Their account and other institutions are unchanged.');
    }

    public function importTemplate(): StreamedResponse
    {
        return response()->streamDownload(function () {
            echo "\xEF\xBB\xBFname,email,phone,group_code\n";
            echo "Example Student,student@example.com,+9779800000000,DEMO-2082\n";
        }, 'student-import-template.csv', ['Content-Type' => 'text/csv']);
    }

    /** Bulk student import: existing emails attach membership only. */
    public function importStudents(Request $r, Organization $organization): RedirectResponse
    {
        $this->org($r, $organization, 'students.import');
        $r->validate(['file' => 'required|file|max:5120']);
        $rows = $this->parseImportRows($r->file('file'));
        $report = ['created' => 0, 'attached' => 0, 'skipped' => 0, 'errors' => [], 'credentials' => []];
        $seen = [];

        foreach ($rows as $index => $row) {
            $line = $index + 2;
            $name = trim((string) ($row['name'] ?? ''));
            $email = Str::lower(trim((string) ($row['email'] ?? '')));
            $phone = trim((string) ($row['phone'] ?? '')) ?: null;
            $groupCode = trim((string) ($row['group_code'] ?? ''));

            if ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $report['errors'][] = "Row {$line}: valid name and email are required.";
                $report['skipped']++;
                continue;
            }
            if (isset($seen[$email])) {
                $report['errors'][] = "Row {$line}: duplicate email in file ({$email}).";
                $report['skipped']++;
                continue;
            }
            $seen[$email] = true;

            $group = null;
            if ($groupCode !== '') {
                $group = $organization->groups()->where('code', $groupCode)->first();
                if (! $group) {
                    $report['errors'][] = "Row {$line}: group code {$groupCode} not found in this institution.";
                    $report['skipped']++;
                    continue;
                }
            }

            try {
                DB::transaction(function () use ($organization, $name, $email, $phone, $group, &$report) {
                    $user = User::where('email', $email)->first();
                    if (! $user) {
                        $this->service->guardStudentLimit($organization);
                        $tempPassword = Str::password(12);
                        $user = User::create([
                            'name' => $name, 'email' => $email, 'phone' => $phone,
                            'password' => Hash::make($tempPassword),
                            'status' => 'active', 'must_change_password' => true,
                        ]);
                        $user->assignRole(Roles::STUDENT);
                        $report['created']++;
                        $report['credentials'][] = ['email' => $email, 'temp_password' => $tempPassword];
                    } elseif ($user->belongsToOrganization($organization)
                        && $user->organizationRole($organization) === 'student') {
                        $report['skipped']++;
                        if ($group) {
                            $this->joinGroup($organization, $group, $user);
                        }
                        return;
                    } else {
                        $report['attached']++;
                    }
                    $this->service->attachMember($organization, $user, 'student');
                    if ($group) {
                        $this->joinGroup($organization, $group, $user);
                    }
                });
            } catch (ValidationException $e) {
                $report['errors'][] = "Row {$line}: ".collect($e->errors())->flatten()->first();
                $report['skipped']++;
            }
        }

        $this->audit->log('institution.students-imported', $r->user(), $organization, null,
            ['created' => $report['created'], 'attached' => $report['attached'], 'skipped' => $report['skipped']]);
        $r->session()->put('import_report', $report);

        return back()->with('success',
            "Import finished: {$report['created']} created, {$report['attached']} attached, {$report['skipped']} skipped.");
    }

    public function importReportDownload(Request $r, Organization $organization): StreamedResponse
    {
        $this->org($r, $organization, 'students.import');
        $report = $r->session()->get('import_report', []);

        return response()->streamDownload(function () use ($report) {
            echo "\xEF\xBB\xBFemail,temp_password\n";
            foreach ($report['credentials'] ?? [] as $cred) {
                echo $cred['email'].','.$cred['temp_password']."\n";
            }
        }, 'student-import-credentials.csv', ['Content-Type' => 'text/csv']);
    }

    /** @return list<array<string,string>> */
    private function parseImportRows($file): array
    {
        $extension = Str::lower($file->getClientOriginalExtension());
        if ($extension === 'xlsx') {
            return $this->parseXlsxRows($file->getRealPath());
        }
        $handle = fopen($file->getRealPath(), 'r');
        $header = fgetcsv($handle);
        abort_unless($header, 422, 'Import file is empty.');
        $header = array_map(fn ($h) => Str::lower(trim(str_replace("\xEF\xBB\xBF", '', (string) $h))), $header);
        $rows = [];
        while (($line = fgetcsv($handle)) !== false) {
            if (count(array_filter($line, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $rows[] = array_combine($header, array_pad($line, count($header), ''));
        }
        fclose($handle);

        return $rows;
    }

    /** Minimal XLSX reader (ZipArchive + SimpleXML) when available. */
    private function parseXlsxRows(string $path): array
    {
        abort_unless(class_exists(\ZipArchive::class), 422,
            'XLSX import needs the PHP zip extension on this server. Please upload CSV instead.');
        $zip = new \ZipArchive;
        abort_unless($zip->open($path) === true, 422, 'Could not open the XLSX file.');
        $shared = [];
        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $doc = simplexml_load_string($xml);
            foreach ($doc->si as $si) {
                $shared[] = (string) ($si->t ?? collect($si->r)->map(fn ($r) => (string) $r->t)->implode(''));
            }
        }
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        abort_unless($sheet !== false, 422, 'XLSX sheet not found.');
        $doc = simplexml_load_string($sheet);
        $matrix = [];
        foreach ($doc->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $cell) {
                $value = (string) ($cell->v ?? '');
                if ((string) $cell['t'] === 's') {
                    $value = $shared[(int) $value] ?? '';
                } elseif ((string) $cell['t'] === 'inlineStr') {
                    $value = (string) ($cell->is->t ?? '');
                }
                $cells[] = $value;
            }
            $matrix[] = $cells;
        }
        $header = array_map(fn ($h) => Str::lower(trim((string) $h)), array_shift($matrix) ?? []);

        return array_map(fn ($line) => array_combine($header, array_pad($line, count($header), '')), $matrix);
    }

    // ------------------------------------------------------------- groups
    private function joinGroup(Organization $org, StudentGroup $group, User $student): void
    {
        abort_unless($group->organization_id === $org->id, 403);
        DB::table('group_students')->updateOrInsert(
            ['student_group_id' => $group->id, 'user_id' => $student->id],
            ['joined_at' => now(), 'created_at' => now(), 'updated_at' => now()]
        );
        $this->service->syncCourseAssignmentsForStudent($org, $student);
    }

    public function groups(Request $r, Organization $organization): Response
    {
        $this->org($r, $organization, 'groups.view');

        return Inertia::render('Institution/Org/Groups', [
            ...$this->context($r, $organization),
            'groups' => $organization->groups()->withCount(['students', 'teachers'])
                ->with(['examination:id,name_en', 'category:id,name_en'])
                ->orderBy('name_en')->get(),
            'examinations' => Examination::where('is_active', true)->orderBy('name_en')->get(['id', 'name_en']),
            'categories' => ExaminationCategory::where('is_active', true)->orderBy('sort_order')->get(['id', 'name_en']),
            'canManage' => $r->user()->hasOrgPermission($organization, 'groups.manage'),
        ]);
    }

    public function storeGroup(Request $r, Organization $organization): RedirectResponse
    {
        $this->org($r, $organization, 'groups.manage');
        $data = $this->validateGroup($r, $organization);
        $group = $organization->groups()->create($data);
        $this->audit->log('institution.group-created', $r->user(), $organization, null, ['group_id' => $group->id]);

        return back()->with('success', 'Group / batch created.');
    }

    private function validateGroup(Request $r, Organization $org, ?StudentGroup $group = null): array
    {
        return $r->validate([
            'name_en' => 'required|string|max:255',
            'name_ne' => 'nullable|string|max:255',
            'code' => ['required', 'string', 'max:50',
                Rule::unique('student_groups', 'code')
                    ->where('organization_id', $org->id)->ignore($group?->id)],
            'description' => 'nullable|string|max:2000',
            'examination_id' => 'nullable|exists:examinations,id',
            'examination_category_id' => 'nullable|exists:examination_categories,id',
            'starts_on' => 'nullable|date',
            'ends_on' => 'nullable|date|after_or_equal:starts_on',
            'status' => 'nullable|in:active,completed,archived',
        ]);
    }

    public function groupDetail(Request $r, Organization $organization, StudentGroup $group): Response
    {
        $this->org($r, $organization, 'groups.view');
        abort_unless($group->organization_id === $organization->id, 404);
        $studentIds = $group->students()->pluck('users.id');
        $avgScore = ExamAttempt::whereIn('user_id', $studentIds)
            ->whereHas('test', fn ($q) => $q->where('organization_id', $organization->id))
            ->whereIn('status', ['submitted', 'auto_submitted'])->avg('percentage');

        return Inertia::render('Institution/Org/GroupDetail', [
            ...$this->context($r, $organization),
            'group' => $group->load(['examination:id,name_en', 'category:id,name_en']),
            'students' => $group->students()->orderBy('name')->get()
                ->map(fn ($u) => $this->studentRow($organization, $u))->values(),
            'teachers' => $group->teachers()->orderBy('name')->get()
                ->map(fn ($u) => [...$u->only(['id', 'name', 'email']), 'is_lead' => (bool) $u->pivot->is_lead]),
            'orgStudents' => $this->memberUsers($organization, 'student')->map(fn ($u) => $u->only(['id', 'name', 'email'])),
            'orgTeachers' => $this->memberUsers($organization, 'teacher')->map(fn ($u) => $u->only(['id', 'name', 'email'])),
            'courseAssignments' => $group->courseAssignments()->where('status', 'active')
                ->with('course:id,title_en,slug')->get(),
            'testAssignments' => $group->testAssignments()->with('test:id,title_en,slug')->latest()->get(),
            'attendancePercent' => $this->attendancePercent($organization, null, 3650),
            'avgScore' => $avgScore !== null ? round((float) $avgScore, 1) : null,
            'canManage' => $r->user()->hasOrgPermission($organization, 'groups.manage'),
            'examinations' => Examination::where('is_active', true)->orderBy('name_en')->get(['id', 'name_en']),
            'categories' => ExaminationCategory::where('is_active', true)->orderBy('sort_order')->get(['id', 'name_en']),
        ]);
    }

    public function updateGroup(Request $r, Organization $organization, StudentGroup $group): RedirectResponse
    {
        $this->org($r, $organization, 'groups.manage');
        abort_unless($group->organization_id === $organization->id, 404);
        $group->update($this->validateGroup($r, $organization, $group));

        return back()->with('success', 'Group updated.');
    }

    public function destroyGroup(Request $r, Organization $organization, StudentGroup $group): RedirectResponse
    {
        $this->org($r, $organization, 'groups.manage');
        abort_unless($group->organization_id === $organization->id, 404);
        $group->delete();

        return redirect()->route('institution.org.groups', $organization->slug)
            ->with('success', 'Group archived (soft deleted).');
    }

    public function addGroupStudent(Request $r, Organization $organization, StudentGroup $group): RedirectResponse
    {
        $this->org($r, $organization, 'groups.manage');
        abort_unless($group->organization_id === $organization->id, 404);
        $data = $r->validate(['user_id' => 'required|integer|exists:users,id']);
        $student = User::findOrFail($data['user_id']);
        abort_unless($student->organizationRole($organization) === 'student', 422,
            'That user is not a student member of this institution.');
        $this->joinGroup($organization, $group, $student);

        return back()->with('success', 'Student added to group.');
    }

    public function removeGroupStudent(Request $r, Organization $organization, StudentGroup $group, User $student): RedirectResponse
    {
        $this->org($r, $organization, 'groups.manage');
        abort_unless($group->organization_id === $organization->id, 404);
        DB::table('group_students')->where('student_group_id', $group->id)
            ->where('user_id', $student->id)->delete();

        return back()->with('success', 'Student removed from group.');
    }

    public function addGroupTeacher(Request $r, Organization $organization, StudentGroup $group): RedirectResponse
    {
        $this->org($r, $organization, 'teachers.assign');
        abort_unless($group->organization_id === $organization->id, 404);
        $data = $r->validate(['user_id' => 'required|integer|exists:users,id', 'is_lead' => 'boolean']);
        $teacher = User::findOrFail($data['user_id']);
        abort_unless($teacher->organizationRole($organization) === 'teacher', 422,
            'That user is not a teacher member of this institution.');
        DB::table('group_teachers')->updateOrInsert(
            ['student_group_id' => $group->id, 'user_id' => $teacher->id],
            ['is_lead' => (bool) ($data['is_lead'] ?? false), 'created_at' => now(), 'updated_at' => now()]
        );

        return back()->with('success', 'Teacher assigned to group.');
    }

    public function removeGroupTeacher(Request $r, Organization $organization, StudentGroup $group, User $teacher): RedirectResponse
    {
        $this->org($r, $organization, 'teachers.assign');
        abort_unless($group->organization_id === $organization->id, 404);
        DB::table('group_teachers')->where('student_group_id', $group->id)
            ->where('user_id', $teacher->id)->delete();

        return back()->with('success', 'Teacher removed from group.');
    }

    // ------------------------------------------------------------- teachers
    public function teachers(Request $r, Organization $organization): Response
    {
        $this->org($r, $organization, 'teachers.view');
        $teachers = $this->memberUsers($organization, 'teacher')->map(fn (User $u) => [
            ...$u->only(['id', 'name', 'email']),
            'teacher_type' => $u->teacherProfile?->teacher_type,
            'verified' => (bool) $u->teacherProfile?->is_verified,
            'groups' => $u->teacherGroups()->where('student_groups.organization_id', $organization->id)
                ->get(['student_groups.id', 'student_groups.name_en'])
                ->map(fn ($g) => ['id' => $g->id, 'name_en' => $g->name_en, 'is_lead' => (bool) $g->pivot->is_lead]),
            'courses' => Course::where('organization_id', $organization->id)
                ->whereHas('instructors', fn ($q) => $q->where('user_id', $u->id)->where('status', 'active'))
                ->get(['id', 'title_en']),
        ]);

        return Inertia::render('Institution/Org/Teachers', [
            ...$this->context($r, $organization),
            'teachers' => $teachers->values(),
            'groups' => $organization->groups()->orderBy('name_en')->get(['id', 'name_en', 'code']),
            'limits' => $this->service->limits($organization),
            'canAssign' => $r->user()->hasOrgPermission($organization, 'teachers.assign'),
        ]);
    }

    public function addTeacher(Request $r, Organization $organization): RedirectResponse
    {
        $this->org($r, $organization, 'teachers.assign');
        $data = $r->validate(['email' => 'required|email|exists:users,email']);
        $teacher = User::where('email', Str::lower(trim($data['email'])))->firstOrFail();
        abort_unless($teacher->teacherProfile?->is_verified, 422,
            'That user is not a verified teacher yet. Ask them to complete teacher verification first.');
        $this->service->attachMember($organization, $teacher, 'teacher');
        $this->audit->log('institution.teacher-added', $r->user(), $organization, null, ['teacher_id' => $teacher->id]);

        return back()->with('success', 'Teacher added to this institution.');
    }

    public function removeTeacher(Request $r, Organization $organization, User $teacher): RedirectResponse
    {
        $this->org($r, $organization, 'teachers.assign');
        abort_unless($teacher->organizationRole($organization) === 'teacher', 404);
        DB::table('organization_user')
            ->where('organization_id', $organization->id)->where('user_id', $teacher->id)->delete();
        DB::table('group_teachers')->where('user_id', $teacher->id)
            ->whereIn('student_group_id', $organization->groups()->pluck('id'))->delete();

        return back()->with('success', 'Teacher removed from this institution.');
    }

    // ------------------------------------------------------------- courses
    public function courses(Request $r, Organization $organization): Response
    {
        $this->org($r, $organization, 'courses.view');

        return Inertia::render('Institution/Org/Courses', [
            ...$this->context($r, $organization),
            'assignments' => $organization->courseAssignments()->where('status', 'active')
                ->with(['course:id,title_en,title_ne,slug,access_type,price,organization_id,owner_type', 'group:id,name_en,code'])
                ->latest()->get()
                ->map(fn ($a) => [...$a->only(['id', 'course_id', 'student_group_id', 'status']),
                    'course' => $a->course, 'group' => $a->group,
                    'enrolled' => Enrollment::where('course_id', $a->course_id)
                        ->where('organization_id', $organization->id)->where('status', 'active')->count()]),
            'availableCourses' => Course::where('status', 'published')
                ->where(fn ($q) => $q->where('organization_id', $organization->id)
                    ->orWhere('access_type', 'free'))
                ->orderBy('title_en')->limit(200)
                ->get(['id', 'title_en', 'access_type', 'price', 'organization_id']),
            'groups' => $organization->groups()->orderBy('name_en')->get(['id', 'name_en', 'code']),
            'canAssign' => $r->user()->hasOrgPermission($organization, 'courses.assign'),
        ]);
    }

    public function assignCourse(Request $r, Organization $organization): RedirectResponse
    {
        $this->org($r, $organization, 'courses.assign');
        $data = $r->validate([
            'course_id' => 'required|integer|exists:courses,id',
            'group_id' => 'nullable|integer',
        ]);
        $course = Course::findOrFail($data['course_id']);
        $group = ! empty($data['group_id']) ? $organization->groups()->findOrFail($data['group_id']) : null;
        $assignment = $this->service->assignCourse($organization, $course, $group, $r->user());
        $this->audit->log('institution.course-assigned', $r->user(), $organization, null,
            ['assignment_id' => $assignment->id, 'course_id' => $course->id, 'group_id' => $group?->id]);

        return back()->with('success', 'Course assigned and students enrolled.');
    }

    public function unassignCourse(Request $r, Organization $organization, OrganizationCourseAssignment $assignment): RedirectResponse
    {
        $this->org($r, $organization, 'courses.assign');
        abort_unless($assignment->organization_id === $organization->id, 404);
        $this->service->unassignCourse($assignment);

        return back()->with('success', 'Course unassigned. Organization-sourced enrollments cancelled.');
    }

    // ------------------------------------------------------------- tests
    public function tests(Request $r, Organization $organization): Response
    {
        $this->org($r, $organization, 'tests.view');

        return Inertia::render('Institution/Org/Tests', [
            ...$this->context($r, $organization),
            'orgTests' => ExamTest::where('organization_id', $organization->id)
                ->withCount(['testQuestions', 'attempts'])->latest()->get()
                ->map(fn ($t) => $t->only(['id', 'title_en', 'title_ne', 'slug', 'status', 'test_type',
                    'visibility', 'duration_minutes', 'total_marks', 'test_questions_count', 'attempts_count'])),
            'assignableTests' => ExamTest::where('status', 'published')->whereNotNull('published_version_id')
                ->where(fn ($q) => $q->where('visibility', 'platform')
                    ->orWhere(fn ($o) => $o->where('visibility', 'organization')
                        ->where('organization_id', $organization->id)))
                ->orderBy('title_en')->limit(200)->get(['id', 'title_en', 'test_type', 'visibility']),
            'assignments' => $organization->testAssignments()
                ->with(['test:id,title_en', 'group:id,name_en', 'user:id,name'])->latest()->get(),
            'groups' => $organization->groups()->orderBy('name_en')->get(['id', 'name_en', 'code']),
            'students' => $this->memberUsers($organization, 'student')->map(fn ($u) => $u->only(['id', 'name', 'email'])),
            'canAssign' => $r->user()->hasOrgPermission($organization, 'tests.assign'),
            'canManage' => $r->user()->hasOrgPermission($organization, 'tests.manage'),
        ]);
    }

    public function assignTest(Request $r, Organization $organization): RedirectResponse
    {
        $this->org($r, $organization, 'tests.assign');
        $data = $r->validate([
            'exam_test_id' => 'required|integer|exists:exam_tests,id',
            'group_id' => 'nullable|integer',
            'user_id' => 'nullable|integer',
            'due_at' => 'nullable|date',
        ]);
        $test = ExamTest::findOrFail($data['exam_test_id']);
        abort_unless($test->status === 'published' && $test->published_version_id, 422,
            'Only published tests can be assigned.');
        abort_if($test->visibility === 'organization' && $test->organization_id !== $organization->id,
            403, 'That test belongs to another organization.');
        abort_if($test->visibility === 'private', 403, 'Private tests cannot be assigned.');
        $group = ! empty($data['group_id']) ? $organization->groups()->findOrFail($data['group_id']) : null;
        $student = null;
        if (! empty($data['user_id'])) {
            $student = User::findOrFail($data['user_id']);
            abort_unless($student->organizationRole($organization) === 'student', 422,
                'That user is not a student member of this institution.');
        }
        $assignment = TestAssignment::create([
            'exam_test_id' => $test->id, 'organization_id' => $organization->id,
            'student_group_id' => $group?->id, 'user_id' => $student?->id,
            'assigned_by' => $r->user()->id, 'due_at' => $data['due_at'] ?? null,
        ]);
        $recipients = $student ? collect([$student])
            : ($group ? $group->students()->get() : $this->memberUsers($organization, 'student'));
        $this->service->notifyMembers($organization, $recipients, 'Test assigned',
            "{$test->title_en} was assigned by {$organization->name}.",
            route('student.tests.show', $test->id));
        $this->audit->log('institution.test-assigned', $r->user(), $organization, null,
            ['assignment_id' => $assignment->id, 'test_id' => $test->id]);

        return back()->with('success', 'Test assigned and students notified.');
    }

    public function unassignTest(Request $r, Organization $organization, TestAssignment $assignment): RedirectResponse
    {
        $this->org($r, $organization, 'tests.assign');
        abort_unless($assignment->organization_id === $organization->id, 404);
        $assignment->delete();

        return back()->with('success', 'Test assignment removed.');
    }

    // ------------------------------------------------------------- schedules
    public function schedules(Request $r, Organization $organization): Response
    {
        $this->org($r, $organization, 'schedules.view');

        return Inertia::render('Institution/Org/Schedules', [
            ...$this->context($r, $organization),
            'schedules' => $organization->schedules()
                ->with(['group:id,name_en', 'test:id,title_en'])
                ->orderBy('starts_at')->get(),
            'groups' => $organization->groups()->orderBy('name_en')->get(['id', 'name_en', 'code']),
            'tests' => ExamTest::where('status', 'published')
                ->where(fn ($q) => $q->where('visibility', 'platform')
                    ->orWhere(fn ($o) => $o->where('visibility', 'organization')
                        ->where('organization_id', $organization->id)))
                ->orderBy('title_en')->limit(200)->get(['id', 'title_en']),
            'canManage' => $r->user()->hasOrgPermission($organization, 'schedules.manage'),
        ]);
    }

    public function storeSchedule(Request $r, Organization $organization): RedirectResponse
    {
        $this->org($r, $organization, 'schedules.manage');
        $data = $this->validateSchedule($r, $organization);
        $schedule = $organization->schedules()->create([...$data, 'created_by' => $r->user()->id]);
        $recipients = $schedule->student_group_id
            ? $schedule->group->students()->get()
            : $this->memberUsers($organization, 'student');
        $this->service->notifyMembers($organization, $recipients, 'Examination scheduled',
            "{$schedule->title} on {$schedule->starts_at->format('d M Y, h:i A')} at {$organization->name}.",
            route('student.institutions.schedules'));
        $this->audit->log('institution.schedule-created', $r->user(), $organization, null, ['schedule_id' => $schedule->id]);

        return back()->with('success', 'Schedule created and students notified.');
    }

    private function validateSchedule(Request $r, Organization $org): array
    {
        $data = $r->validate([
            'title' => 'required|string|max:255',
            'exam_test_id' => 'nullable|integer|exists:exam_tests,id',
            'group_id' => 'nullable|integer',
            'starts_at' => 'required|date',
            'ends_at' => 'nullable|date|after:starts_at',
            'venue' => 'nullable|string|max:255',
            'mode' => 'required|in:online,offline',
            'instructions' => 'nullable|string|max:3000',
            'status' => 'nullable|in:scheduled,completed,cancelled',
        ]);
        $data['student_group_id'] = ! empty($data['group_id'])
            ? $org->groups()->findOrFail($data['group_id'])->id : null;
        unset($data['group_id']);
        if (! empty($data['exam_test_id'])) {
            $test = ExamTest::findOrFail($data['exam_test_id']);
            abort_if($test->visibility === 'organization' && $test->organization_id !== $org->id,
                403, 'That test belongs to another organization.');
        }

        return $data;
    }

    public function updateSchedule(Request $r, Organization $organization, ExaminationSchedule $schedule): RedirectResponse
    {
        $this->org($r, $organization, 'schedules.manage');
        abort_unless($schedule->organization_id === $organization->id, 404);
        $schedule->update($this->validateSchedule($r, $organization));

        return back()->with('success', 'Schedule updated.');
    }

    public function destroySchedule(Request $r, Organization $organization, ExaminationSchedule $schedule): RedirectResponse
    {
        $this->org($r, $organization, 'schedules.manage');
        abort_unless($schedule->organization_id === $organization->id, 404);
        $schedule->delete();

        return back()->with('success', 'Schedule deleted.');
    }

    // ------------------------------------------------------------- attendance
    public function attendance(Request $r, Organization $organization): Response
    {
        $this->org($r, $organization, 'attendance.view');
        $sessions = $organization->attendanceSessions()
            ->with(['group:id,name_en', 'records:id,attendance_session_id,status'])
            ->orderByDesc('session_date')->limit(50)->get()
            ->map(fn ($s) => [...$s->only(['id', 'title', 'student_group_id']),
                'session_date' => $s->session_date->toDateString(),
                'group' => $s->group,
                'present' => $s->records->whereIn('status', ['present', 'late'])->count(),
                'total' => $s->records->count()]);

        return Inertia::render('Institution/Org/Attendance', [
            ...$this->context($r, $organization),
            'sessions' => $sessions,
            'groups' => $organization->groups()->orderBy('name_en')->get(['id', 'name_en', 'code']),
            'students' => $this->memberUsers($organization, 'student')->map(fn ($u) => $u->only(['id', 'name', 'email'])),
            'groupRosters' => $organization->groups()->with('students:id,name,email')->get()
                ->mapWithKeys(fn ($g) => [$g->id => $g->students->map(fn ($u) => $u->only(['id', 'name', 'email']))->values()]),
            'attendancePercent30d' => $this->attendancePercent($organization),
            'canMark' => $r->user()->hasOrgPermission($organization, 'attendance.mark'),
        ]);
    }

    public function storeAttendance(Request $r, Organization $organization): RedirectResponse
    {
        $this->org($r, $organization, 'attendance.mark');
        $data = $r->validate([
            'title' => 'required|string|max:255',
            'session_date' => 'required|date',
            'group_id' => 'nullable|integer',
            'course_id' => 'nullable|integer|exists:courses,id',
            'records' => 'required|array|min:1',
            'records.*.user_id' => 'required|integer',
            'records.*.status' => 'required|in:present,absent,late,excused',
            'records.*.remarks' => 'nullable|string|max:255',
        ]);
        $group = ! empty($data['group_id']) ? $organization->groups()->findOrFail($data['group_id']) : null;

        // Teachers may only mark groups they are assigned to.
        if ($r->user()->organizationRole($organization) === 'teacher' && $group
            && ! $group->teachers()->where('users.id', $r->user()->id)->exists()
            && ! $r->user()->hasOrgPermission($organization, 'groups.manage')) {
            abort(403, 'You are not assigned to that group.');
        }

        DB::transaction(function () use ($r, $organization, $data, $group) {
            $session = AttendanceSession::create([
                'organization_id' => $organization->id,
                'student_group_id' => $group?->id,
                'course_id' => $data['course_id'] ?? null,
                'title' => $data['title'],
                'session_date' => $data['session_date'],
                'marked_by' => $r->user()->id,
            ]);
            foreach ($data['records'] as $record) {
                $student = User::find($record['user_id']);
                if (! $student || $student->organizationRole($organization) !== 'student') {
                    throw ValidationException::withMessages([
                        'records' => 'Every attendance record must be a student member of this institution.',
                    ]);
                }
                AttendanceRecord::updateOrCreate(
                    ['attendance_session_id' => $session->id, 'user_id' => $student->id],
                    ['status' => $record['status'], 'remarks' => $record['remarks'] ?? null]
                );
            }
        });
        $this->audit->log('institution.attendance-marked', $r->user(), $organization);

        return back()->with('success', 'Attendance saved.');
    }

    public function updateAttendanceRecord(Request $r, Organization $organization, AttendanceRecord $record): RedirectResponse
    {
        $this->org($r, $organization, 'attendance.mark');
        abort_unless($record->session->organization_id === $organization->id, 404);
        $data = $r->validate(['status' => 'required|in:present,absent,late,excused',
            'remarks' => 'nullable|string|max:255']);
        $record->update($data);

        return back()->with('success', 'Attendance record updated.');
    }

    // ------------------------------------------------------------- analytics / reports
    public function analytics(Request $r, Organization $organization): Response
    {
        $this->org($r, $organization, 'analytics.view');
        $org = $organization;
        $orgTestIds = ExamTest::where('organization_id', $org->id)->pluck('id');
        $attempts = ExamAttempt::whereIn('exam_test_id', $orgTestIds)
            ->whereIn('status', ['submitted', 'auto_submitted']);

        $byGroup = $org->groups()->orderBy('name_en')->get()->map(function (StudentGroup $group) use ($org) {
            $ids = $group->students()->pluck('users.id');
            $avg = ExamAttempt::whereIn('user_id', $ids)
                ->whereHas('test', fn ($q) => $q->where('organization_id', $org->id))
                ->whereIn('status', ['submitted', 'auto_submitted'])->avg('percentage');
            $attTotal = AttendanceRecord::whereIn('user_id', $ids)
                ->whereHas('session', fn ($q) => $q->where('organization_id', $org->id))->count();
            $attPresent = AttendanceRecord::whereIn('user_id', $ids)
                ->whereHas('session', fn ($q) => $q->where('organization_id', $org->id))
                ->whereIn('status', ['present', 'late'])->count();

            return ['id' => $group->id, 'name_en' => $group->name_en, 'code' => $group->code,
                'students' => $ids->count(),
                'avg_score' => $avg !== null ? round((float) $avg, 1) : null,
                'attendance_percent' => $attTotal ? round($attPresent / $attTotal * 100, 1) : null];
        });

        $weakTopics = DB::table('attempt_questions')
            ->join('exam_attempts', 'exam_attempts.id', '=', 'attempt_questions.exam_attempt_id')
            ->join('exam_tests', 'exam_tests.id', '=', 'exam_attempts.exam_test_id')
            ->leftJoin('topics', 'topics.id', '=', 'attempt_questions.topic_id')
            ->leftJoin('subjects', 'subjects.id', '=', 'attempt_questions.subject_id')
            ->where('exam_tests.organization_id', $org->id)
            ->whereNotNull('attempt_questions.is_correct')
            ->whereNotNull('attempt_questions.topic_id')
            ->groupBy('attempt_questions.topic_id', 'topics.name_en', 'subjects.name_en')
            ->selectRaw('topics.name_en as topic, subjects.name_en as subject, COUNT(*) as attempted, SUM(attempt_questions.is_correct) as correct')
            ->havingRaw('COUNT(*) >= 3')
            ->get()
            ->map(fn ($row) => ['topic' => $row->topic, 'subject' => $row->subject,
                'attempted' => (int) $row->attempted,
                'accuracy' => round($row->correct / $row->attempted * 100, 1)])
            ->sortBy('accuracy')->take(10)->values();

        return Inertia::render('Institution/Org/Analytics', [
            ...$this->context($r, $org),
            'summary' => [
                'students' => $org->studentMembers()->count(),
                'teachers' => $org->teacherMembers()->count(),
                'attempts' => (clone $attempts)->count(),
                'avg_score' => ($v = (clone $attempts)->avg('percentage')) !== null ? round((float) $v, 1) : null,
                'pass_rate' => ($total = (clone $attempts)->count()) > 0
                    ? round((clone $attempts)->where('passed', true)->count() / $total * 100, 1) : null,
                'attendance_percent_30d' => $this->attendancePercent($org),
                'course_progress_avg' => ($v = Enrollment::where('organization_id', $org->id)
                    ->where('status', 'active')->avg('progress_percent')) !== null ? round((float) $v, 1) : null,
            ],
            'byGroup' => $byGroup,
            'byTest' => ExamTest::where('organization_id', $org->id)->withCount('attempts')
                ->orderBy('title_en')->get()->map(fn ($t) => [
                    'id' => $t->id, 'title_en' => $t->title_en, 'attempts' => $t->attempts_count,
                    'avg_score' => ($v = ExamAttempt::where('exam_test_id', $t->id)
                        ->whereIn('status', ['submitted', 'auto_submitted'])->avg('percentage')) !== null
                        ? round((float) $v, 1) : null,
                ]),
            'weakTopics' => $weakTopics,
            'comparative' => $this->comparativeAnalytics($org, $byGroup),
            'canExport' => $r->user()->hasOrgPermission($org, 'reports.export'),
        ]);
    }


    /** Phase 11: participation, score bands, period comparison, group ranking (org-scoped). */
    private function comparativeAnalytics(Organization $org, $byGroup): array
    {
        $studentIds = $org->studentMembers()->pluck('users.id');
        $orgTestIds = ExamTest::where('organization_id', $org->id)->pluck('id');
        $attempts = ExamAttempt::whereIn('exam_test_id', $orgTestIds)
            ->whereIn('status', ['submitted', 'auto_submitted']);
        $activeStudents = (clone $attempts)->where('submitted_at', '>=', now()->subDays(30))
            ->distinct('user_id')->count('user_id');
        $bands = ['0-39' => 0, '40-59' => 0, '60-79' => 0, '80-100' => 0];
        foreach ((clone $attempts)->pluck('percentage') as $pct) {
            if ($pct === null) continue;
            $bands[$pct < 40 ? '0-39' : ($pct < 60 ? '40-59' : ($pct < 80 ? '60-79' : '80-100'))]++;
        }
        $currentAvg = (clone $attempts)->where('submitted_at', '>=', now()->subDays(30))->avg('percentage');
        $previousAvg = (clone $attempts)->whereBetween('submitted_at', [now()->subDays(60), now()->subDays(30)])->avg('percentage');
        $ranking = collect($byGroup)->filter(fn ($g) => $g['avg_score'] !== null)
            ->sortByDesc('avg_score')->values()
            ->map(fn ($g, $i) => [...$g, 'rank' => $i + 1])->all();
        return [
            'participation' => [
                'students' => $studentIds->count(),
                'active_students_30d' => $activeStudents,
                'active_percent' => $studentIds->count() ? round($activeStudents / $studentIds->count() * 100, 1) : null,
                'attempts_30d' => (clone $attempts)->where('submitted_at', '>=', now()->subDays(30))->count(),
                'attendance_percent_30d' => $this->attendancePercent($org),
            ],
            'score_bands' => collect($bands)->map(fn ($c, $label) => ['band' => $label, 'count' => $c])->values()->all(),
            'period_comparison' => [
                'current_avg' => $currentAvg !== null ? round((float) $currentAvg, 1) : null,
                'previous_avg' => $previousAvg !== null ? round((float) $previousAvg, 1) : null,
                'change' => ($currentAvg !== null && $previousAvg !== null) ? round((float) $currentAvg - (float) $previousAvg, 1) : null,
            ],
            'group_ranking' => $ranking,
        ];
    }

    public function reports(Request $r, Organization $organization): Response
    {
        $this->org($r, $organization, 'reports.view');

        return Inertia::render('Institution/Org/Reports', [
            ...$this->context($r, $organization),
            'canExport' => $r->user()->hasOrgPermission($organization, 'reports.export'),
        ]);
    }

    public function export(Request $r, Organization $organization, string $type): StreamedResponse
    {
        $this->org($r, $organization, 'reports.export');
        abort_unless(in_array($type, ['students', 'attendance', 'results', 'progress'], true), 404);
        $org = $organization;
        $this->audit->log('institution.report-exported', $r->user(), $org, null, ['type' => $type]);

        return response()->streamDownload(function () use ($org, $type) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            if ($type === 'students') {
                fputcsv($out, ['name', 'email', 'phone', 'groups', 'avg_score', 'attendance_percent']);
                foreach ($org->studentMembers()->orderBy('name')->get() as $student) {
                    $row = $this->studentRow($org, $student);
                    fputcsv($out, [$row['name'], $row['email'], $row['phone'],
                        collect($row['groups'])->pluck('code')->implode('|'),
                        $row['avg_score'], $row['attendance_percent']]);
                }
            } elseif ($type === 'attendance') {
                fputcsv($out, ['date', 'session', 'group', 'student', 'email', 'status', 'remarks']);
                AttendanceRecord::whereHas('session', fn ($q) => $q->where('organization_id', $org->id))
                    ->with(['session.group', 'user'])->orderBy('id')
                    ->chunk(500, function ($records) use ($out) {
                        foreach ($records as $record) {
                            fputcsv($out, [$record->session->session_date->toDateString(),
                                $record->session->title, $record->session->group?->code,
                                $record->user->name, $record->user->email,
                                $record->status, $record->remarks]);
                        }
                    });
            } elseif ($type === 'results') {
                fputcsv($out, ['student', 'email', 'test', 'score', 'percentage', 'passed', 'submitted_at']);
                ExamAttempt::whereHas('test', fn ($q) => $q->where('organization_id', $org->id))
                    ->whereIn('status', ['submitted', 'auto_submitted'])
                    ->with(['user:id,name,email', 'test:id,title_en'])->orderBy('id')
                    ->chunk(500, function ($attempts) use ($out) {
                        foreach ($attempts as $a) {
                            fputcsv($out, [$a->user->name, $a->user->email, $a->test?->title_en,
                                $a->score, $a->percentage, $a->passed ? 'yes' : 'no',
                                $a->submitted_at?->toDateTimeString()]);
                        }
                    });
            } else {
                fputcsv($out, ['student', 'email', 'course', 'status', 'progress_percent', 'enrolled_at']);
                Enrollment::where('organization_id', $org->id)
                    ->with(['user:id,name,email', 'course:id,title_en'])->orderBy('id')
                    ->chunk(500, function ($enrollments) use ($out) {
                        foreach ($enrollments as $e) {
                            fputcsv($out, [$e->user->name, $e->user->email, $e->course?->title_en,
                                $e->status, $e->progress_percent, $e->enrolled_at?->toDateTimeString()]);
                        }
                    });
            }
            fclose($out);
        }, "institution-{$type}-{$org->slug}.csv", ['Content-Type' => 'text/csv']);
    }

    // ------------------------------------------------------------- subscription / invoices
    public function subscription(Request $r, Organization $organization): Response
    {
        $this->org($r, $organization, 'subscription.view');

        return Inertia::render('Institution/Org/Subscription', [
            ...$this->context($r, $organization),
            'current' => $organization->currentSubscription()?->load('plan'),
            'history' => $organization->subscriptions()->with('plan')->latest()->get(),
            'plans' => SubscriptionPlan::where('is_active', true)->orderBy('sort_order')->get(),
            'limits' => $this->service->limits($organization),
            'canPay' => $r->user()->hasOrgPermission($organization, 'invoices.pay'),
        ]);
    }

    /** Upgrade request: creates an issued invoice; admin confirms payment. */
    public function requestUpgrade(Request $r, Organization $organization): RedirectResponse
    {
        $this->org($r, $organization, 'invoices.pay');
        $data = $r->validate(['plan_id' => 'required|integer|exists:subscription_plans,id']);
        $plan = SubscriptionPlan::findOrFail($data['plan_id']);
        abort_unless($plan->is_active, 422, 'That plan is not available.');

        $invoice = InstitutionInvoice::create([
            'organization_id' => $organization->id,
            'subscription_plan_id' => $plan->id,
            'invoice_number' => 'INV-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
            'items' => [['description' => "{$plan->name_en} subscription ({$plan->duration_days} days)",
                'amount' => (float) $plan->price]],
            'subtotal' => $plan->price, 'tax_percent' => 0, 'tax_amount' => 0,
            'total' => $plan->price, 'currency' => $plan->currency,
            'status' => 'issued', 'issued_at' => now(), 'due_at' => now()->addDays(14),
            'notes' => 'Upgrade request. Pay manually and ask the platform admin to confirm.',
            'created_by' => $r->user()->id,
        ]);
        $this->audit->log('institution.upgrade-requested', $r->user(), $organization, null,
            ['invoice_id' => $invoice->id, 'plan_id' => $plan->id]);

        return redirect()->route('institution.org.invoices', $organization->slug)
            ->with('success', "Invoice {$invoice->invoice_number} issued for the {$plan->name_en} plan. "
                .'It activates after the platform admin confirms payment.');
    }

    public function invoices(Request $r, Organization $organization): Response
    {
        $this->org($r, $organization, 'invoices.view');

        return Inertia::render('Institution/Org/Invoices', [
            ...$this->context($r, $organization),
            'invoices' => $organization->invoices()->with('plan:id,name_en')->latest()->get()
                ->map(fn ($i) => [...$i->toArray(), 'display_status' => $i->displayStatus()]),
        ]);
    }

    public function invoicePrint(Request $r, Organization $organization, InstitutionInvoice $invoice): Response
    {
        $this->org($r, $organization, 'invoices.view');
        abort_unless($invoice->organization_id === $organization->id, 404);

        return Inertia::render('Institution/Org/InvoicePrint', [
            ...$this->context($r, $organization),
            'invoice' => [...$invoice->load('plan')->toArray(), 'display_status' => $invoice->displayStatus()],
        ]);
    }
}
