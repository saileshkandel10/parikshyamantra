<?php

namespace App\Providers;

use App\Domain\Examination\DirectoryModules;
use App\Domain\Identity\Roles;
use App\Models\Examination;
use App\Models\Subject;
use App\Models\SyllabusVersion;
use App\Models\User;
use App\Models\Question;
use App\Policies\DirectoryPolicy;
use App\Policies\QuestionPolicy;
use App\Models\ExamAttempt;
use App\Models\ExamTest;
use App\Policies\ExamAttemptPolicy;
use App\Policies\ExamTestPolicy;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Super Admin bypasses every ability check. Explicit guardrails
        // that must bind even Super Admin (e.g. cannot suspend yourself,
        // cannot remove your own Super Admin role) are enforced in
        // controllers before authorization.
        Gate::before(function (User $user, string $ability) {
            return $user->hasRole(Roles::SUPER_ADMIN) ? true : null;
        });

        // Examination references attach polymorphically to these models
        // (stable aliases stored in examination_references.referenceable_type).
        Relation::morphMap([
            'examination' => Examination::class,
            'syllabus_version' => SyllabusVersion::class,
            'subject' => Subject::class,
        ]);

        Gate::policy(Question::class, QuestionPolicy::class);
        Gate::policy(ExamTest::class, ExamTestPolicy::class);
        Gate::policy(ExamAttempt::class, ExamAttemptPolicy::class);

        // One DirectoryPolicy authorizes all 10 directory modules.
        foreach (DirectoryModules::all() as $spec) {
            Gate::policy($spec['model'], DirectoryPolicy::class);
        }

        Password::defaults(function () {
            return Password::min(8)->mixedCase()->numbers();
        });
    }
}
