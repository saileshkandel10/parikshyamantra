<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ApiPresenter;
use App\Models\ExaminationCategory;
use App\Models\StudentExamGoal;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Mobile Phase 2 profile + onboarding: profile read/update, photo,
 * examination categories, category goals (student_exam_goals
 * category-only rows), study preferences and onboarding state.
 */
class ProfileController extends Controller
{
    private const PROFILE_FIELDS = [
        'name', 'phone', 'date_of_birth', 'gender', 'province', 'district',
        'municipality', 'education_level', 'current_qualification',
        'academic_background', 'institution_name', 'graduation_year',
        'preferred_language', 'onboarding_step',
    ];

    private const PREFERENCE_FIELDS = [
        'daily_study_target_minutes', 'preferred_subjects',
        'notification_preferences', 'preparation_level',
    ];

    public function show(Request $request): JsonResponse
    {
        return ApiPresenter::ok($this->profilePayload($request->user()));
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($request->has('phone') && $request->input('phone') !== null) {
            $request->merge([
                'phone' => PhoneNumber::normalize($request->input('phone')) ?? $request->input('phone'),
            ]);
        }
        $data = $request->validate($this->profileRules($user) + $this->preferenceRules());

        $this->applyProfile($user, $data);
        $this->applyPreferences($user, $data);
        $user->save();

        return ApiPresenter::ok($this->profilePayload($user->fresh()));
    }

    public function photo(Request $request): JsonResponse
    {
        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);
        $user = $request->user();

        // Public disk avatars/ — on Vercel this is ephemeral /tmp
        // storage until persistent storage is connected (docs/API.md).
        $path = $request->file('photo')->store('avatars/'.$user->id, 'public');
        if ($user->avatar_path && $user->avatar_path !== $path) {
            Storage::disk('public')->delete($user->avatar_path);
        }
        $user->forceFill(['avatar_path' => $path])->save();

        return ApiPresenter::ok([
            'avatar_url' => $user->fresh()->avatar_url,
            'user' => ApiPresenter::user($user->fresh()),
        ]);
    }

    /** Active top-level examination categories, ordered. */
    public function categories(): JsonResponse
    {
        $categories = ExaminationCategory::query()
            ->where('is_active', true)
            ->whereNull('parent_id')
            ->orderBy('sort_order')->orderBy('name_en')
            ->get();

        return ApiPresenter::ok(
            $categories->map(fn ($c) => ApiPresenter::category($c))->values()->all()
        );
    }

    /** Current goals: category selection plus every goal row (Phase 4). */
    public function goals(Request $request): JsonResponse
    {
        $user = $request->user();
        $payload = $this->goalsPayload($user);
        $payload['items'] = StudentExamGoal::where('user_id', $user->id)
            ->with(['category', 'examination:id,name_en,name_ne,slug,examination_category_id'])
            ->orderByDesc('is_primary')->orderBy('id')->get()
            ->map(fn (StudentExamGoal $g) => [
                'id' => $g->id,
                'is_primary' => (bool) $g->is_primary,
                'target_date' => $g->target_date?->format('Y-m-d'),
                'category' => ApiPresenter::category($g->category),
                'examination' => $g->examination ? [
                    'id' => $g->examination->id,
                    'slug' => $g->examination->slug,
                    'title' => $g->examination->name_en,
                    'title_en' => $g->examination->name_en,
                    'title_ne' => $g->examination->name_ne,
                ] : null,
            ])->values()->all();

        return ApiPresenter::ok($payload);
    }

    /** Sync the student's category goals (onboarding selection). */
    public function syncGoals(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category_ids' => ['present', 'array', 'max:50'],
            'category_ids.*' => [
                'integer',
                Rule::exists('examination_categories', 'id')
                    ->where('is_active', true)->whereNull('deleted_at'),
            ],
        ]);
        $user = $request->user();
        $ids = array_values(array_unique(array_map('intval', $data['category_ids'])));

        // Only category-only goal rows are onboarding selection;
        // examination-specific goals are left untouched.
        StudentExamGoal::where('user_id', $user->id)
            ->whereNull('examination_id')
            ->whereNotNull('examination_category_id')
            ->whereNotIn('examination_category_id', $ids ?: [0])
            ->delete();

        foreach ($ids as $i => $categoryId) {
            StudentExamGoal::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'examination_id' => null,
                    'examination_category_id' => $categoryId,
                ],
                ['is_primary' => $i === 0],
            );
        }

        return ApiPresenter::ok($this->goalsPayload($user));
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'preferred_language' => ['sometimes', Rule::in(['en', 'ne', 'hi'])],
        ] + $this->preferenceRules());

        $this->applyProfile($user, $data);
        $this->applyPreferences($user, $data);
        $user->save();

        $preferences = ApiPresenter::preferences($user->fresh());

        return ApiPresenter::ok(array_merge($preferences, ['preferences' => $preferences]));
    }

    public function onboarding(Request $request): JsonResponse
    {
        $user = $request->user();

        return ApiPresenter::ok([
            'onboarding_completed' => $user->onboarding_completed_at !== null,
            'onboarding_step' => (int) ($user->onboarding_step ?? 0),
            'profile' => ApiPresenter::profile($user),
            'goals' => $this->goalsPayload($user)['goals'],
            'examination_goals' => $this->goalCategoryIds($user),
            'preferences' => ApiPresenter::preferences($user),
            'user' => ApiPresenter::user($user),
        ]);
    }

    public function completeOnboarding(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->onboarding_completed_at === null) {
            $user->forceFill(['onboarding_completed_at' => now()])->save();
        }

        return ApiPresenter::ok($this->profilePayload($user->fresh()));
    }

    // ------------------------------------------------------------ helpers

    private function profilePayload(User $user): array
    {
        $presented = ApiPresenter::user($user);

        return array_merge($presented, [
            'user' => $presented,
            'profile' => ApiPresenter::profile($user),
            'examination_goals' => $this->goalCategoryIds($user),
            'preferences' => ApiPresenter::preferences($user),
            'onboarding_completed' => $user->onboarding_completed_at !== null,
            'onboarding_step' => (int) ($user->onboarding_step ?? 0),
        ]);
    }

    /** @return list<int> */
    private function goalCategoryIds(User $user): array
    {
        return StudentExamGoal::where('user_id', $user->id)
            ->whereNull('examination_id')
            ->whereNotNull('examination_category_id')
            ->orderByDesc('is_primary')->orderBy('id')
            ->pluck('examination_category_id')
            ->map(fn ($id) => (int) $id)->values()->all();
    }

    private function goalsPayload(User $user): array
    {
        $ids = $this->goalCategoryIds($user);
        $categories = ExaminationCategory::whereIn('id', $ids)->get()->keyBy('id');

        return [
            'examination_goals' => $ids,
            'goals' => collect($ids)
                ->map(fn ($id) => ApiPresenter::category($categories->get($id)))
                ->filter()->values()->all(),
        ];
    }

    private function profileRules(User $user): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'phone' => [
                'sometimes', 'nullable', 'string', 'max:20',
                Rule::unique('users', 'phone')->ignore($user->id),
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($value && PhoneNumber::normalize($value) === null) {
                        $fail('Enter a valid Nepali mobile number (e.g. 98XXXXXXXX).');
                    }
                },
            ],
            'date_of_birth' => ['sometimes', 'nullable', 'date', 'before:today', 'after:1900-01-01'],
            'gender' => ['sometimes', 'nullable', Rule::in(['male', 'female', 'other', 'prefer_not_to_say'])],
            'province' => ['sometimes', 'nullable', 'string', 'max:100'],
            'district' => ['sometimes', 'nullable', 'string', 'max:100'],
            'municipality' => ['sometimes', 'nullable', 'string', 'max:150'],
            'education_level' => ['sometimes', 'nullable', 'string', 'max:100'],
            'current_qualification' => ['sometimes', 'nullable', 'string', 'max:150'],
            'academic_background' => ['sometimes', 'nullable', 'string', 'max:255'],
            'institution_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'graduation_year' => ['sometimes', 'nullable', 'integer', 'min:1950', 'max:2100'],
            'preferred_language' => ['sometimes', Rule::in(['en', 'ne', 'hi'])],
            'onboarding_step' => ['sometimes', 'integer', 'min:0', 'max:20'],
        ];
    }

    private function preferenceRules(): array
    {
        return [
            'daily_study_target_minutes' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1440'],
            'preferred_subjects' => ['sometimes', 'nullable', 'array', 'max:20'],
            'preferred_subjects.*' => ['string', 'max:100'],
            'notification_preferences' => ['sometimes', 'nullable', 'array'],
            'preparation_level' => ['sometimes', 'nullable', Rule::in(['beginner', 'intermediate', 'advanced'])],
        ];
    }

    private function applyProfile(User $user, array $data): void
    {
        foreach (self::PROFILE_FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $user->{$field} = $data[$field];
            }
        }
    }

    private function applyPreferences(User $user, array $data): void
    {
        $prefs = is_array($user->study_preferences) ? $user->study_preferences : [];
        $changed = false;
        foreach (self::PREFERENCE_FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $prefs[$field] = $data[$field];
                $changed = true;
            }
        }
        if ($changed) {
            $user->study_preferences = $prefs;
        }
    }
}
