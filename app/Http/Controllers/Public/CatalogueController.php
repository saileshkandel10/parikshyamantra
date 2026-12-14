<?php
namespace App\Http\Controllers\Public;

use App\Domain\Public\CataloguePresenter;
use App\Http\Controllers\Controller;
use App\Models\AppWaitlist;
use App\Models\Article;
use App\Models\Course;
use App\Models\Examination;
use App\Models\ExaminationCategory;
use App\Models\Notice;
use App\Models\StudyMaterial;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public catalogues: /courses, /courses/{slug}, /mock-tests, /search.
 * Published/platform content only; no answer keys or paid bodies leak.
 */
class CatalogueController extends Controller
{
    public function courses(Request $r): Response
    {
        $q = CataloguePresenter::publishedCourses();
        if ($r->filled('search')) {
            $s = '%'.$r->search.'%';
            $q->where(fn($x)=>$x->where('title_en','like',$s)->orWhere('title_ne','like',$s)
                ->orWhere('description_en','like',$s));
        }
        if ($r->filled('category')) {
            $q->whereHas('category', fn($c)=>$c->where('slug',$r->category));
        }
        if ($r->filled('access')) {
            $q->where('access_type', $r->access === 'free' ? 'free' : 'paid');
        }
        if ($r->filled('level')) $q->where('level',$r->level);
        match ($r->input('sort')) {
            'price_low' => $q->orderByRaw("CASE WHEN access_type='free' THEN 0 ELSE COALESCE(price,0) END ASC"),
            'price_high' => $q->orderByRaw("CASE WHEN access_type='free' THEN 0 ELSE COALESCE(price,0) END DESC"),
            'newest' => $q->latest('published_at')->latest('id'),
            default => $q->orderBy('sort_order')->latest('published_at')->latest('id'),
        };
        $courses = $q->paginate(12)->withQueryString();
        $courses->getCollection()->transform(fn(Course $c)=>CataloguePresenter::courseCard($c));

        return Inertia::render('Public/Courses/Index', [
            'courses' => $courses,
            'filters' => $r->only(['search','category','access','level','sort']),
            'categories' => ExaminationCategory::active()->whereNull('parent_id')
                ->orderBy('sort_order')->get(['id','name_en','name_ne','slug']),
            'seo' => ['title'=>'All Courses — ParikshyaMantra',
                'description'=>'Loksewa, banking, teaching, security, health and entrance preparation courses for Nepal, in Nepali and English.',
                'canonical'=>url('/courses'),'robots'=>'index,follow','og_image'=>null],
        ]);
    }

    public function course(Request $r, string $slug): Response
    {
        $course = CataloguePresenter::publishedCourses()->where('slug',$slug)->firstOrFail();
        $course->load(['publishedSections.lessons'=>fn($q)=>$q->where('status','published'),'publishedLessons']);
        $sections = $course->publishedSections->map(fn($s)=>[
            'id'=>$s->id,'title_en'=>$s->title_en,'title_ne'=>$s->title_ne ?? null,
            'lessons'=>$s->lessons->map(fn($l)=>self::lessonPreview($l))->values(),
        ])->values();
        $unsectioned = $course->publishedLessons
            ->whereNull('course_section_id')
            ->map(fn($l)=>self::lessonPreview($l))->values();

        $user = $r->user();
        $enrolled = $user ? $course->enrollments()
            ->where('user_id',$user->id)->whereIn('status',['active','completed'])->exists() : false;

        $related = CataloguePresenter::publishedCourses()
            ->whereKeyNot($course->id)
            ->when($course->examination_category_id,
                fn($q)=>$q->where('examination_category_id',$course->examination_category_id))
            ->latest('published_at')->limit(4)->get()
            ->map(fn(Course $c)=>CataloguePresenter::courseCard($c))->values();

        return Inertia::render('Public/Courses/Show', [
            'course' => array_merge(CataloguePresenter::courseCard($course), [
                'description_en' => $course->description_en,
                'description_ne' => $course->description_ne,
            ]),
            'sections' => $sections,
            'unsectionedLessons' => $unsectioned,
            'enrolled' => $enrolled,
            'related' => $related,
            'seo' => ['title'=>$course->title_en.' — ParikshyaMantra',
                'description'=>str($course->description_en ?? '')->limit(155)->toString() ?: null,
                'canonical'=>url('/courses/'.$course->slug),'robots'=>'index,follow',
                'og_image'=>CataloguePresenter::publicImageUrl($course->thumbnail_path)],
        ]);
    }

    private static function lessonPreview($l): array
    {
        // Titles/types/duration only — never bodies, video or file paths.
        return ['id'=>$l->id,'title_en'=>$l->title_en,'title_ne'=>$l->title_ne,
            'lesson_type'=>$l->lesson_type,'duration_minutes'=>$l->duration_minutes,
            'is_free_preview'=>(bool)$l->is_free_preview];
    }

    public function mockTests(Request $r): Response
    {
        $q = CataloguePresenter::publishedTests();
        if ($r->filled('search')) {
            $s = '%'.$r->search.'%';
            $q->where(fn($x)=>$x->where('title_en','like',$s)->orWhere('title_ne','like',$s)
                ->orWhere('description_en','like',$s));
        }
        if ($r->filled('category')) {
            $q->whereHas('category', fn($c)=>$c->where('slug',$r->category));
        }
        if ($r->boolean('free') || $r->input('access') === 'free') $q->where('access_type','free');
        if ($r->input('access') === 'paid') $q->where('access_type','paid');
        // type: practice|mock|examination|daily|subject|previous_year|full_length
        switch ($r->input('type')) {
            case 'practice': case 'mock': case 'examination':
                $q->where('test_type',$r->input('type')); break;
            case 'daily':
                $q->where('test_type','practice')->where('access_type','free'); break;
            case 'subject':
                $q->where('test_type','practice'); break;
            case 'previous_year':
                $q->where(fn($x)=>$x->where('is_previous_year',true)
                    ->orWhere('title_en','like','%previous%')
                    ->orWhere('title_en','like','%old question%')); break;
            case 'full_length':
                $q->whereIn('test_type',['mock','examination']); break;
        }
        $tests = $q->latest('published_at')->latest('id')->paginate(12)->withQueryString();
        $tests->getCollection()->transform(fn($t)=>CataloguePresenter::testCard($t));

        return Inertia::render('Public/MockTests', [
            'tests' => $tests,
            'filters' => array_merge($r->only(['search','category','access','type']),
                ['free'=>$r->boolean('free')]),
            'categories' => ExaminationCategory::active()->whereNull('parent_id')
                ->orderBy('sort_order')->get(['id','name_en','name_ne','slug']),
            'seo' => ['title'=>'Mock Tests — ParikshyaMantra',
                'description'=>'Free and premium Loksewa, banking, teaching and entrance mock tests with instant results and analytics.',
                'canonical'=>url('/mock-tests'),'robots'=>'index,follow','og_image'=>null],
        ]);
    }

    public function search(Request $r): Response
    {
        $term = trim((string) $r->input('q',''));
        $like = '%'.$term.'%';
        $empty = ['examinations'=>[],'courses'=>[],'tests'=>[],'materials'=>[],'articles'=>[],'notices'=>[]];
        $results = $empty;
        if (mb_strlen($term) >= 2) {
            $results['examinations'] = Examination::active()
                ->where(fn($x)=>$x->where('name_en','like',$like)->orWhere('name_ne','like',$like))
                ->with('category:id,name_en,slug')->limit(8)->get()
                ->map(fn($e)=>['title'=>$e->name_en,'title_ne'=>$e->name_ne,
                    'subtitle'=>$e->category?->name_en,'href'=>'/examinations/'.$e->slug])->values();
            $results['courses'] = CataloguePresenter::publishedCourses()
                ->where(fn($x)=>$x->where('title_en','like',$like)->orWhere('title_ne','like',$like))
                ->limit(8)->get()->map(fn(Course $c)=>CataloguePresenter::courseCard($c))->values();
            $results['tests'] = CataloguePresenter::publishedTests()
                ->where(fn($x)=>$x->where('title_en','like',$like)->orWhere('title_ne','like',$like))
                ->limit(8)->get()->map(fn($t)=>CataloguePresenter::testCard($t))->values();
            $results['materials'] = StudyMaterial::publiclyVisible()
                ->with(['resourceCategory:id,name_en,name_ne,slug','examination:id,name_en,slug'])
                ->where(fn($x)=>$x->where('title_en','like',$like)->orWhere('title_ne','like',$like))
                ->limit(8)->get()->map(fn($m)=>CataloguePresenter::materialCard($m))->values();
            $results['articles'] = Article::publiclyVisible()
                ->where(fn($x)=>$x->where('title_en','like',$like)->orWhere('title_ne','like',$like))
                ->latest('published_at')->limit(8)
                ->get(['id','slug','title_en','title_ne','type','published_at'])
                ->map(fn($a)=>['title'=>$a->title_en,'title_ne'=>$a->title_ne,'type'=>$a->type,
                    'href'=>($a->type==='current_affairs'?'/current-affairs/':'/blog/').$a->slug])->values();
            $results['notices'] = Notice::publiclyVisible()->where('audience','all')
                ->where(fn($x)=>$x->where('title_en','like',$like)->orWhere('title_ne','like',$like))
                ->latest('published_at')->limit(8)
                ->get(['id','slug','title_en','title_ne','type','published_at'])
                ->map(fn($n)=>['title'=>$n->title_en,'title_ne'=>$n->title_ne,'type'=>$n->type,
                    'href'=>'/notices/'.$n->slug])->values();
        }
        return Inertia::render('Public/Search', [
            'q' => $term,
            'results' => $results,
            'seo' => ['title'=>($term ? 'Search: '.$term : 'Search').' — ParikshyaMantra',
                'description'=>'Search examinations, courses, mock tests, study materials and notices on ParikshyaMantra.',
                'canonical'=>url('/search'),'robots'=>'noindex,follow','og_image'=>null],
        ]);
    }

    public function waitlist(Request $r): RedirectResponse
    {
        $data = $r->validate(['email'=>'required|email:rfc|max:255']);
        AppWaitlist::firstOrCreate(
            ['email'=>strtolower(trim($data['email']))],
            ['source'=>'homepage-app']
        );
        return back()->with('success','You are on the list. We will email you when the ParikshyaMantra app launches.');
    }
}
