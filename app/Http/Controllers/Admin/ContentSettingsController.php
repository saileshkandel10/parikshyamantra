<?php
namespace App\Http\Controllers\Admin;
use App\Domain\Communication\MailLogger;
use App\Domain\Communication\NotificationDispatcher;
use App\Domain\Communication\Sms\SmsManager;
use App\Domain\Content\HtmlSanitizer;
use App\Http\Controllers\Controller;
use App\Jobs\SendBroadcastJob;
use App\Mail\BrandedMail;
use App\Models\ArticleCategory;
use App\Models\CmsPage;
use App\Models\EmailLog;
use App\Models\NavigationMenu;
use App\Models\NavigationMenuItem;
use App\Models\NotificationBroadcast;
use App\Models\Organization;
use App\Models\ResourceCategory;
use App\Models\SmsLog;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

/** Menus builder, content categories, communication settings + broadcast. */
class ContentSettingsController extends Controller {
    private function guard(Request $r, string $perm='content.manage'): void {
        abort_unless($r->user()->can($perm) || $r->user()->can('communication.manage'),403);
    }
    // ---------- Menus ----------
    public function menus(Request $r) {
        $this->guard($r);
        foreach (['header'=>'Header','footer'=>'Footer','mobile'=>'Mobile'] as $loc=>$name)
            NavigationMenu::firstOrCreate(['location'=>$loc],['name'=>$name]);
        $menus = NavigationMenu::with(['items'=>fn($q)=>$q->orderBy('sort_order')])->get()
            ->map(fn($m)=>['id'=>$m->id,'location'=>$m->location,'name'=>$m->name,
                'items'=>$m->items->map(fn($i)=>$i->only(['id','parent_id','label_en','label_ne','url','page_id','icon','sort_order','is_active','target','visibility']))->values()])->values();
        return Inertia::render('Admin/Content/Menus',[
            'menus'=>$menus,
            'pages'=>CmsPage::orderBy('title_en')->get(['id','title_en','slug']),
        ]);
    }
    private function validatedItem(Request $r): array {
        $data=$r->validate([
            'navigation_menu_id'=>'required|exists:navigation_menus,id',
            'parent_id'=>'nullable|exists:navigation_menu_items,id',
            'label_en'=>'required|string|max:120','label_ne'=>'nullable|string|max:120',
            'url'=>['nullable','string','max:1024',function($a,$v,$fail){
                if (!HtmlSanitizer::validUrl($v)) $fail('URL must be an internal path or http(s) URL.');}],
            'page_id'=>'nullable|exists:cms_pages,id','icon'=>'nullable|string|max:60',
            'sort_order'=>'nullable|integer|min:0','is_active'=>'boolean',
            'target'=>'nullable|in:_self,_blank','visibility'=>'nullable|in:all,guest,auth',
        ]);
        if (empty($data['url']) && empty($data['page_id']))
            throw \Illuminate\Validation\ValidationException::withMessages(['url'=>'Provide a URL or choose a page.']);
        return $data;
    }
    public function storeMenuItem(Request $r) {
        $this->guard($r); $data=$this->validatedItem($r);
        $data['sort_order'] ??= (NavigationMenuItem::where('navigation_menu_id',$data['navigation_menu_id'])->max('sort_order') ?? 0)+1;
        NavigationMenuItem::create($data);
        return back()->with('success','Menu item added.');
    }
    public function updateMenuItem(Request $r, NavigationMenuItem $item) {
        $this->guard($r); $item->update($this->validatedItem($r));
        return back()->with('success','Menu item saved.');
    }
    public function destroyMenuItem(Request $r, NavigationMenuItem $item) {
        $this->guard($r); $item->delete();
        return back()->with('success','Menu item deleted.');
    }
    public function moveMenuItem(Request $r, NavigationMenuItem $item) {
        $this->guard($r);
        $dir=$r->validate(['direction'=>'required|in:up,down'])['direction'];
        $siblings=NavigationMenuItem::where('navigation_menu_id',$item->navigation_menu_id)
            ->where('parent_id',$item->parent_id)->orderBy('sort_order')->orderBy('id')->get();
        $idx=$siblings->search(fn($x)=>$x->id===$item->id);
        $swap=$dir==='up' ? $siblings[$idx-1] ?? null : $siblings[$idx+1] ?? null;
        if ($swap) {
            [$a,$b]=[$item->sort_order,$swap->sort_order];
            if ($a===$b) { $a=$idx+1; $b=$dir==='up'?$idx:$idx+2; }
            $item->update(['sort_order'=>$b]); $swap->update(['sort_order'=>$a]);
        }
        return back()->with('success','Menu reordered.');
    }
    // ---------- Categories ----------
    public function categories(Request $r) {
        $this->guard($r);
        return Inertia::render('Admin/Content/Categories',[
            'articleCategories'=>ArticleCategory::orderBy('sort_order')->get(),
            'resourceCategories'=>ResourceCategory::orderBy('sort_order')->get(),
        ]);
    }
    public function storeCategory(Request $r, string $kind) {
        $this->guard($r); abort_unless(in_array($kind,['article','resource'],true),404);
        $data=$r->validate(['name_en'=>'required|string|max:160','name_ne'=>'nullable|string|max:160',
            'parent_id'=>'nullable|integer','sort_order'=>'nullable|integer|min:0','is_active'=>'boolean',
            'description_en'=>'nullable|string','description_ne'=>'nullable|string']);
        $model=$kind==='article'?ArticleCategory::class:ResourceCategory::class;
        $slug=Str::slug($data['name_en']); $base=$slug; $i=2;
        while ($model::where('slug',$slug)->exists()) $slug=$base.'-'.$i++;
        if ($kind==='article') unset($data['parent_id']);
        $model::create([...$data,'slug'=>$slug]);
        return back()->with('success','Category added.');
    }
    public function updateCategory(Request $r, string $kind, int $id) {
        $this->guard($r); abort_unless(in_array($kind,['article','resource'],true),404);
        $model=$kind==='article'?ArticleCategory::class:ResourceCategory::class;
        $cat=$model::findOrFail($id);
        $data=$r->validate(['name_en'=>'required|string|max:160','name_ne'=>'nullable|string|max:160',
            'parent_id'=>'nullable|integer','sort_order'=>'nullable|integer|min:0','is_active'=>'boolean',
            'description_en'=>'nullable|string','description_ne'=>'nullable|string']);
        if ($kind==='article') unset($data['parent_id']);
        if (($data['parent_id'] ?? null)===$id) abort(422,'A category cannot be its own parent.');
        $cat->update($data);
        return back()->with('success','Category saved.');
    }
    public function destroyCategory(Request $r, string $kind, int $id) {
        $this->guard($r); abort_unless(in_array($kind,['article','resource'],true),404);
        $model=$kind==='article'?ArticleCategory::class:ResourceCategory::class;
        $model::findOrFail($id)->delete();
        return back()->with('success','Category deleted.');
    }
    // ---------- Communication ----------
    public function communication(Request $r) {
        abort_unless($r->user()->can('communication.manage'),403);
        return Inertia::render('Admin/Communication',[
            'mail'=>['driver'=>config('mail.default'),
                'from_address'=>config('mail.from.address'),'from_name'=>config('mail.from.name'),
                'host'=>config('mail.mailers.smtp.host'),'configured'=>config('mail.default')!=='log'],
            'sms'=>app(SmsManager::class)->status(),
            'emailLogs'=>EmailLog::latest('id')->limit(20)->get(),
            'smsLogs'=>SmsLog::latest('id')->limit(20)->get(),
            'broadcasts'=>NotificationBroadcast::with('sender:id,name')->latest('id')->limit(20)->get(),
            'roles'=>\Spatie\Permission\Models\Role::orderBy('name')->pluck('name'),
            'organizations'=>Organization::orderBy('name')->limit(200)->get(['id','name']),
            'myPhoneVerified'=>$r->user()->phone_verified_at!==null,'myPhone'=>$r->user()->phone,
        ]);
    }
    public function testEmail(Request $r) {
        abort_unless($r->user()->can('communication.manage'),403);
        $ok=app(MailLogger::class)->send($r->user()->email,
            new BrandedMail('test','ParikshyaMantra test email','Test email',
                'This is a test email from ParikshyaMantra communication settings.',url('/admin'),'Open admin',$r->user()->name));
        return back()->with($ok?'success':'error',$ok?'Test email queued to '.$r->user()->email.'.':'Test email failed — check email logs.');
    }
    public function testSms(Request $r) {
        abort_unless($r->user()->can('communication.manage'),403);
        abort_unless($r->user()->phone && $r->user()->phone_verified_at,422,'Verify your own mobile number first.');
        $res=app(SmsManager::class)->send($r->user()->phone,'ParikshyaMantra test SMS. Your SMS gateway is working.');
        return back()->with($res['ok']?'success':'error',
            $res['ok']?'Test SMS sent via '.$res['provider'].'.':'Test SMS failed via '.$res['provider'].'.');
    }
    public function broadcast(Request $r) {
        abort_unless($r->user()->can('communication.manage'),403);
        $data=$r->validate([
            'segment_type'=>'required|in:all,role,organization','segment_value'=>'nullable|string|max:160',
            'category'=>'required|in:exams,results,courses,orders,notices,subscription,system',
            'title'=>'required|string|max:200','message'=>'required|string|max:2000',
            'url'=>['nullable','string','max:1024',function($a,$v,$fail){
                if (!HtmlSanitizer::validUrl($v)) $fail('URL must be an internal path or http(s) URL.');}],
            'channels'=>'required|array|min:1','channels.*'=>'in:in_app,email,sms',
        ]);
        if ($data['segment_type']!=='all' && empty($data['segment_value']))
            throw \Illuminate\Validation\ValidationException::withMessages(['segment_value'=>'Choose the segment value.']);
        $b=NotificationBroadcast::create([...$data,'sent_by'=>$r->user()->id,'status'=>'queued']);
        app(AuditLogger::class)->log('communication.broadcast',$r->user(),$b,null,
            ['segment'=>$data['segment_type'],'value'=>$data['segment_value'] ?? null,'channels'=>$data['channels']]);
        SendBroadcastJob::dispatch($b->id);
        return back()->with('success','Broadcast queued.');
    }
}
