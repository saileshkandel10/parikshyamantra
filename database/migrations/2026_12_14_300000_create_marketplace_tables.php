<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Phase 7 — Multi-Teacher LMS and Marketplace.
 * Teacher types/profiles, course ownership + co-instructors, curriculum
 * sections, assignments, live classes, announcements, commission rules,
 * immutable financial ledger and payout requests.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('teacher_profiles', function (Blueprint $t) {
            // internal|external|guest|assistant|academic_reviewer
            $t->string('teacher_type', 30)->default('external')->index();
            $t->string('slug')->nullable()->unique();
            $t->string('headline_en')->nullable();
            $t->string('headline_ne')->nullable();
            $t->text('bio_en')->nullable();
            $t->text('bio_ne')->nullable();
            $t->string('intro_video_url', 1024)->nullable();
            $t->json('social_links')->nullable();
            $t->boolean('is_public')->default(false)->index();
            // pending|verified|rejected|suspended
            $t->string('verification_status', 20)->default('pending')->index();
            $t->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
        });
        // Backfill from Phase 2 columns.
        foreach (DB::table('teacher_profiles')->join('users', 'users.id', '=', 'teacher_profiles.user_id')
                     ->select('teacher_profiles.*', 'users.name as user_name')->get() as $p) {
            DB::table('teacher_profiles')->where('id', $p->id)->update([
                'teacher_type' => in_array($p->type, ['internal','external','guest','assistant','academic_reviewer'], true) ? $p->type : 'external',
                'headline_en' => $p->headline,
                'bio_en' => $p->bio,
                'verification_status' => $p->is_verified ? 'verified' : 'pending',
                'is_public' => $p->is_verified ? 1 : 0,
                'slug' => Str::slug($p->user_name).'-'.$p->user_id,
            ]);
        }

        Schema::create('teacher_specializations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('teacher_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('subject_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('examination_category_id')->nullable()->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['teacher_profile_id','subject_id'], 'teacher_spec_subject_unique');
            $t->unique(['teacher_profile_id','examination_category_id'], 'teacher_spec_category_unique');
        });

        Schema::table('courses', function (Blueprint $t) {
            $t->string('owner_type', 20)->default('teacher')->index(); // platform|teacher|organization
            $t->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->timestamp('published_at')->nullable();
        });
        DB::table('courses')->update(['owner_user_id' => DB::raw('teacher_id')]);
        DB::table('courses')->whereNull('teacher_id')->update(['owner_type' => 'platform']);
        DB::table('courses')->where('status', 'published')
            ->update(['published_at' => DB::raw('created_at'), 'approved_at' => DB::raw('created_at')]);

        Schema::create('course_instructors', function (Blueprint $t) {
            $t->id();
            $t->foreignId('course_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('instructor_role', 20)->default('co_instructor')->index(); // owner|co_instructor|assistant
            $t->decimal('revenue_share_percent', 5, 2)->default(0);
            $t->boolean('can_edit')->default(false);
            $t->boolean('can_manage_students')->default(false);
            $t->boolean('can_grade')->default(false);
            $t->boolean('can_view_course_earnings')->default(false);
            $t->string('status', 20)->default('invited')->index(); // invited|active|declined|removed
            $t->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('responded_at')->nullable();
            $t->timestamps();
            $t->unique(['course_id','user_id']);
            $t->index(['user_id','status']);
        });
        // Existing course teachers become owner instructors with full share.
        foreach (DB::table('courses')->whereNotNull('teacher_id')->get() as $c) {
            DB::table('course_instructors')->insertOrIgnore([
                'course_id' => $c->id, 'user_id' => $c->teacher_id,
                'instructor_role' => 'owner', 'revenue_share_percent' => 100,
                'can_edit' => 1, 'can_manage_students' => 1, 'can_grade' => 1,
                'can_view_course_earnings' => 1, 'status' => 'active',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        Schema::create('course_sections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('course_id')->constrained()->cascadeOnDelete();
            $t->string('title_en'); $t->string('title_ne')->nullable();
            $t->text('description_en')->nullable(); $t->text('description_ne')->nullable();
            $t->integer('sort_order')->default(0);
            $t->boolean('is_published')->default(true);
            $t->timestamps(); $t->softDeletes();
        });

        Schema::create('assignments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('course_id')->constrained()->cascadeOnDelete();
            $t->foreignId('course_section_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title_en'); $t->string('title_ne')->nullable();
            $t->text('instructions_en')->nullable(); $t->text('instructions_ne')->nullable();
            $t->timestamp('due_at')->nullable();
            $t->decimal('max_marks', 8, 2)->default(100);
            $t->boolean('allow_file')->default(true);
            $t->boolean('allow_text')->default(true);
            $t->string('status', 20)->default('published')->index(); // draft|published
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps(); $t->softDeletes();
        });

        Schema::create('assignment_submissions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('assignment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->text('text')->nullable();
            $t->string('file_path')->nullable(); // private disk
            $t->timestamp('submitted_at')->nullable();
            $t->string('status', 20)->default('submitted')->index(); // submitted|graded|returned
            $t->decimal('marks', 8, 2)->nullable();
            $t->text('feedback')->nullable();
            $t->foreignId('graded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('graded_at')->nullable();
            $t->timestamps();
            $t->unique(['assignment_id','user_id']);
        });

        Schema::create('live_classes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('course_id')->constrained()->cascadeOnDelete();
            $t->foreignId('host_user_id')->constrained('users')->cascadeOnDelete();
            $t->string('title_en'); $t->string('title_ne')->nullable();
            $t->text('description_en')->nullable(); $t->text('description_ne')->nullable();
            $t->timestamp('starts_at'); $t->timestamp('ends_at');
            $t->text('meeting_url'); // encrypted cast, never serialized to students
            $t->string('recording_url', 1024)->nullable();
            $t->string('status', 20)->default('scheduled')->index(); // scheduled|live|completed|cancelled
            $t->timestamps(); $t->softDeletes();
            $t->index(['course_id','starts_at']);
        });

        Schema::table('course_lessons', function (Blueprint $t) {
            $t->foreignId('course_section_id')->nullable()->constrained()->nullOnDelete();
            $t->text('content_en')->nullable();
            $t->text('content_ne')->nullable();
            $t->string('file_path')->nullable(); // private disk (pdf lessons)
            $t->foreignId('assignment_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('exam_test_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('live_class_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::create('course_announcements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('course_id')->constrained()->cascadeOnDelete();
            $t->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $t->string('title'); $t->text('body');
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->index(['course_id','published_at']);
        });

        Schema::create('course_review_comments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('course_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('action', 30); // submitted|under_review|approved|published|rejected|changes_requested
            $t->text('comment')->nullable();
            $t->timestamps();
        });

        Schema::create('commission_rules', function (Blueprint $t) {
            $t->id();
            $t->string('scope', 20)->index(); // platform|course|teacher
            $t->foreignId('course_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('teacher_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $t->decimal('platform_share_percent', 5, 2);
            $t->decimal('assistant_share_percent', 5, 2)->nullable();
            $t->date('effective_from')->nullable();
            $t->date('effective_to')->nullable();
            $t->boolean('is_active')->default(true)->index();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('payout_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->decimal('amount', 12, 2);
            $t->string('currency', 3)->default('NPR');
            $t->string('method', 20); // bank|esewa|khalti
            $t->string('account_name');
            $t->text('account_number'); // encrypted cast
            $t->string('account_last4', 8)->nullable();
            $t->string('status', 20)->default('requested')->index(); // requested|approved|paid|rejected
            $t->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('notes')->nullable();
            $t->timestamp('requested_at')->nullable();
            $t->timestamp('processed_at')->nullable();
            $t->timestamps();
            $t->index(['user_id','status']);
        });

        Schema::create('financial_transactions', function (Blueprint $t) {
            $t->id();
            $t->string('type', 40)->index();
            // sale|platform_commission|teacher_earning|assistant_compensation|payout|refund|adjustment
            $t->foreignId('beneficiary_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('payout_request_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('gross_amount', 12, 2)->default(0);
            $t->decimal('amount', 12, 2); // signed
            $t->string('currency', 3)->default('NPR');
            $t->string('status', 20)->default('pending')->index(); // pending|available|paid|reversed
            $t->timestamp('available_at')->nullable();
            $t->string('reference')->unique();
            $t->json('rule_snapshot')->nullable();
            $t->json('meta')->nullable();
            $t->timestamps();
            $t->index(['beneficiary_user_id','status']);
            $t->index(['order_id','type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_transactions');
        Schema::dropIfExists('payout_requests');
        Schema::dropIfExists('commission_rules');
        Schema::dropIfExists('course_review_comments');
        Schema::dropIfExists('course_announcements');
        Schema::table('course_lessons', function (Blueprint $t) {
            $t->dropConstrainedForeignId('live_class_id');
            $t->dropConstrainedForeignId('exam_test_id');
            $t->dropConstrainedForeignId('assignment_id');
            $t->dropColumn(['file_path','content_ne','content_en']);
            $t->dropConstrainedForeignId('course_section_id');
        });
        Schema::dropIfExists('live_classes');
        Schema::dropIfExists('assignment_submissions');
        Schema::dropIfExists('assignments');
        Schema::dropIfExists('course_sections');
        Schema::dropIfExists('course_instructors');
        Schema::table('courses', function (Blueprint $t) {
            $t->dropColumn(['published_at','approved_at','submitted_at']);
            $t->dropConstrainedForeignId('owner_user_id');
            $t->dropColumn('owner_type');
        });
        Schema::dropIfExists('teacher_specializations');
        Schema::table('teacher_profiles', function (Blueprint $t) {
            $t->dropConstrainedForeignId('verified_by');
            $t->dropColumn(['verification_status','is_public','social_links','intro_video_url',
                'bio_ne','bio_en','headline_ne','headline_en','slug','teacher_type']);
        });
    }
};
