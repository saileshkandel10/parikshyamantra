<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('exam_tests', function (Blueprint $t) {
            $t->id(); $t->uuid('uuid')->unique(); $t->string('slug')->unique();
            $t->string('title_en'); $t->string('title_ne');
            $t->text('description_en')->nullable(); $t->text('description_ne')->nullable();
            $t->text('instructions_en')->nullable(); $t->text('instructions_ne')->nullable();
            $t->foreignId('examination_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('examination_category_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('syllabus_version_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $t->string('visibility')->default('platform');
            $t->string('status')->default('draft')->index();
            $t->unsignedInteger('duration_minutes')->default(60);
            $t->decimal('total_marks', 10, 2)->default(0);
            $t->decimal('passing_marks', 10, 2)->nullable();
            $t->decimal('passing_percentage', 5, 2)->nullable();
            $t->string('negative_marking_mode')->default('per_question');
            $t->decimal('negative_marks_global', 10, 2)->nullable();
            $t->unsignedInteger('question_count_target')->nullable();
            $t->unsignedInteger('max_attempts')->nullable(); // null = unlimited
            $t->string('access_type')->default('free');
            $t->decimal('price', 10, 2)->nullable(); $t->string('currency', 3)->default('NPR');
            $t->timestamp('starts_at')->nullable(); $t->timestamp('ends_at')->nullable();
            $t->string('result_visibility')->default('immediate');
            $t->string('answer_key_release')->default('after_result');
            $t->timestamp('answer_key_release_at')->nullable();
            $t->boolean('shuffle_questions')->default(false);
            $t->boolean('shuffle_options')->default(false);
            $t->string('multiple_select_scoring')->default('all_or_nothing');
            $t->string('language_mode')->default('bilingual');
            $t->unsignedInteger('current_version')->default(0);
            $t->unsignedBigInteger('published_version_id')->nullable();
            $t->timestamp('submitted_at')->nullable(); $t->timestamp('approved_at')->nullable(); $t->timestamp('published_at')->nullable();
            $t->timestamps(); $t->softDeletes();
            $t->index(['status','visibility']); $t->index(['organization_id','status']);
        });
        Schema::create('test_sections', function (Blueprint $t) {
            $t->id(); $t->foreignId('exam_test_id')->constrained()->cascadeOnDelete();
            $t->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title_en'); $t->string('title_ne'); $t->integer('sort_order')->default(0); $t->timestamps();
        });
        Schema::create('test_questions', function (Blueprint $t) {
            $t->id(); $t->foreignId('exam_test_id')->constrained()->cascadeOnDelete();
            $t->foreignId('question_id')->constrained()->cascadeOnDelete();
            $t->foreignId('section_id')->nullable()->constrained('test_sections')->nullOnDelete();
            $t->integer('sort_order')->default(0); $t->string('source')->default('manual');
            $t->decimal('marks_override', 10, 2)->nullable(); $t->decimal('negative_marks_override', 10, 2)->nullable();
            $t->timestamps(); $t->unique(['exam_test_id','question_id']);
        });
        Schema::create('test_question_rules', function (Blueprint $t) {
            $t->id(); $t->foreignId('exam_test_id')->constrained()->cascadeOnDelete();
            $t->foreignId('section_id')->nullable()->constrained('test_sections')->nullOnDelete();
            $t->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('subtopic_id')->nullable()->constrained()->nullOnDelete();
            $t->string('difficulty')->nullable(); $t->string('question_type')->nullable();
            $t->unsignedInteger('question_count');
            $t->decimal('marks_per_question', 10, 2)->nullable(); $t->decimal('negative_marks', 10, 2)->nullable();
            $t->integer('sort_order')->default(0); $t->timestamps();
        });
        Schema::create('test_versions', function (Blueprint $t) {
            $t->id(); $t->foreignId('exam_test_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('version_number'); $t->json('snapshot'); $t->string('content_hash', 64);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('change_note')->nullable(); $t->timestamp('created_at')->nullable();
            $t->unique(['exam_test_id','version_number']);
        });
        Schema::table('exam_tests', function (Blueprint $t) {
            $t->foreign('published_version_id')->references('id')->on('test_versions')->nullOnDelete();
        });
        Schema::create('test_review_comments', function (Blueprint $t) {
            $t->id(); $t->foreignId('exam_test_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->text('body'); $t->timestamps();
        });
        Schema::create('exam_attempts', function (Blueprint $t) {
            $t->id(); $t->uuid('uuid')->unique();
            $t->foreignId('exam_test_id')->constrained()->cascadeOnDelete();
            $t->foreignId('test_version_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('attempt_number')->default(1);
            $t->string('status')->default('in_progress')->index();
            $t->timestamp('started_at'); $t->timestamp('expires_at'); $t->timestamp('submitted_at')->nullable();
            $t->timestamp('last_activity_at')->nullable();
            $t->string('ip_address', 45)->nullable(); $t->string('user_agent', 512)->nullable();
            $t->string('idempotency_key')->nullable()->unique();
            $t->decimal('total_marks', 10, 2)->default(0);
            $t->decimal('score', 10, 2)->nullable(); $t->decimal('percentage', 6, 2)->nullable();
            $t->boolean('passed')->nullable();
            $t->unsignedInteger('correct_count')->default(0); $t->unsignedInteger('incorrect_count')->default(0); $t->unsignedInteger('unattempted_count')->default(0);
            $t->timestamp('result_released_at')->nullable(); $t->unsignedInteger('reevaluation_count')->default(0);
            $t->timestamps(); $t->index(['user_id','exam_test_id','status']); $t->index(['test_version_id','status','score']);
        });
        Schema::create('attempt_questions', function (Blueprint $t) {
            $t->id(); $t->foreignId('exam_attempt_id')->constrained()->cascadeOnDelete();
            $t->foreignId('question_id')->constrained()->cascadeOnDelete();
            $t->foreignId('question_version_id')->constrained('question_versions')->cascadeOnDelete();
            $t->unsignedBigInteger('section_id')->nullable(); $t->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $t->integer('sort_order')->default(0);
            $t->json('snapshot'); $t->json('answer_key');
            $t->decimal('marks', 10, 2); $t->decimal('negative_marks', 10, 2)->default(0);
            $t->json('answer')->nullable(); $t->boolean('is_marked_for_review')->default(false);
            $t->timestamp('answered_at')->nullable(); $t->unsignedInteger('client_revision')->default(0);
            $t->boolean('is_correct')->nullable(); $t->decimal('marks_awarded', 10, 2)->nullable();
            $t->json('key_override')->nullable(); $t->string('key_override_reason')->nullable();
            $t->timestamps(); $t->unique(['exam_attempt_id','question_id']);
        });
        Schema::create('attempt_events', function (Blueprint $t) {
            $t->id(); $t->foreignId('exam_attempt_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('event')->index(); $t->string('ip_address', 45)->nullable(); $t->string('user_agent', 512)->nullable();
            $t->json('meta')->nullable(); $t->timestamp('created_at')->nullable();
        });
        Schema::create('reevaluation_requests', function (Blueprint $t) {
            $t->id(); $t->foreignId('exam_attempt_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->text('reason');
            $t->string('status')->default('requested')->index();
            $t->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('resolution_note')->nullable();
            $t->decimal('old_score', 10, 2)->nullable(); $t->decimal('new_score', 10, 2)->nullable();
            $t->timestamp('requested_at')->nullable(); $t->timestamp('reviewed_at')->nullable(); $t->timestamps();
        });
    }
    public function down(): void
    {
        foreach (['reevaluation_requests','attempt_events','attempt_questions','exam_attempts','test_review_comments'] as $x) Schema::dropIfExists($x);
        Schema::table('exam_tests', fn (Blueprint $t) => $t->dropForeign(['published_version_id']));
        foreach (['test_versions','test_question_rules','test_questions','test_sections','exam_tests'] as $x) Schema::dropIfExists($x);
    }
};
