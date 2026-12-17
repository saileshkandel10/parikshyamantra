<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 — Admin Dashboard and Examination Directory.
 *
 * Database-driven examination taxonomy (categories are NEVER hardcoded in
 * application logic; only illustrative category names are seeded).
 * Bilingual EN/NE names, slugs, sort order, active flag, soft deletes and
 * created_by/updated_by audit columns throughout. MySQL-compatible;
 * verified locally on SQLite.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('examination_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('examination_categories')->nullOnDelete();
            $table->string('name_en');
            $table->string('name_ne');
            $table->string('slug')->unique();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            $table->string('icon', 60)->nullable();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['parent_id', 'is_active', 'sort_order']);
        });

        // Conducting bodies (e.g. a public service commission). Distinct from
        // platform `organizations` (institutions/consultancies using the LMS).
        Schema::create('exam_organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name_en');
            $table->string('name_ne');
            $table->string('slug')->unique();
            // government | bank | security | university | private | ngo | other
            $table->string('type', 30)->default('other')->index();
            $table->string('website')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('address')->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('examinations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('examination_category_id')->constrained('examination_categories')->restrictOnDelete();
            $table->foreignId('exam_organization_id')->nullable()->constrained('exam_organizations')->nullOnDelete();
            $table->string('name_en');
            $table->string('name_ne');
            $table->string('slug')->unique();
            $table->string('code', 60)->nullable()->unique();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            $table->string('mode', 20)->nullable()->index(); // online | offline | both
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['examination_category_id', 'is_active', 'sort_order'], 'examinations_category_active_sort_idx');
        });

        Schema::create('exam_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('examination_id')->constrained('examinations')->restrictOnDelete();
            $table->string('type', 20)->default('level')->index(); // level | position
            $table->string('name_en');
            $table->string('name_ne');
            $table->string('slug');
            $table->string('code', 60)->nullable();
            $table->string('qualification_en')->nullable();
            $table->string('qualification_ne')->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['examination_id', 'slug']);
            $table->index(['examination_id', 'type', 'is_active']);
        });

        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('name_en');
            $table->string('name_ne');
            $table->string('slug')->unique();
            $table->string('code', 60)->nullable()->unique();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('syllabus_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('examination_id')->constrained('examinations')->restrictOnDelete();
            $table->foreignId('exam_level_id')->nullable()->constrained('exam_levels')->nullOnDelete();
            $table->string('title_en');
            $table->string('title_ne');
            $table->string('version_label', 60);
            $table->string('effective_from_bs', 20)->nullable();
            $table->date('effective_from_ad')->nullable();
            $table->string('status', 20)->default('draft')->index(); // draft | published | archived
            $table->boolean('is_current')->default(false)->index();
            $table->timestamp('published_at')->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            // Note: MySQL treats NULL exam_level_id as distinct, so the
            // service layer also enforces uniqueness incl. NULL level and
            // the single-is_current rule per examination+level.
            $table->unique(['examination_id', 'exam_level_id', 'version_label'], 'syllabus_versions_exam_level_label_unique');
            $table->index(['examination_id', 'status', 'is_current']);
        });

        Schema::create('syllabus_version_subject', function (Blueprint $table) {
            $table->id();
            $table->foreignId('syllabus_version_id')->constrained('syllabus_versions')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->decimal('full_marks', 8, 2)->nullable();
            $table->decimal('pass_marks', 8, 2)->nullable();
            $table->decimal('weightage', 5, 2)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['syllabus_version_id', 'subject_id'], 'syllabus_version_subject_unique');
        });

        Schema::create('topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->string('name_en');
            $table->string('name_ne');
            $table->string('slug');
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['subject_id', 'slug']);
        });

        Schema::create('subtopics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained('topics')->restrictOnDelete();
            $table->string('name_en');
            $table->string('name_ne');
            $table->string('slug');
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['topic_id', 'slug']);
        });

        Schema::create('syllabus_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('syllabus_version_id')->constrained('syllabus_versions')->restrictOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $table->foreignId('topic_id')->nullable()->constrained('topics')->nullOnDelete();
            $table->foreignId('subtopic_id')->nullable()->constrained('subtopics')->nullOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('syllabus_items')->nullOnDelete();
            $table->string('title_en');
            $table->string('title_ne');
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            $table->decimal('marks', 8, 2)->nullable();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['syllabus_version_id', 'parent_id', 'sort_order'], 'syllabus_items_version_parent_sort_idx');
            $table->index(['subject_id', 'topic_id', 'subtopic_id']);
        });

        Schema::create('examination_references', function (Blueprint $table) {
            $table->id();
            // Morph map aliases: examination | syllabus_version | subject
            $table->string('referenceable_type');
            $table->unsignedBigInteger('referenceable_id');
            $table->string('title_en');
            $table->string('title_ne');
            // official_notice | official_syllabus | website | book | document | other
            $table->string('type', 30)->default('website')->index();
            $table->string('url')->nullable();
            $table->string('document_path')->nullable(); // public disk (official, public material)
            $table->string('publisher')->nullable();
            $table->date('published_date')->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['referenceable_type', 'referenceable_id', 'is_active'], 'examination_references_referenceable_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('examination_references');
        Schema::dropIfExists('syllabus_items');
        Schema::dropIfExists('subtopics');
        Schema::dropIfExists('topics');
        Schema::dropIfExists('syllabus_version_subject');
        Schema::dropIfExists('syllabus_versions');
        Schema::dropIfExists('subjects');
        Schema::dropIfExists('exam_levels');
        Schema::dropIfExists('examinations');
        Schema::dropIfExists('exam_organizations');
        Schema::dropIfExists('examination_categories');
    }
};
