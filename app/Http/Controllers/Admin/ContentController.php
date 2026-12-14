<?php
namespace App\Http\Controllers\Admin;
use App\Domain\Content\ContentWorkflowService;
use App\Domain\Content\HtmlSanitizer;
use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\CmsPage;
use App\Models\ContentRedirect;
use App\Models\Examination;
use App\Models\ExaminationCategory;
use App\Models\HomepageBanner;
use App\Models\Notice;
use App\Models\Organization;
use App\Models\ResourceCategory;
use App\Models\StudyMaterial;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;

/** Generic admin content UI (Phase 10): pages/articles/notices/materials/banners. */
class ContentController extends Controller {
    public const TYPES = [
        'pages'=>['model'=>CmsPage::class,'label'=>'Pages','workflow'=>true],
        'articles'=>['model'=>Article::class,'label'=>'Articles','workflow'=>true],
        'notices'=>['model'=>Notice::class,'label'=>'Notices','workflow'=>true],
        'materials'=>['model'=>StudyMaterial::class,'label'=>'Study Resources','workflow'=>true],
        'banners'=>['model'=>HomepageBanner::class,'label'=>'Homepage Banners','workflow'=>false],
    ];
    private function spec(string $type): array { abort_unless(isset(self::TYPES[$type]),404); return self::TYPES[$type]; }
    private function guardView(Request $r): void {
        abort_unless($r->user()->can('content.view')||$r->user()->can('content.manage')||$r->user()->can('materials.manage'),403);
    }
    private function fields(string $type): array {
        $seo = [
            ['name'=>'meta_title_en','label'=>'Meta title (EN)','type'=>'text'],
            ['name'=>'meta_title_ne','label'=>'Meta title (NE)','type'=>'text'],
            ['name'=>'meta_description_en','label'=>'Meta description (EN)','type'=>'textarea'],
            ['name'=>'meta_description_ne','label'=>'Meta description (NE)','type'=>'textarea'],
            ['name'=>'og_image','label'=>'OG image URL','type'=>'text'],
            ['name'=>'canonical_url','label'=>'Canonical URL','type'=>'text'],
            ['name'=>'robots','label'=>'Robots','type'=>'select','options'=>['index,follow','noindex,follow','noindex,nofollow']],
        ];
        $schedule = [
            ['name'=>'publish_at','label'=>'Publish at','type'=>'datetime'],
            ['name'=>'expires_at','label'=>'Expires at','type'=>'datetime'],
        ];
        return match($type) {
            'pages'=>[
                ['name'=>'title_en','label'=>'Title (EN)','type'=>'text','required'=>true],
                ['name'=>'title_ne','label'=>'Title (NE)','type'=>'text'],
                ['name'=>'slug','label'=>'Slug','type'=>'text'],
                ['name'=>'body_en','label'=>'Body (EN, HTML)','type'=>'textarea'],
                ['name'=>'body_ne','label'=>'Body (NE, HTML)','type'=>'textarea'],
                ['name'=>'template','label'=>'Template','type'=>'select','options'=>['default','wide','landing']],
                ['name'=>'show_in_footer','label'=>'Show in footer','type'=>'checkbox'],
                ['name'=>'sort_order','label'=>'Sort order','type'=>'number'],
                ...$schedule,...$seo],
            'articles'=>[
                ['name'=>'type','label'=>'Type','type'=>'select','options'=>['blog','current_affairs'],'required'=>true],
                ['name'=>'title_en','label'=>'Title (EN)','type'=>'text','required'=>true],
                ['name'=>'title_ne','label'=>'Title (NE)','type'=>'text'],
                ['name'=>'slug','label'=>'Slug','type'=>'text'],
                ['name'=>'excerpt_en','label'=>'Excerpt (EN)','type'=>'textarea'],
                ['name'=>'excerpt_ne','label'=>'Excerpt (NE)','type'=>'textarea'],
                ['name'=>'body_en','label'=>'Body (EN, HTML)','type'=>'textarea'],
                ['name'=>'body_ne','label'=>'Body (NE, HTML)','type'=>'textarea'],
                ['name'=>'cover','label'=>'Cover image','type'=>'file'],
                ['name'=>'cover_alt','label'=>'Cover alt text','type'=>'text'],
                ['name'=>'article_category_id','label'=>'Category','type'=>'select','options_from'=>'articleCategories'],
                ['name'=>'tags','label'=>'Tags (comma separated)','type'=>'text'],
                ['name'=>'examination_category_id','label'=>'Exam category','type'=>'select','options_from'=>'examCategories'],
                ['name'=>'examination_id','label'=>'Examination','type'=>'select','options_from'=>'examinations'],
                ['name'=>'is_featured','label'=>'Featured','type'=>'checkbox'],
                ['name'=>'affairs_date','label'=>'Current-affairs date','type'=>'date'],
                ...$schedule,...$seo],
            'notices'=>[
                ['name'=>'title_en','label'=>'Title (EN)','type'=>'text','required'=>true],
                ['name'=>'title_ne','label'=>'Title (NE)','type'=>'text'],
                ['name'=>'slug','label'=>'Slug','type'=>'text'],
                ['name'=>'body_en','label'=>'Body (EN, HTML)','type'=>'textarea'],
                ['name'=>'body_ne','label'=>'Body (NE, HTML)','type'=>'textarea'],
                ['name'=>'type','label'=>'Type','type'=>'select','options'=>['notice','announcement','result','vacancy','admit_card'],'required'=>true],
                ['name'=>'audience','label'=>'Audience','type'=>'select','options'=>['all','students','teachers','institutions','organization'],'required'=>true],
                ['name'=>'organization_id','label'=>'Organization (for organization audience)','type'=>'select','options_from'=>'organizations'],
                ['name'=>'examination_category_id','label'=>'Exam category','type'=>'select','options_from'=>'examCategories'],
                ['name'=>'examination_id','label'=>'Examination','type'=>'select','options_from'=>'examinations'],
                ['name'=>'attachment','label'=>'Private attachment','type'=>'file'],
                ['name'=>'is_pinned','label'=>'Pinned','type'=>'checkbox'],
                ['name'=>'notify_on_publish','label'=>'Notify audience on publish','type'=>'checkbox'],
                ...$schedule,...$seo],
            'materials'=>[
                ['name'=>'title_en','label'=>'Title (EN)','type'=>'text','required'=>true],
                ['name'=>'title_ne','label'=>'Title (NE)','type'=>'text','required'=>true],
                ['name'=>'slug','label'=>'Slug','type'=>'text'],
                ['name'=>'description_en','label'=>'Description (EN)','type'=>'textarea'],
                ['name'=>'description_ne','label'=>'Description (NE)','type'=>'textarea'],
                ['name'=>'material_type','label'=>'Type','type'=>'select','options'=>['pdf','note','slides','other'],'required'=>true],
                ['name'=>'file','label'=>'Private file','type'=>'file'],
                ['name'=>'external_url','label'=>'External URL','type'=>'text'],
                ['name'=>'resource_category_id','label'=>'Resource category','type'=>'select','options_from'=>'resourceCategories'],
                ['name'=>'access_level','label'=>'Access','type'=>'select','options'=>['free','registered','enrolled','paid'],'required'=>true],
                ['name'=>'price','label'=>'Price (NPR)','type'=>'number'],
                ['name'=>'language','label'=>'Language','type'=>'select','options'=>['en','ne','bilingual']],
                ['name'=>'pages','label'=>'Pages','type'=>'number'],
                ['name'=>'examination_category_id','label'=>'Exam category','type'=>'select','options_from'=>'examCategories'],
                ['name'=>'examination_id','label'=>'Examination','type'=>'select','options_from'=>'examinations'],
                ['name'=>'course_id','label'=>'Linked course (enrolled access)','type'=>'select','options_from'=>'courses'],
                ...$schedule,...$seo],
            'banners'=>[
                ['name'=>'title_en','label'=>'Title (EN)','type'=>'text','required'=>true],
                ['name'=>'title_ne','label'=>'Title (NE)','type'=>'text'],
                ['name'=>'subtitle_en','label'=>'Subtitle (EN)','type'=>'textarea'],
                ['name'=>'subtitle_ne','label'=>'Subtitle (NE)','type'=>'textarea'],
                ['name'=>'image','label'=>'Image','type'=>'file'],
                ['name'=>'image_alt','label'=>'Image alt text','type'=>'text'],
                ['name'=>'link_url','label'=>'Link URL','type'=>'text'],
                ['name'=>'button_label_en','label'=>'Button label (EN)','type'=>'text'],
                ['name'=>'button_label_ne','label'=>'Button label (NE)','type'=>'text'],
                ['name'=>'sort_order','label'=>'Sort order','type'=>'number'],
                ['name'=>'is_active','label'=>'Active','type'=>'checkbox'],
                ['name'=>'status','label'=>'Status','type'=>'select','options'=>['draft','published'],'required'=>true],
                ['name'=>'starts_at','label'=>'Starts at','type'=>'datetime'],
                ['name'=>'ends_at','label'=>'Ends at','type'=>'datetime']],
        };
    }
    private function options(): array {
        return [
            'articleCategories'=>ArticleCategory::orderBy('sort_order')->get(['id','name_en'])->map(fn($c)=>['value'=>$c->id,'label'=>$c->name_en])->values(),
            'resourceCategories'=>ResourceCategory::orderBy('sort_order')->get(['id','name_en'])->map(fn($c)=>['value'=>$c->id,'label'=>$c->name_en])->values(),
            'examCategories'=>ExaminationCategory::where('is_active',true)->orderBy('name_en')->get(['id','name_en'])->map(fn($c)=>['value'=>$c->id,'label'=>$c->name_en])->values(),
            'examinations'=>Examination::where('is_active',true)->orderBy('name_en')->get(['id','name_en'])->map(fn($c)=>['value'=>$c->id,'label'=>$c->name_en])->values(),
            'organizations'=>Organization::orderBy('name')->limit(200)->get(['id','name'])->map(fn($c)=>['value'=>$c->id,'label'=>$c->name])->values(),
            'courses'=>\App\Models\Course::orderBy('title_en')->limit(200)->get(['id','title_en'])->map(fn($c)=>['value'=>$c->id,'label'=>$c->title_en])->values(),
        ];
    }
    private function serialize($m): array {
        $data = $m->toArray(); // file_path/attachment_path are $hidden
        unset($data['file_path'],$data['attachment_path']);
        if (isset($data['tags']) && is_array($data['tags'])) $data['tags'] = implode(', ',$data['tags']);
        $data['author_name'] = $m->author?->name ?? null;
        $data['has_file'] = isset($m->file_path) ? (bool)$m->file_path : (isset($m->attachment_path) ? (bool)$m->attachment_path : false);
        return $data;
    }

    public function index(Request $r, string $type) {
        $spec = $this->spec($type); $this->guardView($r);
        $model = $spec['model'];
        $q = $model::query();
        // Content editors/teachers see own + reviewable; managers/admins see all.
        if (!$r->user()->isCentralAdmin() && !$r->user()->can('content.review')
            && !$r->user()->hasRole('Academic Manager')) {
            $col = $type==='materials' ? 'uploaded_by' : 'author_id';
            $q->where($col,$r->user()->id);
        }
        if ($r->filled('search')) $q->where('title_en','like','%'.$r->search.'%');
        if ($r->filled('status')) $q->where('status',$r->status);
        if ($type==='articles' && $r->filled('article_type')) $q->where('type',$r->article_type);
        $items = $q->latest('id')->paginate(20)->withQueryString();
        $items->getCollection()->transform(fn($m)=>$this->serialize($m->loadMissing('author:id,name')));
        return Inertia::render('Admin/Content/Index',[
            'type'=>$type,'label'=>$spec['label'],'workflow'=>$spec['workflow'],'items'=>$items,
            'filters'=>$r->only(['search','status','article_type']),
            'canCreate'=>$r->user()->can('content.create')||$r->user()->can('content.manage'),
            'canReview'=>$r->user()->can('content.review'),'canPublish'=>$r->user()->can('content.publish'),
        ]);
    }
    public function create(Request $r, string $type) {
        $spec=$this->spec($type);
        abort_unless($r->user()->can('content.create')||$r->user()->can('content.manage')||$r->user()->can('materials.manage'),403);
        return Inertia::render('Admin/Content/Form',[
            'type'=>$type,'label'=>$spec['label'],'item'=>null,'fields'=>$this->fields($type),'options'=>$this->options()]);
    }
    public function edit(Request $r, string $type, int $id) {
        $spec=$this->spec($type); $m=$spec['model']::findOrFail($id);
        abort_unless(app(ContentWorkflowService::class)->canViewAdmin($r->user(),$m)
            || $type==='banners' && $r->user()->can('content.manage'),403);
        return Inertia::render('Admin/Content/Form',[
            'type'=>$type,'label'=>$spec['label'],'item'=>$this->serialize($m),
            'fields'=>$this->fields($type),'options'=>$this->options(),
            'revisions'=>$spec['workflow'] ? $m->revisions()->limit(20)->get()
                ->map(fn($x)=>['id'=>$x->id,'action'=>$x->action,'status_from'=>$x->status_from,
                    'status_to'=>$x->status_to,'comment'=>$x->comment,'created_at'=>$x->created_at?->toIso8601String()])->values() : []]);
    }
    private function validated(Request $r, string $type, $existing=null): array {
        $rules = [
            'title_en'=>'required|string|max:255','title_ne'=>'nullable|string|max:255',
            'slug'=>'nullable|string|max:255',
            'publish_at'=>'nullable|date','expires_at'=>'nullable|date|after:publish_at',
            'meta_title_en'=>'nullable|string|max:255','meta_title_ne'=>'nullable|string|max:255',
            'meta_description_en'=>'nullable|string','meta_description_ne'=>'nullable|string',
            'og_image'=>'nullable|string|max:1024','canonical_url'=>'nullable|string|max:1024',
            'robots'=>'nullable|in:index,follow,noindex,follow,noindex,nofollow',
        ];
        $extra = match($type) {
            'pages'=>['body_en'=>'nullable|string','body_ne'=>'nullable|string','template'=>'nullable|in:default,wide,landing',
                'show_in_footer'=>'boolean','sort_order'=>'nullable|integer|min:0'],
            'articles'=>['type'=>'required|in:blog,current_affairs','excerpt_en'=>'nullable|string','excerpt_ne'=>'nullable|string',
                'body_en'=>'nullable|string','body_ne'=>'nullable|string','cover'=>'nullable|image|max:5120',
                'cover_alt'=>'nullable|string|max:255','article_category_id'=>'nullable|exists:article_categories,id',
                'tags'=>'nullable|string|max:500','examination_category_id'=>'nullable|exists:examination_categories,id',
                'examination_id'=>'nullable|exists:examinations,id','is_featured'=>'boolean','affairs_date'=>'nullable|date'],
            'notices'=>['body_en'=>'nullable|string','body_ne'=>'nullable|string',
                'type'=>'required|in:notice,announcement,result,vacancy,admit_card',
                'audience'=>'required|in:all,students,teachers,institutions,organization',
                'organization_id'=>'nullable|exists:organizations,id',
                'examination_category_id'=>'nullable|exists:examination_categories,id',
                'examination_id'=>'nullable|exists:examinations,id',
                'attachment'=>'nullable|file|max:20480|mimes:pdf,doc,docx,jpg,jpeg,png,zip',
                'is_pinned'=>'boolean','notify_on_publish'=>'boolean'],
            'materials'=>['title_ne'=>'required|string|max:255','description_en'=>'nullable|string','description_ne'=>'nullable|string',
                'material_type'=>'required|in:pdf,note,slides,other',
                'file'=>'nullable|file|max:20480|mimes:pdf,doc,docx,ppt,pptx,txt,zip,jpg,jpeg,png',
                'external_url'=>'nullable|url|max:1024','resource_category_id'=>'nullable|exists:resource_categories,id',
                'access_level'=>'required|in:free,registered,enrolled,paid','price'=>'nullable|numeric|min:0',
                'language'=>'nullable|in:en,ne,bilingual','pages'=>'nullable|integer|min:1',
                'examination_category_id'=>'nullable|exists:examination_categories,id',
                'examination_id'=>'nullable|exists:examinations,id','course_id'=>'nullable|exists:courses,id'],
            'banners'=>['subtitle_en'=>'nullable|string','subtitle_ne'=>'nullable|string',
                'image'=>'nullable|image|max:5120','image_alt'=>'nullable|string|max:255',
                'link_url'=>['nullable','string','max:1024',function($a,$v,$fail){
                    if (!HtmlSanitizer::validUrl($v)) $fail('Link must be an internal path or http(s) URL.');}],
                'button_label_en'=>'nullable|string|max:100','button_label_ne'=>'nullable|string|max:100',
                'sort_order'=>'nullable|integer|min:0','is_active'=>'boolean',
                'status'=>'required|in:draft,published','starts_at'=>'nullable|date','ends_at'=>'nullable|date|after:starts_at'],
        };
        $data = $r->validate([...$rules,...$extra]);
        if ($type==='notices' && $data['audience']==='organization' && empty($data['organization_id'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['organization_id'=>'Select the organization for this audience.']);
        }
        if ($type==='materials' && $data['access_level']==='enrolled' && empty($data['course_id'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['course_id'=>'Enrolled-only materials must be linked to a course.']);
        }
        foreach (['body_en','body_ne'] as $f) if (isset($data[$f])) $data[$f]=HtmlSanitizer::clean($data[$f]);
        if (isset($data['tags'])) $data['tags']=array_values(array_filter(array_map('trim',explode(',',$data['tags']))));
        // Slug: generate + uniqueness.
        if ($type!=='banners') {
            $slug = Str::slug($data['slug'] ?? '') ?: Str::slug($data['title_en']);
            $model = self::TYPES[$type]['model'];
            $base=$slug; $i=2;
            while ($model::where('slug',$slug)->when($existing,fn($q)=>$q->whereKeyNot($existing->id))->exists()) $slug=$base.'-'.$i++;
            $data['slug']=$slug;
        } else unset($data['slug']);
        return $data;
    }
    public function store(Request $r, string $type) {
        $spec=$this->spec($type);
        abort_unless($r->user()->can('content.create')||$r->user()->can('content.manage')||$r->user()->can('materials.manage'),403);
        $data=$this->validated($r,$type);
        $this->handleUploads($r,$type,$data,null);
        if ($type==='materials') {
            $data['uploaded_by']=$r->user()->id;
            $data['access']=in_array($data['access_level'],['free','enrolled','paid'],true)?$data['access_level']:'free';
            $data['status']='draft';
        } elseif ($type==='banners') { $data['author_id']=$r->user()->id; }
        else { $data['author_id']=$r->user()->id; $data['status']='draft'; }
        $m=$spec['model']::create($data);
        if ($spec['workflow']) app(ContentWorkflowService::class)->record($m,'created',$r->user());
        return redirect()->route('admin.content.index',$type)->with('success',$spec['label'].' item created as draft.');
    }
    public function update(Request $r, string $type, int $id) {
        $spec=$this->spec($type); $m=$spec['model']::findOrFail($id);
        abort_unless(app(ContentWorkflowService::class)->canEdit($r->user(),$m)
            || $type==='banners' && $r->user()->can('content.manage'),403);
        $oldSlug=$m->slug ?? null;
        $data=$this->validated($r,$type,$m);
        $this->handleUploads($r,$type,$data,$m);
        if ($type==='materials') $data['access']=in_array($data['access_level'],['free','enrolled','paid'],true)?$data['access_level']:'free';
        if ($type!=='banners') unset($data['status']);
        $m->update($data);
        if ($oldSlug && ($m->slug ?? null) && $oldSlug!==$m->slug) {
            ContentRedirect::updateOrCreate(
                ['content_type'=>$m->contentTypeKey(),'old_slug'=>$oldSlug],['new_slug'=>$m->slug]);
        }
        if ($spec['workflow']) app(ContentWorkflowService::class)->record($m,'edited',$r->user());
        return redirect()->route('admin.content.index',$type)->with('success','Saved.');
    }
    private function handleUploads(Request $r, string $type, array &$data, $existing): void {
        if ($type==='articles' && $r->hasFile('cover')) {
            if ($existing?->cover_image) Storage::disk('public')->delete($existing->cover_image);
            $data['cover_image']=$r->file('cover')->store('articles','public');
        }
        unset($data['cover']);
        if ($type==='banners' && $r->hasFile('image')) {
            if ($existing?->image_path) Storage::disk('public')->delete($existing->image_path);
            $data['image_path']=$r->file('image')->store('banners','public');
        }
        unset($data['image']);
        if ($type==='notices' && $r->hasFile('attachment')) {
            if ($existing?->attachment_path) Storage::disk('private')->delete($existing->attachment_path);
            $data['attachment_path']=$r->file('attachment')->store('notices','private');
            $data['attachment_name']=$r->file('attachment')->getClientOriginalName();
        }
        unset($data['attachment']);
        if ($type==='materials' && $r->hasFile('file')) {
            if ($existing?->file_path) Storage::disk('private')->delete($existing->file_path);
            $f=$r->file('file');
            $data['file_path']=$f->store('materials','private');
            $data['file_size']=$f->getSize(); $data['mime_type']=$f->getMimeType();
        }
        unset($data['file']);
    }
    public function destroy(Request $r, string $type, int $id) {
        $spec=$this->spec($type); $m=$spec['model']::findOrFail($id);
        abort_unless(app(ContentWorkflowService::class)->canEdit($r->user(),$m)
            || $type==='banners' && $r->user()->can('content.manage'),403);
        $m->delete();
        return back()->with('success','Deleted.');
    }
    public function transition(Request $r, string $type, int $id) {
        $spec=$this->spec($type); abort_unless($spec['workflow'],404);
        $m=$spec['model']::findOrFail($id);
        $data=$r->validate(['action'=>'required|string','comment'=>'nullable|string|max:2000']);
        app(ContentWorkflowService::class)->transition($r->user(),$m,$data['action'],$data['comment'] ?? null);
        return back()->with('success','Content '.str_replace('_',' ',$data['action']).' done — status: '.$m->fresh()->status.'.');
    }
    public function preview(Request $r, string $type, int $id) {
        $spec=$this->spec($type); $m=$spec['model']::findOrFail($id);
        abort_unless(app(ContentWorkflowService::class)->canViewAdmin($r->user(),$m),403);
        return Inertia::render('Admin/Content/Preview',[
            'type'=>$type,'label'=>$spec['label'],'item'=>$this->serialize($m)]);
    }
}
