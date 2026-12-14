<?php
namespace App\Http\Controllers\Public;
use App\Domain\Content\NoticeDispatcher;
use App\Domain\Content\ResourceAccessService;
use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\CmsPage;
use App\Models\ContentRedirect;
use App\Models\Course;
use App\Models\Examination;
use App\Models\ExaminationCategory;
use App\Models\Notice;
use App\Models\ProductPackage;
use App\Models\ResourceCategory;
use App\Models\StudyMaterial;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;

/** Phase 10 public content: pages, blog/current affairs, notices, resources, SEO. */
class ContentController extends Controller {
    private function redirectFor(string $type, string $slug, string $prefix) {
        $r = ContentRedirect::where('content_type',$type)->where('old_slug',$slug)->first();
        return $r ? redirect($prefix.$r->new_slug, 301) : null;
    }
    private function articleCard(Article $a): array {
        return ['id'=>$a->id,'type'=>$a->type,'slug'=>$a->slug,'title_en'=>$a->title_en,'title_ne'=>$a->title_ne,
            'excerpt_en'=>$a->excerpt_en,'excerpt_ne'=>$a->excerpt_ne,
            'cover_url'=>$a->cover_image ? Storage::disk('public')->url($a->cover_image) : null,
            'cover_alt'=>$a->cover_alt,'tags'=>$a->tags ?? [],'is_featured'=>(bool)$a->is_featured,
            'views'=>$a->views,'affairs_date'=>$a->affairs_date?->format('Y-m-d'),
            'published_at'=>$a->published_at?->toIso8601String(),
            'category'=>$a->category?->only(['id','name_en','name_ne','slug']),
            'author'=>$a->author?->only(['id','name']),
            'examination'=>$a->examination?->only(['id','name_en','slug'])];
    }
    private function materialCard(Request $r, StudyMaterial $m): array {
        // NEVER include file_path or any storage URL for the private file.
        return ['id'=>$m->id,'slug'=>$m->slug,'title_en'=>$m->title_en,'title_ne'=>$m->title_ne,
            'description_en'=>$m->description_en,'description_ne'=>$m->description_ne,
            'material_type'=>$m->material_type,'access_level'=>$m->effectiveAccessLevel(),
            'price'=>$m->price!==null?(float)$m->price:null,'language'=>$m->language,
            'file_size'=>$m->file_size,'mime_type'=>$m->mime_type,'pages'=>$m->pages,
            'has_file'=>(bool)$m->file_path,'download_count'=>$m->download_count,
            'can_download'=>app(ResourceAccessService::class)->canDownload($r->user(),$m),
            'resource_category'=>$m->resourceCategory?->only(['id','name_en','name_ne','slug']),
            'examination'=>$m->examination?->only(['id','name_en','slug']),
            'examination_category'=>$m->category?->only(['id','name_en','slug']),
            'course'=>$m->course?->only(['id','title_en'])];
    }

    // ---------- CMS pages ----------
    public function page(Request $r, string $slug) {
        $page = CmsPage::where('slug',$slug)->first();
        if (!$page || !$page->isPubliclyVisible()) {
            if ($redir = $this->redirectFor('CmsPage',$slug,'/page/')) return $redir;
            abort(404);
        }
        return Inertia::render('Public/Page',[
            'page'=>['slug'=>$page->slug,'title_en'=>$page->title_en,'title_ne'=>$page->title_ne,
                'body_en'=>$page->body_en,'body_ne'=>$page->body_ne,'template'=>$page->template],
            'seo'=>$page->seoArray($page->title_en, null, url('/page/'.$page->slug)),
        ]);
    }
    public function about(Request $r) {
        // Legacy /about keeps working (200) rendering the CMS About page.
        $page = \Illuminate\Support\Facades\Schema::hasTable('cms_pages') ? CmsPage::where('slug','about')->first() : null;
        if ($page && $page->isPubliclyVisible()) return $this->page($r,'about');
        return Inertia::render('Public/About');
    }

    // ---------- Articles ----------
    public function articles(Request $r, string $type='blog') {
        $q = Article::publiclyVisible()->where('type',$type)
            ->with(['category:id,name_en,name_ne,slug','author:id,name','examination:id,name_en,slug']);
        if ($r->filled('search')) $q->where(fn($x)=>$x->where('title_en','like','%'.$r->search.'%')
            ->orWhere('title_ne','like','%'.$r->search.'%')->orWhere('body_en','like','%'.$r->search.'%'));
        if ($r->filled('category')) $q->whereHas('category',fn($c)=>$c->where('slug',$r->category));
        if ($r->filled('tag')) $q->where('tags','like','%"'.$r->tag.'"%');
        if ($r->filled('examination_id')) $q->where('examination_id',$r->examination_id);
        if ($type==='current_affairs' && $r->filled('month')) {
            [$y,$m] = array_pad(explode('-',$r->month),2,null);
            if ($y && $m) $q->whereYear('affairs_date',(int)$y)->whereMonth('affairs_date',(int)$m);
        }
        $articles = $q->orderByDesc('is_featured')
            ->orderByDesc($type==='current_affairs' ? 'affairs_date' : 'published_at')
            ->paginate(12)->withQueryString();
        $articles->getCollection()->transform(fn($a)=>$this->articleCard($a));
        return Inertia::render('Public/Articles',[
            'type'=>$type,'articles'=>$articles,
            'filters'=>$r->only(['search','category','tag','examination_id','month']),
            'categories'=>ArticleCategory::where('is_active',true)->orderBy('sort_order')->get(['id','name_en','name_ne','slug']),
            'examinations'=>Examination::where('is_active',true)->orderBy('name_en')->get(['id','name_en']),
            'seo'=>['title'=>($type==='current_affairs'?'Current Affairs':'Blog').' — ParikshyaMantra',
                'description'=>$type==='current_affairs'?'Daily current affairs for competitive examinations in Nepal.':'Exam preparation articles, study tips and career guidance for Nepal.',
                'canonical'=>url($type==='current_affairs'?'/current-affairs':'/blog'),'robots'=>'index,follow','og_image'=>null],
        ]);
    }
    public function article(Request $r, string $slug, string $type='blog') {
        $a = Article::with(['category','author:id,name','examination:id,name_en,slug'])
            ->where('slug',$slug)->where('type',$type)->first();
        if (!$a || !$a->isPubliclyVisible()) {
            if ($redir = $this->redirectFor('Article',$slug,($type==='current_affairs'?'/current-affairs/':'/blog/'))) return $redir;
            abort(404);
        }
        $a->increment('views');
        $related = Article::publiclyVisible()->where('type',$type)->whereKeyNot($a->id)
            ->when($a->article_category_id, fn($q)=>$q->where('article_category_id',$a->article_category_id))
            ->latest('published_at')->limit(3)->with(['category:id,name_en,slug','author:id,name'])->get()
            ->map(fn($x)=>$this->articleCard($x))->values();
        $url = url(($type==='current_affairs'?'/current-affairs/':'/blog/').$a->slug);
        return Inertia::render('Public/Article',[
            'type'=>$type,
            'article'=>[...$this->articleCard($a),'body_en'=>$a->body_en,'body_ne'=>$a->body_ne,'url'=>$url],
            'related'=>$related,
            'share'=>['facebook'=>'https://www.facebook.com/sharer/sharer.php?u='.urlencode($url),
                'x'=>'https://twitter.com/intent/tweet?url='.urlencode($url).'&text='.urlencode($a->title_en),
                'whatsapp'=>'https://wa.me/?text='.urlencode($a->title_en.' '.$url)],
            'seo'=>$a->seoArray($a->title_en,$a->excerpt_en,$url),
            'jsonLd'=>['@context'=>'https://schema.org','@type'=>'Article','headline'=>$a->title_en,
                'description'=>$a->excerpt_en,'datePublished'=>$a->published_at?->toIso8601String(),
                'author'=>['@type'=>'Person','name'=>$a->author?->name ?? 'ParikshyaMantra'],
                'mainEntityOfPage'=>$url],
        ]);
    }

    // ---------- Notices ----------
    public function notices(Request $r) {
        $user = $r->user();
        $q = Notice::publiclyVisible()->with(['examination:id,name_en','organization:id,name']);
        // Guests: public audience only. Users: all + matching targeted.
        $q->where(function($x) use ($user) {
            $x->where('audience','all');
            if ($user) {
                if ($user->hasRole('Student')) $x->orWhere('audience','students');
                if ($user->hasAnyRole(['Internal Teacher','External Teacher','Assistant Teacher','Guest Teacher'])) $x->orWhere('audience','teachers');
                if ($user->hasAnyRole(['Institution Owner','Institution Admin','Institution Staff'])) $x->orWhere('audience','institutions');
                $orgIds = $user->activeOrganizations()->pluck('organizations.id');
                if ($orgIds->isNotEmpty()) $x->orWhere(fn($o)=>$o->where('audience','organization')->whereIn('organization_id',$orgIds));
                if ($user->isCentralAdmin()) $x->orWhere('audience','organization');
            }
        });
        if ($r->filled('type')) $q->where('type',$r->type);
        if ($r->filled('search')) $q->where(fn($x)=>$x->where('title_en','like','%'.$r->search.'%')->orWhere('title_ne','like','%'.$r->search.'%'));
        $notices = $q->orderByDesc('is_pinned')->latest('published_at')->paginate(15)->withQueryString();
        $notices->getCollection()->transform(fn($n)=>[
            'id'=>$n->id,'slug'=>$n->slug,'title_en'=>$n->title_en,'title_ne'=>$n->title_ne,'type'=>$n->type,
            'audience'=>$n->audience,'is_pinned'=>(bool)$n->is_pinned,'has_attachment'=>(bool)$n->attachment_path,
            'published_at'=>$n->published_at?->toIso8601String(),'expires_at'=>$n->expires_at?->toIso8601String(),
            'examination'=>$n->examination?->only(['id','name_en'])]);
        return Inertia::render('Public/Notices',[
            'notices'=>$notices,'filters'=>$r->only(['type','search']),
            'seo'=>['title'=>'Notices — ParikshyaMantra','description'=>'Official notices, results, vacancies and admit-card announcements.',
                'canonical'=>url('/notices'),'robots'=>'index,follow','og_image'=>null],
        ]);
    }
    public function notice(Request $r, string $slug) {
        $n = Notice::with(['examination:id,name_en','organization:id,name'])->where('slug',$slug)->first();
        if (!$n) abort(404);
        abort_unless(NoticeDispatcher::visibleTo($n,$r->user()), $r->user() ? 403 : 404);
        return Inertia::render('Public/Notice',[
            'notice'=>['id'=>$n->id,'slug'=>$n->slug,'title_en'=>$n->title_en,'title_ne'=>$n->title_ne,
                'body_en'=>$n->body_en,'body_ne'=>$n->body_ne,'type'=>$n->type,'audience'=>$n->audience,
                'is_pinned'=>(bool)$n->is_pinned,'has_attachment'=>(bool)$n->attachment_path,
                'attachment_name'=>$n->attachment_name,
                'published_at'=>$n->published_at?->toIso8601String(),
                'examination'=>$n->examination?->only(['id','name_en'])],
            'seo'=>$n->seoArray($n->title_en,null,url('/notices/'.$n->slug)),
        ]);
    }
    public function noticeAttachment(Request $r, string $slug) {
        $n = Notice::where('slug',$slug)->firstOrFail();
        abort_unless(NoticeDispatcher::visibleTo($n,$r->user()),403);
        abort_unless($n->attachment_path && Storage::disk('private')->exists($n->attachment_path),404);
        return Storage::disk('private')->download($n->attachment_path, $n->attachment_name ?: basename($n->attachment_path));
    }

    // ---------- Resources ----------
    public function resources(Request $r) {
        $q = StudyMaterial::publiclyVisible()
            ->with(['resourceCategory:id,name_en,name_ne,slug','examination:id,name_en,slug','category:id,name_en,slug','course:id,title_en']);
        if ($r->filled('search')) $q->where(fn($x)=>$x->where('title_en','like','%'.$r->search.'%')->orWhere('title_ne','like','%'.$r->search.'%'));
        if ($r->filled('category')) $q->whereHas('resourceCategory',fn($c)=>$c->where('slug',$r->category));
        if ($r->filled('examination_id')) $q->where('examination_id',$r->examination_id);
        if ($r->filled('material_type')) $q->where('material_type',$r->material_type);
        if ($r->filled('access_level')) $q->where(fn($x)=>$x->where('access_level',$r->access_level)
            ->orWhere(fn($y)=>$y->whereNull('access_level')->where('access',$r->access_level)));
        $materials = $q->latest('published_at')->latest('id')->paginate(12)->withQueryString();
        $materials->getCollection()->transform(fn($m)=>$this->materialCard($r,$m));
        return Inertia::render('Public/Resources',[
            'materials'=>$materials,'filters'=>$r->only(['search','category','examination_id','material_type','access_level']),
            'categories'=>ResourceCategory::where('is_active',true)->orderBy('sort_order')->get(['id','name_en','name_ne','slug','parent_id']),
            'examinations'=>Examination::where('is_active',true)->orderBy('name_en')->get(['id','name_en']),
            'seo'=>['title'=>'Study Resources — ParikshyaMantra','description'=>'Free and premium study materials, notes and past papers for examinations in Nepal.',
                'canonical'=>url('/resources'),'robots'=>'index,follow','og_image'=>null],
        ]);
    }
    public function resource(Request $r, string $slug) {
        $m = StudyMaterial::with(['resourceCategory','examination:id,name_en,slug','category:id,name_en,slug','course:id,title_en'])
            ->where('slug',$slug)->first();
        if (!$m) { if ($redir=$this->redirectFor('StudyMaterial',$slug,'/resources/')) return $redir; abort(404); }
        $access = app(ResourceAccessService::class);
        abort_unless($m->isPubliclyVisible() || $access->canPreview($r->user(),$m),404);
        $can = $access->canDownload($r->user(),$m);
        return Inertia::render('Public/Resource',[
            'material'=>[...$this->materialCard($r,$m),
                'signed_download_url'=>$can && $m->file_path
                    ? URL::temporarySignedRoute('resources.download.signed', now()->addMinutes(15), ['material'=>$m->id]) : null],
            'seo'=>$m->seoArray($m->title_en,$m->description_en,url('/resources/'.$m->slug)),
        ]);
    }
    public function downloadResource(Request $r, StudyMaterial $material) {
        abort_unless(app(ResourceAccessService::class)->canDownload($r->user(),$material),403,
            $material->effectiveAccessLevel()==='paid'
                ? 'This is paid material. Purchase a package containing it or subscribe to download.'
                : 'You do not have access to this material.');
        return $this->serveMaterial($material,false);
    }
    public function signedDownload(Request $r, StudyMaterial $material) {
        // Signature + expiry verified by the 'signed' middleware.
        return $this->serveMaterial($material,false);
    }
    public function viewResource(Request $r, StudyMaterial $material) {
        abort_unless(app(ResourceAccessService::class)->canDownload($r->user(),$material),403);
        return $this->serveMaterial($material,true);
    }
    private function serveMaterial(StudyMaterial $m, bool $inline) {
        if ($m->file_path) {
            // Demo/ephemeral: regenerate the demo PDF if the file vanished.
            if (!Storage::disk('private')->exists($m->file_path)
                && $m->slug==='demo-study-resource') {
                \App\Domain\Identity\DemoAccounts::ensureDemoPdf($m->file_path);
            }
            abort_unless(Storage::disk('private')->exists($m->file_path),404,'File not found.');
            if (!$inline) $m->increment('download_count');
            $name = ($m->slug ?: 'material-'.$m->id).'.'.pathinfo($m->file_path,PATHINFO_EXTENSION);
            return $inline
                ? Storage::disk('private')->response($m->file_path,$name,['Content-Disposition'=>'inline; filename="'.$name.'"'])
                : Storage::disk('private')->download($m->file_path,$name);
        }
        abort_unless($m->external_url,404,'No file is attached to this material.');
        if (!$inline) $m->increment('download_count');
        return redirect()->away($m->external_url);
    }

    // ---------- SEO ----------
    public function sitemap() {
        $xml = Cache::remember('sitemap.xml', 3600, function () {
            $urls = [url('/'),url('/examinations'),url('/packages'),url('/blog'),url('/current-affairs'),url('/notices'),url('/resources'),url('/courses'),url('/mock-tests')];
            $indexable = fn($q)=>$q->where(fn($x)=>$x->whereNull('robots')->orWhere('robots','not like','%noindex%'));
            foreach ($indexable(CmsPage::publiclyVisible())->pluck('slug') as $s) $urls[] = url('/page/'.$s);
            foreach ($indexable(Article::publiclyVisible())->get(['slug','type']) as $a)
                $urls[] = url(($a->type==='current_affairs'?'/current-affairs/':'/blog/').$a->slug);
            foreach ($indexable(Notice::publiclyVisible()->where('audience','all'))->pluck('slug') as $s) $urls[] = url('/notices/'.$s);
            foreach (Examination::where('is_active',true)->pluck('slug') as $s) $urls[] = url('/examinations/'.$s);
            foreach (ExaminationCategory::where('is_active',true)->pluck('slug') as $s) $urls[] = url('/examinations/category/'.$s);
            foreach ($indexable(Course::where('status','published'))->pluck('slug') as $s) if ($s) $urls[] = url('/courses/'.$s);
            foreach ($indexable(ProductPackage::where('status','published'))->pluck('slug') as $s) $urls[] = url('/packages/'.$s);
            foreach ($indexable(StudyMaterial::publiclyVisible())->pluck('slug') as $s) if ($s) $urls[] = url('/resources/'.$s);
            $urls = array_values(array_unique($urls));
            $out = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
            foreach ($urls as $u) $out .= '  <url><loc>'.e($u).'</loc></url>'."\n";
            return $out.'</urlset>';
        });
        return response($xml,200,['Content-Type'=>'application/xml']);
    }
    public function robots() {
        return response("User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /student\nDisallow: /teacher\nDisallow: /institution\nSitemap: ".url('/sitemap.xml')."\n",
            200,['Content-Type'=>'text/plain']);
    }
}
