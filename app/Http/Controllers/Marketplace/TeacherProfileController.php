<?php
namespace App\Http\Controllers\Marketplace;

use App\Domain\Identity\Roles;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseLesson;
use App\Models\ExaminationCategory;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\TeacherSpecialization;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Teacher professional profile + specializations + public profile. */
class TeacherProfileController extends Controller
{
    public function show(Request $r)
    {
        $profile = $r->user()->teacherProfile()->with(['specializations.subject','specializations.category'])->first();
        return Inertia::render('Teacher/Profile', [
            'profile' => $profile ? $this->serialize($profile, true) : null,
            'subjects' => Subject::where('is_active', true)->orderBy('name_en')->get(['id','name_en','name_ne']),
            'categories' => ExaminationCategory::where('is_active', true)->orderBy('sort_order')->get(['id','name_en','name_ne']),
            'roles' => $r->user()->getRoleNames()->values(),
        ]);
    }

    public function update(Request $r)
    {
        $user = $r->user();
        abort_unless($user->hasAnyRole(Roles::teacherRoles()), 403);
        $data = $r->validate([
            'headline_en' => 'nullable|string|max:255', 'headline_ne' => 'nullable|string|max:255',
            'bio_en' => 'nullable|string|max:5000', 'bio_ne' => 'nullable|string|max:5000',
            'qualification' => 'nullable|string|max:255',
            'experience_years' => 'nullable|integer|min:0|max:60',
            'intro_video_url' => 'nullable|url|max:1024',
            'is_public' => 'boolean',
            'social_links' => 'nullable|array',
            'social_links.*' => 'nullable|url|max:512',
            'subject_ids' => 'nullable|array', 'subject_ids.*' => 'exists:subjects,id',
            'category_ids' => 'nullable|array', 'category_ids.*' => 'exists:examination_categories,id',
            'slug' => ['nullable','string','max:255','alpha_dash',
                Rule::unique('teacher_profiles','slug')->ignore($user->teacherProfile?->id)],
        ]);
        abort_if(!CourseLesson::isAllowedVideoUrl($data['intro_video_url'] ?? null),
            422, 'Only YouTube or Vimeo intro video URLs are allowed.');

        $profile = $user->teacherProfile ?? new TeacherProfile(['user_id' => $user->id]);
        if (!$profile->exists) {
            $profile->teacher_type = $this->typeFromRoles($user);
            $profile->verification_status = 'pending';
        }
        $profile->fill(collect($data)->except(['subject_ids','category_ids'])->all());
        if (empty($profile->slug)) $profile->slug = Str::slug($user->name).'-'.$user->id;
        $profile->save();

        TeacherSpecialization::where('teacher_profile_id', $profile->id)->delete();
        foreach (array_unique($data['subject_ids'] ?? []) as $sid) {
            TeacherSpecialization::create(['teacher_profile_id' => $profile->id, 'subject_id' => $sid]);
        }
        foreach (array_unique($data['category_ids'] ?? []) as $cid) {
            TeacherSpecialization::create(['teacher_profile_id' => $profile->id, 'examination_category_id' => $cid]);
        }
        return back()->with('success', 'Teacher profile saved.');
    }

    /** Public profile: verified + public only; no email/phone/financials. */
    public function publicShow(string $slug)
    {
        $profile = TeacherProfile::where('slug', $slug)
            ->where('verification_status', 'verified')->where('is_public', true)
            ->with(['user:id,name,avatar_path','specializations.subject','specializations.category'])
            ->firstOrFail();
        $courses = Course::where('status', 'published')
            ->where(fn ($q) => $q->where('owner_user_id', $profile->user_id)
                ->orWhereHas('activeInstructors', fn ($i) => $i->where('user_id', $profile->user_id)))
            ->withCount(['publishedLessons','enrollments'])->latest('published_at')->limit(12)->get()
            ->map(fn ($c) => ['id' => $c->id, 'slug' => $c->slug, 'title_en' => $c->title_en,
                'title_ne' => $c->title_ne, 'access_type' => $c->access_type, 'price' => $c->price,
                'currency' => $c->currency, 'lessons_count' => $c->published_lessons_count,
                'enrollments_count' => $c->enrollments_count])->values();

        return Inertia::render('Public/TeacherProfile', [
            'teacher' => $this->serialize($profile, false),
            'courses' => $courses,
        ]);
    }

    private function serialize(TeacherProfile $p, bool $own): array
    {
        return [
            'id' => $p->id, 'slug' => $p->slug, 'teacher_type' => $p->teacher_type,
            'name' => $p->user?->name, 'avatar_url' => $p->user?->avatar_url,
            'headline_en' => $p->headline_en, 'headline_ne' => $p->headline_ne,
            'bio_en' => $p->bio_en, 'bio_ne' => $p->bio_ne,
            'qualification' => $p->qualification, 'experience_years' => $p->experience_years,
            'intro_video_url' => $p->intro_video_url, 'intro_embed_url' => $p->embedUrl(),
            'social_links' => $p->social_links ?? [], 'is_public' => (bool) $p->is_public,
            'verification_status' => $p->verification_status,
            'is_verified' => $p->isVerified(),
            'subjects' => $p->specializations->whereNotNull('subject_id')
                ->map(fn ($s) => $s->subject?->only(['id','name_en','name_ne']))->filter()->values(),
            'categories' => $p->specializations->whereNotNull('examination_category_id')
                ->map(fn ($s) => $s->category?->only(['id','name_en','name_ne']))->filter()->values(),
            ...($own ? ['subjects_text' => $p->subjects] : []),
        ];
    }

    private function typeFromRoles($user): string
    {
        foreach (Roles::teacherRoles() as $role) {
            if ($user->hasRole($role)) {
                return array_search($role, [
                    'internal' => Roles::INTERNAL_TEACHER, 'external' => Roles::EXTERNAL_TEACHER,
                    'guest' => Roles::GUEST_TEACHER, 'assistant' => Roles::ASSISTANT_TEACHER,
                    'academic_reviewer' => Roles::ACADEMIC_REVIEWER,
                ], true) ?: 'external';
            }
        }
        return 'external';
    }
}
