<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6 — Student Portal foundational tables.
 * Courses/lessons/materials exist so the portal shows real records;
 * full LMS authoring, marketplace and checkout are later phases.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('exam_tests', function (Blueprint $t) {
            $t->string('test_type')->default('mock')->index(); // practice|mock|examination
        });
        Schema::table('attempt_questions', function (Blueprint $t) {
            $t->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::create('student_exam_goals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('examination_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('examination_category_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('exam_level_id')->nullable()->constrained()->nullOnDelete();
            $t->date('target_date')->nullable();
            $t->boolean('is_primary')->default(false);
            $t->timestamps();
            $t->index(['user_id','is_primary']);
        });

        Schema::create('courses', function (Blueprint $t) {
            $t->id(); $t->string('slug')->unique();
            $t->string('title_en'); $t->string('title_ne');
            $t->text('description_en')->nullable(); $t->text('description_ne')->nullable();
            $t->foreignId('examination_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('examination_category_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $t->string('level')->default('all');
            $t->string('language_mode')->default('bilingual');
            $t->string('access_type')->default('free');
            $t->decimal('price',10,2)->nullable(); $t->string('currency',3)->default('NPR');
            $t->string('status')->default('draft')->index();
            $t->boolean('certificate_enabled')->default(false);
            $t->string('thumbnail_path')->nullable();
            $t->integer('sort_order')->default(0);
            $t->timestamps(); $t->softDeletes();
            $t->index(['status','access_type']);
        });

        Schema::create('course_lessons', function (Blueprint $t) {
            $t->id();
            $t->foreignId('course_id')->constrained()->cascadeOnDelete();
            $t->string('title_en'); $t->string('title_ne');
            $t->text('description_en')->nullable(); $t->text('description_ne')->nullable();
            $t->string('lesson_type')->default('video'); // video|text
            $t->string('video_url',1024)->nullable();
            $t->text('body_en')->nullable(); $t->text('body_ne')->nullable();
            $t->unsignedInteger('duration_minutes')->nullable();
            $t->integer('sort_order')->default(0);
            $t->boolean('is_free_preview')->default(false);
            $t->string('status')->default('published')->index();
            $t->timestamps(); $t->softDeletes();
        });

        Schema::create('study_materials', function (Blueprint $t) {
            $t->id();
            $t->string('title_en'); $t->string('title_ne');
            $t->text('description_en')->nullable(); $t->text('description_ne')->nullable();
            $t->string('material_type')->default('pdf'); // pdf|note|slides|other
            $t->string('file_path')->nullable();
            $t->string('external_url',1024)->nullable();
            $t->foreignId('examination_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('examination_category_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $t->string('access')->default('free'); // free|enrolled|paid
            $t->string('status')->default('published')->index();
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedInteger('download_count')->default(0);
            $t->timestamps(); $t->softDeletes();
        });

        Schema::create('enrollments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('course_id')->constrained()->cascadeOnDelete();
            $t->string('status')->default('active')->index();
            $t->timestamp('enrolled_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->decimal('progress_percent',5,2)->default(0);
            $t->timestamps();
            $t->unique(['user_id','course_id']);
        });

        Schema::create('lesson_progress', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('course_lesson_id')->constrained()->cascadeOnDelete();
            $t->string('status')->default('not_started');
            $t->unsignedInteger('watched_seconds')->default(0);
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id','course_lesson_id']);
        });

        Schema::create('bookmarks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('bookmarkable_type');
            $t->unsignedBigInteger('bookmarkable_id');
            $t->timestamps();
            $t->unique(['user_id','bookmarkable_type','bookmarkable_id'],'bookmarks_unique');
            $t->index(['bookmarkable_type','bookmarkable_id']);
        });

        Schema::create('learning_activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('activity_type')->index();
            $t->string('subject_type')->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->json('meta')->nullable();
            $t->timestamp('occurred_at');
            $t->timestamps();
            $t->index(['user_id','occurred_at']);
        });

        Schema::create('certificates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('exam_test_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title_en'); $t->string('title_ne');
            $t->string('certificate_number')->unique();
            $t->string('verification_code',64)->unique();
            $t->timestamp('issued_at');
            $t->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status')->default('issued')->index(); // issued|revoked
            $t->timestamps();
        });

        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('order_number')->unique();
            $t->string('item_type'); // course|test
            $t->unsignedBigInteger('item_id');
            $t->decimal('amount',10,2)->default(0);
            $t->string('currency',3)->default('NPR');
            $t->string('status')->default('pending')->index();
            $t->string('payment_method')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->json('meta')->nullable();
            $t->timestamps();
            $t->index(['user_id','status']);
        });

        // Laravel database notifications.
        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('type');
            $t->morphs('notifiable');
            $t->text('data');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['notifications','orders','certificates','learning_activities','bookmarks','lesson_progress','enrollments','study_materials','course_lessons','courses','student_exam_goals'] as $x) {
            Schema::dropIfExists($x);
        }
        Schema::table('attempt_questions', fn (Blueprint $t) => $t->dropConstrainedForeignId('topic_id'));
        Schema::table('exam_tests', fn (Blueprint $t) => $t->dropColumn('test_type'));
    }
};
