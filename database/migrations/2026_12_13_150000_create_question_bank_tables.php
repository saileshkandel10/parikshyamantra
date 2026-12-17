<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 — Question Bank.
 *
 * Image-based and passage-based are capabilities on any question type
 * (question_images / question_passages), not separate types.
 * question_versions.snapshot is the immutable full-content record that
 * future exam attempts copy/preserve (see docs/QUESTION-BANK.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_passages', function (Blueprint $table) {
            $table->id();
            $table->string('title_en')->nullable();
            $table->string('title_ne')->nullable();
            $table->longText('body_en')->nullable();
            $table->longText('body_ne')->nullable();
            $table->string('source_title')->nullable();
            $table->string('source_url', 2048)->nullable();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['created_by', 'is_active']);
        });

        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('code')->nullable()->unique();
            $table->string('type', 32); // single_choice|multiple_select|true_false|matching|numerical
            $table->string('status', 32)->default('draft')->index();
            $table->string('difficulty', 16)->default('medium')->index();
            $table->decimal('marks', 8, 2)->default(1);
            $table->decimal('negative_marks', 8, 2)->default(0);
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subtopic_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('syllabus_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('examination_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('examination_category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('passage_id')->nullable()->constrained('question_passages')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->string('visibility', 16)->default('private'); // private|organization|platform
            $table->string('language_mode', 16)->default('bilingual'); // en|ne|bilingual
            $table->decimal('numeric_answer', 16, 6)->nullable();
            $table->decimal('numeric_tolerance', 16, 6)->nullable();
            $table->string('numeric_unit_en')->nullable();
            $table->string('numeric_unit_ne')->nullable();
            $table->string('source_title')->nullable();
            $table->string('source_url', 2048)->nullable();
            $table->string('source_year_bs', 16)->nullable();
            $table->unsignedSmallInteger('source_year_ad')->nullable();
            $table->foreignId('examination_reference_id')->nullable()->constrained()->nullOnDelete();
            $table->char('duplicate_hash', 64)->nullable()->index();
            $table->unsignedInteger('current_version')->default(1);
            $table->unsignedBigInteger('published_version_id')->nullable()->index();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['subject_id', 'status']);
            $table->index(['created_by', 'status']);
            $table->index(['organization_id', 'visibility']);
        });

        Schema::create('question_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->string('locale', 5);
            $table->longText('stem');
            $table->longText('explanation')->nullable();
            $table->timestamps();
            $table->unique(['question_id', 'locale']);
        });

        Schema::create('question_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_correct')->default(false);
            $table->string('image_path')->nullable();
            $table->timestamps();
            $table->index(['question_id', 'sort_order']);
        });

        Schema::create('question_option_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_option_id')->constrained()->cascadeOnDelete();
            $table->string('locale', 5);
            $table->text('body');
            $table->timestamps();
            $table->unique(['question_option_id', 'locale'], 'question_option_translations_unique');
        });

        Schema::create('question_match_pairs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->text('left_en')->nullable();
            $table->text('left_ne')->nullable();
            $table->text('right_en')->nullable();
            $table->text('right_ne')->nullable();
            $table->timestamps();
            $table->index(['question_id', 'sort_order']);
        });

        Schema::create('question_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('alt_en')->nullable();
            $table->string('alt_ne')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('name_en');
            $table->string('name_ne')->nullable();
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('question_tag', function (Blueprint $table) {
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->primary(['question_id', 'tag_id']);
        });

        Schema::create('question_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->json('snapshot');
            $table->char('content_hash', 64);
            $table->string('change_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['question_id', 'version_number']);
            $table->index('content_hash');
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->foreign('published_version_id')->references('id')->on('question_versions')->nullOnDelete();
        });

        Schema::create('question_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 32)->default('assigned')->index(); // assigned|approved|rejected|correction_requested
            $table->text('comment')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['reviewer_id', 'status']);
        });

        Schema::create('question_review_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropForeign(['published_version_id']);
        });
        Schema::dropIfExists('question_review_comments');
        Schema::dropIfExists('question_reviews');
        Schema::dropIfExists('question_versions');
        Schema::dropIfExists('question_tag');
        Schema::dropIfExists('tags');
        Schema::dropIfExists('question_images');
        Schema::dropIfExists('question_match_pairs');
        Schema::dropIfExists('question_option_translations');
        Schema::dropIfExists('question_options');
        Schema::dropIfExists('question_translations');
        Schema::dropIfExists('questions');
        Schema::dropIfExists('question_passages');
    }
};
