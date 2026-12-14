<?php
namespace App\Http\Controllers\Public;
use App\Domain\Public\CataloguePresenter;
use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Course;
use App\Models\HomepageBanner;
use App\Models\LiveClass;
use App\Models\Notice;
use App\Models\StudyMaterial;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller {
    public function __invoke(): Response {
        $seo = ['title'=>'ParikshyaMantra — Learn. Practice. Achieve. | Loksewa, Banking, Teaching & Entrance Preparation Nepal',
            'description'=>'Nepal\'s online learning platform for Loksewa, banking, teaching, security, health and entrance examinations. Courses, live classes, free mock tests, study materials and analytics in Nepali and English.',
            'canonical'=>url('/'),'robots'=>'index,follow','og_image'=>null];
        if (!Schema::hasTable('homepage_banners')) {
            return Inertia::render('Public/Home', array_merge($this->empty(), ['seo'=>$seo]));
        }

        $banners = HomepageBanner::activeNow()->get()->map(fn($b)=>[
            'id'=>$b->id,'title_en'=>$b->title_en,'title_ne'=>$b->title_ne,
            'subtitle_en'=>$b->subtitle_en,'subtitle_ne'=>$b->subtitle_ne,
            'image_url'=>$b->image_path ? Storage::disk('public')->url($b->image_path) : null,
            'image_alt'=>$b->image_alt,'link_url'=>$b->link_url,
            'button_label_en'=>$b->button_label_en,'button_label_ne'=>$b->button_label_ne,
        ])->values();

        $popularCourses = CataloguePresenter::publishedCourses()
            ->orderBy('sort_order')->latest('published_at')->latest('id')->limit(10)->get()
            ->map(fn(Course $c)=>CataloguePresenter::courseCard($c))->values();

        $freeTests = CataloguePresenter::publishedTests()->where('access_type','free')
            ->latest('published_at')->latest('id')->limit(6)->get()
            ->map(fn($t)=>CataloguePresenter::testCard($t))->values();

        // Live classes of published courses only; meeting/recording URLs never exposed.
        $liveBase = LiveClass::query()
            ->whereHas('course', fn($q)=>$q->where('status','published'))
            ->with(['course:id,title_en,slug','host:id,name']);
        $upcoming = (clone $liveBase)
            ->whereIn('status',['scheduled','live'])
            ->where('ends_at','>=',now())
            ->orderBy('starts_at')->limit(6)->get()
            ->map(fn($l)=>self::liveCard($l))->values();
        $recorded = (clone $liveBase)
            ->where('status','completed')->whereNotNull('recording_url')
            ->latest('starts_at')->limit(6)->get()
            ->map(fn($l)=>self::liveCard($l))->values();

        $latestMaterials = StudyMaterial::publiclyVisible()
            ->with(['resourceCategory:id,name_en,name_ne,slug','examination:id,name_en,slug'])
            ->latest('published_at')->latest('id')->limit(6)->get()
            ->map(fn($m)=>CataloguePresenter::materialCard($m))->values();

        return Inertia::render('Public/Home',[
            'banners'=>$banners,
            'examCategories'=>CataloguePresenter::examCategoryCards(),
            'popularCourses'=>$popularCourses,
            'freeTests'=>$freeTests,
            'liveClasses'=>['upcoming'=>$upcoming,'recorded'=>$recorded],
            'latestMaterials'=>$latestMaterials,
            'latestArticles'=>Article::publiclyVisible()->where('type','blog')->latest('published_at')->limit(3)
                ->get(['id','slug','title_en','title_ne','excerpt_en','published_at']),
            'currentAffairs'=>Article::publiclyVisible()->where('type','current_affairs')
                ->latest('affairs_date')->latest('published_at')->limit(4)
                ->get(['id','slug','title_en','title_ne','excerpt_en','affairs_date','published_at']),
            'latestNotices'=>Notice::publiclyVisible()->where('audience','all')
                ->orderByDesc('is_pinned')->latest('published_at')->limit(6)
                ->get(['id','slug','title_en','title_ne','type','published_at']),
            'seo'=>$seo,
        ]);
    }

    private static function liveCard(LiveClass $l): array {
        $now = now();
        $isLive = $l->status === 'live'
            || ($l->status === 'scheduled' && $l->starts_at?->lte($now) && $l->ends_at?->gte($now));
        return [
            'id'=>$l->id,'title_en'=>$l->title_en,'title_ne'=>$l->title_ne,
            'teacher'=>$l->host?->name,
            'course_title'=>$l->course?->title_en,
            'course_href'=>$l->course ? '/courses/'.$l->course->slug : null,
            'starts_at'=>$l->starts_at?->toIso8601String(),
            'ends_at'=>$l->ends_at?->toIso8601String(),
            'status'=>$l->status,'is_live'=>$isLive,
            'has_recording'=>(bool)$l->recording_url,
            // Join/recording stay behind the existing enrolled-only routes.
            'join_href'=>'/student/live-classes/'.$l->id.'/join',
            'recording_href'=>'/student/live-classes/'.$l->id.'/recording',
        ];
    }

    private function empty(): array {
        return ['banners'=>[],'examCategories'=>[],'popularCourses'=>[],'freeTests'=>[],
            'liveClasses'=>['upcoming'=>[],'recorded'=>[]],'latestMaterials'=>[],
            'latestArticles'=>[],'currentAffairs'=>[],'latestNotices'=>[]];
    }
}
