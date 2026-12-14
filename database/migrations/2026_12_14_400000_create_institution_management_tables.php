<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8 — Multi-Institution Management.
 * Organization-scoped roles/permissions, invitations, groups/batches,
 * course/test assignments, schedules, attendance, subscriptions/invoices.
 * One user account may belong to many organizations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $t) {
            $t->string('logo_path')->nullable();
            $t->string('cover_path')->nullable();
            $t->text('description_en')->nullable();
            $t->text('description_ne')->nullable();
            $t->string('pan_vat')->nullable();
            $t->string('province')->nullable()->index();
            $t->string('established_year_bs', 10)->nullable();
            $t->string('verification_status', 20)->default('pending')->index();
            $t->timestamp('verified_at')->nullable();
            $t->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $t->boolean('is_public')->default(false)->index();
        });

        Schema::table('users', function (Blueprint $t) {
            $t->boolean('must_change_password')->default(false);
        });

        Schema::create('organization_roles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('slug');
            $t->json('permissions')->nullable();
            $t->boolean('is_system')->default(false)->index();
            $t->timestamps();
            $t->unique(['organization_id', 'slug']);
        });

        Schema::table('organization_user', function (Blueprint $t) {
            $t->foreignId('organization_role_id')->nullable()->constrained('organization_roles')->nullOnDelete();
        });

        Schema::create('organization_invitations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->string('email')->index();
            $t->foreignId('organization_role_id')->nullable()->constrained('organization_roles')->nullOnDelete();
            $t->string('membership_role', 20)->default('staff');
            $t->string('token_hash', 64)->unique();
            $t->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('expires_at');
            $t->timestamp('accepted_at')->nullable();
            $t->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status', 20)->default('pending')->index(); // pending|accepted|revoked|expired
            $t->timestamps();
            $t->index(['organization_id', 'email', 'status']);
        });

        Schema::create('student_groups', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->string('name_en');
            $t->string('name_ne')->nullable();
            $t->string('code');
            $t->text('description')->nullable();
            $t->foreignId('examination_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('examination_category_id')->nullable()->constrained()->nullOnDelete();
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->string('status', 20)->default('active')->index(); // active|completed|archived
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['organization_id', 'code']);
        });

        Schema::create('group_students', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_group_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->timestamp('joined_at')->nullable();
            $t->timestamps();
            $t->unique(['student_group_id', 'user_id']);
        });

        Schema::create('group_teachers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_group_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->boolean('is_lead')->default(false);
            $t->timestamps();
            $t->unique(['student_group_id', 'user_id']);
        });

        Schema::create('organization_course_assignments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('course_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_group_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('access_starts_at')->nullable();
            $t->timestamp('access_ends_at')->nullable();
            $t->string('status', 20)->default('active')->index();
            $t->timestamps();
            $t->index(['organization_id', 'course_id', 'status']);
        });

        Schema::table('enrollments', function (Blueprint $t) {
            $t->string('source', 30)->default('self')->index(); // self|organization|admin|order
            $t->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::create('test_assignments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exam_test_id')->constrained()->cascadeOnDelete();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_group_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('due_at')->nullable();
            $t->timestamps();
            $t->index(['exam_test_id', 'organization_id']);
            $t->index(['user_id', 'due_at']);
        });

        Schema::create('examination_schedules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('exam_test_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('student_group_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title');
            $t->timestamp('starts_at')->index();
            $t->timestamp('ends_at')->nullable();
            $t->string('venue')->nullable();
            $t->string('mode', 20)->default('online'); // online|offline
            $t->text('instructions')->nullable();
            $t->string('status', 20)->default('scheduled')->index();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('attendance_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_group_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('live_class_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('examination_schedule_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title');
            $t->date('session_date')->index();
            $t->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['organization_id', 'session_date']);
        });

        Schema::create('attendance_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('attendance_session_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('status', 20)->default('present')->index(); // present|absent|late|excused
            $t->string('remarks')->nullable();
            $t->timestamps();
            $t->unique(['attendance_session_id', 'user_id']);
            $t->index(['user_id', 'status']);
        });

        Schema::create('subscription_plans', function (Blueprint $t) {
            $t->id();
            $t->string('name_en');
            $t->string('name_ne')->nullable();
            $t->string('slug')->unique();
            $t->decimal('price', 10, 2)->default(0);
            $t->string('currency', 3)->default('NPR');
            $t->unsignedInteger('duration_days')->default(365);
            $t->unsignedInteger('student_limit')->nullable();
            $t->unsignedInteger('teacher_limit')->nullable();
            $t->json('features')->nullable();
            $t->boolean('is_active')->default(true)->index();
            $t->integer('sort_order')->default(0);
            $t->timestamps();
        });

        Schema::create('organization_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('subscription_plan_id')->constrained()->cascadeOnDelete();
            $t->string('status', 20)->default('trial')->index(); // trial|active|expired|cancelled
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable()->index();
            $t->timestamp('trial_ends_at')->nullable();
            $t->boolean('auto_renew')->default(false);
            $t->timestamps();
            $t->index(['organization_id', 'status', 'ends_at']);
        });

        Schema::create('institution_invoices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('organization_subscription_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('subscription_plan_id')->nullable()->constrained()->nullOnDelete();
            $t->string('invoice_number')->unique();
            $t->json('items')->nullable();
            $t->decimal('subtotal', 12, 2)->default(0);
            $t->decimal('tax_percent', 5, 2)->default(0);
            $t->decimal('tax_amount', 12, 2)->default(0);
            $t->decimal('total', 12, 2)->default(0);
            $t->string('currency', 3)->default('NPR');
            $t->string('status', 20)->default('draft')->index(); // draft|issued|paid|overdue|cancelled
            $t->timestamp('issued_at')->nullable();
            $t->timestamp('due_at')->nullable()->index();
            $t->timestamp('paid_at')->nullable();
            $t->string('payment_method')->nullable();
            $t->string('payment_reference')->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        $this->seedPlansAndBackfill();
    }

    private function seedPlansAndBackfill(): void
    {
        $now = now();
        $plans = [
            ['Free', 'नि:शुल्क', 'free', 0, 365, 50, 5, ['Up to 50 students', 'Up to 5 teachers', 'Groups, attendance and reports'], 1],
            ['Starter', 'स्टार्टर', 'starter', 9999, 365, 200, 20, ['Up to 200 students', 'Up to 20 teachers', 'Everything in Free'], 2],
            ['Professional', 'प्रोफेसनल', 'professional', 24999, 365, 1000, 100, ['Up to 1000 students', 'Up to 100 teachers', 'Everything in Starter', 'Priority support'], 3],
        ];
        foreach ($plans as [$en, $ne, $slug, $price, $days, $students, $teachers, $features, $sort]) {
            DB::table('subscription_plans')->updateOrInsert(
                ['slug' => $slug],
                ['name_en' => $en, 'name_ne' => $ne, 'price' => $price, 'currency' => 'NPR',
                 'duration_days' => $days, 'student_limit' => $students, 'teacher_limit' => $teachers,
                 'features' => json_encode($features), 'is_active' => true, 'sort_order' => $sort,
                 'created_at' => $now, 'updated_at' => $now]
            );
        }

        // Backfill existing organizations: description, verification,
        // system roles, membership role links, Free trial subscription.
        $all = \App\Domain\Institution\OrgPermissions::all();
        $systemRoles = [
            'owner' => ['Owner', $all],
            'admin' => ['Admin', array_values(array_diff($all, ['profile.delete', 'profile.transfer']))],
            'teacher' => ['Teacher', ['students.view', 'groups.view', 'attendance.mark', 'attendance.view', 'analytics.view', 'tests.assign', 'schedules.view']],
            'staff' => ['Staff', ['students.view', 'students.manage', 'students.import', 'attendance.mark', 'attendance.view', 'reports.view', 'schedules.view', 'groups.view']],
            'student' => ['Student', ['self.view']],
        ];

        foreach (DB::table('organizations')->get() as $org) {
            DB::table('organizations')->where('id', $org->id)->update([
                'description_en' => $org->description,
                'verification_status' => $org->status === 'active' ? 'verified' : 'suspended',
                'verified_at' => $org->status === 'active' ? $now : null,
                'is_public' => $org->status === 'active',
            ]);

            $roleIds = [];
            foreach ($systemRoles as $slug => [$name, $permissions]) {
                DB::table('organization_roles')->updateOrInsert(
                    ['organization_id' => $org->id, 'slug' => $slug],
                    ['name' => $name, 'permissions' => json_encode($permissions),
                     'is_system' => true, 'created_at' => $now, 'updated_at' => $now]
                );
                $roleIds[$slug] = DB::table('organization_roles')
                    ->where('organization_id', $org->id)->where('slug', $slug)->value('id');
            }

            foreach (DB::table('organization_user')->where('organization_id', $org->id)->get() as $member) {
                DB::table('organization_user')->where('id', $member->id)->update([
                    'organization_role_id' => $roleIds[$member->membership_role] ?? $roleIds['staff'],
                ]);
            }

            $freePlanId = DB::table('subscription_plans')->where('slug', 'free')->value('id');
            if ($freePlanId && ! DB::table('organization_subscriptions')->where('organization_id', $org->id)->exists()) {
                DB::table('organization_subscriptions')->insert([
                    'organization_id' => $org->id,
                    'subscription_plan_id' => $freePlanId,
                    'status' => 'trial',
                    'starts_at' => $now,
                    'ends_at' => $now->copy()->addDays(30),
                    'trial_ends_at' => $now->copy()->addDays(30),
                    'auto_renew' => false,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        foreach (['institution_invoices', 'organization_subscriptions', 'subscription_plans',
                  'attendance_records', 'attendance_sessions', 'examination_schedules',
                  'test_assignments', 'organization_course_assignments', 'group_teachers',
                  'group_students', 'student_groups', 'organization_invitations'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('enrollments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('organization_id');
            $t->dropColumn('source');
        });
        Schema::table('organization_user', fn (Blueprint $t) => $t->dropConstrainedForeignId('organization_role_id'));
        Schema::dropIfExists('organization_roles');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('must_change_password'));
        Schema::table('organizations', function (Blueprint $t) {
            $t->dropConstrainedForeignId('verified_by');
            $t->dropColumn(['logo_path', 'cover_path', 'description_en', 'description_ne', 'pan_vat',
                'province', 'established_year_bs', 'verification_status', 'verified_at', 'is_public']);
        });
    }
};
