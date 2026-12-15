<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mobile Phase 2 — auth/onboarding for the Flutter student app.
 * Profile + onboarding columns on users, hashed OTP codes for email
 * verification and password reset. Examination goals reuse the
 * existing student_exam_goals table (category-only rows), so no new
 * pivot is needed. MySQL + SQLite compatible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->date('date_of_birth')->nullable();
            $t->string('gender', 30)->nullable();
            $t->string('province', 100)->nullable();
            $t->string('district', 100)->nullable();
            $t->string('municipality', 150)->nullable();
            $t->string('education_level', 100)->nullable();
            $t->string('current_qualification', 150)->nullable();
            $t->string('academic_background', 255)->nullable();
            $t->string('institution_name', 255)->nullable();
            $t->unsignedSmallInteger('graduation_year')->nullable();
            $t->string('preferred_language', 5)->default('en');
            // daily_study_target_minutes, preferred_subjects,
            // notification_preferences, preparation_level
            $t->json('study_preferences')->nullable();
            $t->unsignedTinyInteger('onboarding_step')->default(0);
            $t->timestamp('onboarding_completed_at')->nullable();
            $t->timestamp('terms_accepted_at')->nullable();
        });

        Schema::create('otp_codes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('identifier'); // email the code was sent to
            $t->string('purpose', 40); // email_verification|password_reset
            $t->string('code_hash'); // Hash::make of the 6-digit code
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('expires_at');
            $t->timestamp('consumed_at')->nullable();
            $t->timestamps();
            $t->index(['identifier', 'purpose']);
            $t->index(['user_id', 'purpose']);
            $t->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_codes');
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn([
                'date_of_birth', 'gender', 'province', 'district', 'municipality',
                'education_level', 'current_qualification', 'academic_background',
                'institution_name', 'graduation_year', 'preferred_language',
                'study_preferences', 'onboarding_step', 'onboarding_completed_at',
                'terms_accepted_at',
            ]);
        });
    }
};
