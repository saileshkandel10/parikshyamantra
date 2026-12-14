<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('attempt_questions', function (Blueprint $t) {
            $t->unsignedInteger('time_spent_seconds')->default(0);
        });
        Schema::table('questions', function (Blueprint $t) {
            $t->string('source')->default('manual')->index();
            $t->boolean('ai_review_required')->default(false);
        });

        Schema::create('ai_settings', function (Blueprint $t) {
            $t->id(); $t->string('key')->unique(); $t->text('value')->nullable(); $t->timestamps();
        });
        Schema::create('ai_usage_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('feature')->index();
            $t->string('provider')->default('local');
            $t->string('model')->nullable();
            $t->unsignedInteger('tokens_estimated')->default(0);
            $t->string('status')->default('success')->index();
            $t->unsignedInteger('latency_ms')->default(0);
            $t->string('prompt_hash', 64)->nullable(); // hash only, never prompt content
            $t->string('error')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'created_at']);
        });
        Schema::create('ai_conversations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('title')->nullable();
            $t->timestamps();
        });
        Schema::create('ai_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ai_conversation_id')->constrained()->cascadeOnDelete();
            $t->string('role'); // user|assistant
            $t->text('content');
            $t->string('mode')->nullable(); // ai|basic
            $t->json('meta')->nullable();
            $t->timestamps();
        });
        Schema::create('question_explanation_drafts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('question_id')->constrained()->cascadeOnDelete();
            $t->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $t->text('explanation_en')->nullable();
            $t->text('explanation_ne')->nullable();
            $t->string('source')->default('ai_generated');
            $t->string('status')->default('pending')->index(); // pending|approved|rejected
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->string('review_note')->nullable();
            $t->timestamps();
        });
        Schema::create('ai_summaries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->string('source_type')->default('text'); // text|material
            $t->unsignedBigInteger('study_material_id')->nullable();
            $t->longText('source_text')->nullable();
            $t->longText('summary');
            $t->json('key_points')->nullable();
            $t->json('flashcards')->nullable();
            $t->json('self_check')->nullable();
            $t->string('mode')->default('basic'); // ai|basic
            $t->timestamps();
        });
        Schema::create('study_plans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('examination_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title');
            $t->date('starts_on'); $t->date('target_date');
            $t->unsignedInteger('daily_minutes')->default(60);
            $t->string('status')->default('active')->index();
            $t->string('mode')->default('basic');
            $t->timestamps();
        });
        Schema::create('study_plan_tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('study_plan_id')->constrained()->cascadeOnDelete();
            $t->date('scheduled_on')->index();
            $t->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title');
            $t->string('task_type')->default('learn'); // learn|practice|revise|test
            $t->unsignedInteger('minutes')->default(30);
            $t->string('resource_url')->nullable();
            $t->text('description')->nullable();
            $t->string('status')->default('pending')->index(); // pending|done|skipped
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
        });
    }
    public function down(): void
    {
        foreach (['study_plan_tasks','study_plans','ai_summaries','question_explanation_drafts','ai_messages','ai_conversations','ai_usage_logs','ai_settings'] as $x) Schema::dropIfExists($x);
        Schema::table('questions', fn (Blueprint $t) => $t->dropColumn(['source','ai_review_required']));
        Schema::table('attempt_questions', fn (Blueprint $t) => $t->dropColumn('time_spent_seconds'));
    }
};
