<?php
namespace App\Http\Controllers\Public;
use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\HomepageBanner;
use App\Models\Notice;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
class HomeController extends Controller {
    public function __invoke(): Response {
        if (!\Illuminate\Support\Facades\Schema::hasTable('homepage_banners')) {
            return Inertia::render('Public/Home',['banners'=>[],'latestArticles'=>[],'latestNotices'=>[],
                'seo'=>['title'=>'ParikshyaMantra','description'=>null,'canonical'=>url('/'),'robots'=>'index,follow','og_image'=>null]]);
        }
        $banners = HomepageBanner::activeNow()->get()->map(fn($b)=>[
            'id'=>$b->id,'title_en'=>$b->title_en,'title_ne'=>$b->title_ne,
            'subtitle_en'=>$b->subtitle_en,'subtitle_ne'=>$b->subtitle_ne,
            'image_url'=>$b->image_path ? Storage::disk('public')->url($b->image_path) : null,
            'image_alt'=>$b->image_alt,'link_url'=>$b->link_url,
            'button_label_en'=>$b->button_label_en,'button_label_ne'=>$b->button_label_ne,
        ])->values();
        return Inertia::render('Public/Home',[
            'banners'=>$banners,
            'latestArticles'=>Article::publiclyVisible()->where('type','blog')->latest('published_at')->limit(3)
                ->get(['id','slug','title_en','title_ne','excerpt_en','published_at']),
            'latestNotices'=>Notice::publiclyVisible()->where('audience','all')
                ->orderByDesc('is_pinned')->latest('published_at')->limit(3)
                ->get(['id','slug','title_en','title_ne','type','published_at']),
            'seo'=>['title'=>'ParikshyaMantra — Online Examinations & Learning for Nepal',
                'description'=>'Prepare for Loksewa, banking, teaching, health, entrance and professional examinations in Nepal with verified teachers and institutions.',
                'canonical'=>url('/'),'robots'=>'index,follow','og_image'=>null],
        ]);
    }
}
