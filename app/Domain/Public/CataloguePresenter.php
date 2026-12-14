<?php
namespace App\Domain\Public;

use App\Models\Course;
use App\Models\ExamTest;
use App\Models\StudyMaterial;
use Illuminate\Support\Facades\Storage;

/**
 * Safe public presenters for the homepage / catalogues.
 * Never includes answer keys, private file paths or paid content bodies.
 */
class CataloguePresenter
{
    public static function publishedCourses()
    {
        return Course::query()->where('status','published')
            ->with(['teacher:id,name','owner:id,name','category:id,name_en,name_ne,slug','examination:id,name_en,slug'])
            ->withCount(['publishedLessons as lessons_count'])
            ->withSum(['publishedLessons as duration_minutes'], 'duration_minutes');
    }

    public static function publishedTests()
    {
        return ExamTest::query()->where('status','published')
            ->where('visibility','platform')
            ->whereNotNull('published_version_id')
            ->with(['creator:id,name','category:id,name_en,name_ne,slug','examination:id,name_en,slug'])
            ->withCount(['testQuestions as questions_count']);
    }

    public static function courseCard(Course $c): array
    {
        $price = $c->access_type === 'free' ? 0.0 : (float) ($c->price ?? 0);
        $compare = $c->compare_at_price !== null ? (float) $c->compare_at_price : null;
        return [
            'id' => $c->id,
            'slug' => $c->slug,
            'title_en' => $c->title_en,
            'title_ne' => $c->title_ne,
            'description_en' => $c->description_en ? str($c->description_en)->limit(140)->toString() : null,
            'instructor' => $c->teacher?->name ?? $c->owner?->name,
            'category' => $c->category?->only(['name_en','name_ne','slug']),
            'examination' => $c->examination?->only(['name_en','slug']),
            'level' => $c->level,
            'language_mode' => $c->language_mode,
            'access_type' => $c->access_type,
            'price' => $price,
            'compare_at_price' => ($compare && $compare > $price) ? $compare : null,
            'discount_percent' => ($compare && $compare > $price && $compare > 0)
                ? (int) round((1 - $price / $compare) * 100) : null,
            'currency' => $c->currency ?? 'NPR',
            'lessons_count' => (int) ($c->lessons_count ?? 0),
            'duration_minutes' => (int) ($c->duration_minutes ?? 0),
            'thumbnail_url' => self::publicImageUrl($c->thumbnail_path),
            'certificate_enabled' => (bool) $c->certificate_enabled,
            'href' => '/courses/'.$c->slug,
        ];
    }

    public static function testCard(ExamTest $t): array
    {
        return [
            'id' => $t->id,
            'slug' => $t->slug,
            'title_en' => $t->title_en,
            'title_ne' => $t->title_ne,
            'description_en' => $t->description_en ? str($t->description_en)->limit(140)->toString() : null,
            'test_type' => $t->test_type,
            'is_previous_year' => (bool) ($t->is_previous_year ?? false),
            'access_type' => $t->access_type,
            'price' => $t->access_type === 'free' ? 0.0 : (float) ($t->price ?? 0),
            'currency' => $t->currency ?? 'NPR',
            'duration_minutes' => $t->duration_minutes,
            'total_marks' => $t->total_marks !== null ? (float) $t->total_marks : null,
            'questions_count' => (int) ($t->questions_count ?? 0),
            'category' => $t->category?->only(['name_en','name_ne','slug']),
            'examination' => $t->examination?->only(['name_en','slug']),
            'creator' => $t->creator?->name,
            'language_mode' => $t->language_mode,
            // Guests land on login first; students go to the test page.
            'start_href' => '/student/tests/'.$t->id,
        ];
    }

    public static function materialCard(StudyMaterial $m): array
    {
        return [
            'id' => $m->id,
            'slug' => $m->slug,
            'title_en' => $m->title_en,
            'title_ne' => $m->title_ne ?? null,
            'material_type' => $m->material_type ?? null,
            'access_level' => $m->effectiveAccessLevel(),
            'price' => $m->price !== null ? (float) $m->price : null,
            'category' => $m->resourceCategory?->only(['name_en','name_ne','slug']),
            'examination' => $m->examination?->only(['name_en','slug']),
            'href' => '/resources/'.$m->slug,
        ];
    }

    public static function publicImageUrl(?string $path): ?string
    {
        if (!$path) return null;
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) return $path;
        return Storage::disk('public')->url($path);
    }

    /**
     * The 14 homepage exam-category cards. Counts are real (published
     * courses + platform tests matching the category/keyword) and are
     * omitted (null) when zero — never fabricated.
     */
    public static function examCategoryCards(): array
    {
        $defs = [
            ['key'=>'loksewa','icon'=>'landmark','title_en'=>'Loksewa Aayog','title_ne'=>'लोक सेवा आयोग','desc'=>'Section Officer, Nayab Subba, Kharidar and more.','category'=>'government-loksewa','search'=>'Loksewa','keywords'=>['loksewa','section officer','nayab','kharidar']],
            ['key'=>'tsc','icon'=>'school','title_en'=>'Teacher Service Commission','title_ne'=>'शिक्षक सेवा आयोग','desc'=>'Primary, lower-secondary and secondary teaching licences.','category'=>'teaching','search'=>'Teacher Service','keywords'=>['teacher service','teaching licence','shikshak']],
            ['key'=>'police','icon'=>'shield','title_en'=>'Nepal Police','title_ne'=>'नेपाल प्रहरी','desc'=>'Constable, ASI and Inspector preparation.','category'=>'security-forces','search'=>'Nepal Police','keywords'=>['police','constable','asi','inspector']],
            ['key'=>'army','icon'=>'medal','title_en'=>'Nepal Army','title_ne'=>'नेपाली सेना','desc'=>'Officer cadet and soldier recruitment exams.','category'=>'security-forces','search'=>'Nepal Army','keywords'=>['army','cadet','soldier']],
            ['key'=>'apf','icon'=>'flag','title_en'=>'Armed Police Force','title_ne'=>'सशस्त्र प्रहरी बल','desc'=>'APF constable to inspector level preparation.','category'=>'security-forces','search'=>'Armed Police','keywords'=>['armed police','apf']],
            ['key'=>'banking','icon'=>'bank','title_en'=>'Banking Exams','title_ne'=>'बैंकिङ परीक्षा','desc'=>'Commercial and development bank recruitment.','category'=>'banking-finance','search'=>'Banking','keywords'=>['bank','banking']],
            ['key'=>'nrb','icon'=>'coins','title_en'=>'NRB','title_ne'=>'नेपाल राष्ट्र बैंक','desc'=>'Nepal Rastra Bank assistant and officer exams.','category'=>'banking-finance','search'=>'Nepal Rastra Bank','keywords'=>['nrb','rastra bank']],
            ['key'=>'engineering','icon'=>'compass','title_en'=>'Engineering','title_ne'=>'इन्जिनियरिङ','desc'=>'Engineering licence and government technical posts.','category'=>'professional-examinations','search'=>'Engineering','keywords'=>['engineering','engineer','nec']],
            ['key'=>'health','icon'=>'heart','title_en'=>'Health Service','title_ne'=>'स्वास्थ्य सेवा','desc'=>'Staff nurse, HA, lab and health officer exams.','category'=>'health','search'=>'Health','keywords'=>['health','nurse','lab']],
            ['key'=>'agriculture','icon'=>'leaf','title_en'=>'Agriculture','title_ne'=>'कृषि','desc'=>'Agriculture officer and JT/JTA preparation.','category'=>'government-loksewa','search'=>'Agriculture','keywords'=>['agriculture','krishi','jta']],
            ['key'=>'cee','icon'=>'stethoscope','title_en'=>'CEE','title_ne'=>'चिकित्सा प्रवेश','desc'=>'Medical entrance (MBBS/BDS) preparation.','category'=>'entrance-examinations','search'=>'CEE','keywords'=>['cee','mbbs','medical entrance']],
            ['key'=>'ioe','icon'=>'drafting','title_en'=>'IOE','title_ne'=>'इन्जिनियरिङ प्रवेश','desc'=>'IOE engineering entrance preparation.','category'=>'entrance-examinations','search'=>'IOE','keywords'=>['ioe']],
            ['key'=>'cmat','icon'=>'briefcase','title_en'=>'CMAT','title_ne'=>'व्यवस्थापन प्रवेश','desc'=>'BBA/BBM management entrance preparation.','category'=>'entrance-examinations','search'=>'CMAT','keywords'=>['cmat']],
            ['key'=>'other','icon'=>'grid','title_en'=>'Other Competitive Exams','title_ne'=>'अन्य प्रतिस्पर्धात्मक परीक्षा','desc'=>'NGO/INGO, private sector and professional exams.','category'=>null,'search'=>null,'keywords'=>[]],
        ];

        $courses = Course::where('status','published')
            ->with('category:id,slug')->get(['id','title_en','examination_category_id']);
        $tests = ExamTest::where('status','published')->where('visibility','platform')
            ->whereNotNull('published_version_id')
            ->with('category:id,slug')->get(['id','title_en','examination_category_id']);

        return collect($defs)->map(function ($d) use ($courses, $tests) {
            $match = function ($item) use ($d) {
                if (!$d['category']) return false;
                if (($item->category?->slug) !== $d['category']) return false;
                // Broad cards count the whole category; specific ones need a keyword.
                $broad = in_array($d['key'], ['loksewa','banking','health'], true);
                if ($broad) return true;
                $title = strtolower($item->title_en ?? '');
                foreach ($d['keywords'] as $k) if (str_contains($title, $k)) return true;
                return false;
            };
            $count = $courses->filter($match)->count() + $tests->filter($match)->count();
            $href = $d['category']
                ? '/examinations/category/'.$d['category']
                : '/examinations';
            return [
                'key'=>$d['key'],'icon'=>$d['icon'],'title_en'=>$d['title_en'],'title_ne'=>$d['title_ne'],
                'description'=>$d['desc'],'href'=>$href,
                'courses_href'=>'/courses?search='.urlencode($d['search'] ?? ''),
                'tests_href'=>'/mock-tests?search='.urlencode($d['search'] ?? ''),
                'count'=> $count > 0 ? $count : null,
            ];
        })->all();
    }
}
