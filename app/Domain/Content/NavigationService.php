<?php
namespace App\Domain\Content;
use App\Models\NavigationMenu;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/** DB-driven menus with a safe fallback when tables/rows are absent. */
class NavigationService {
    public static function fallback(): array {
        $item = fn($label,$url,$vis='all')=>['label_en'=>$label,'label_ne'=>null,'url'=>$url,'icon'=>null,'target'=>'_self','visibility'=>$vis,'children'=>[]];
        return [
            'header'=>[$item('Home','/'),$item('Examinations','/examinations'),$item('Packages','/packages'),
                $item('Blog','/blog'),$item('Current Affairs','/current-affairs'),$item('Notices','/notices'),$item('Resources','/resources')],
            'footer'=>[$item('About','/page/about'),$item('Contact','/page/contact'),$item('Privacy','/page/privacy'),
                $item('Terms','/page/terms'),$item('FAQ','/page/faq')],
            'mobile'=>[$item('Home','/'),$item('Examinations','/examinations'),$item('Blog','/blog'),
                $item('Notices','/notices'),$item('Resources','/resources')],
        ];
    }
    public function forUser(?User $user): array {
        try {
            if (!Schema::hasTable('navigation_menus')) return $this->filter(self::fallback(), $user);
            $menus = NavigationMenu::with(['items'=>fn($q)=>$q->where('is_active',true)->with('page:id,slug,status')])->get();
            if ($menus->isEmpty()) return $this->filter(self::fallback(), $user);
            $out = ['header'=>[],'footer'=>[],'mobile'=>[]];
            foreach ($menus as $menu) {
                $roots = $menu->items->whereNull('parent_id')->sortBy('sort_order');
                $out[$menu->location] = $roots->map(fn($i)=>$this->serialize($i,$menu->items))->values()->all();
            }
            foreach ($out as $k=>$v) if (empty($v)) $out[$k] = self::fallback()[$k] ?? [];
            return $this->filter($out, $user);
        } catch (\Throwable) {
            return $this->filter(self::fallback(), $user);
        }
    }
    private function serialize($i, $all): array {
        $url = $i->page_id && $i->page ? '/page/'.$i->page->slug : $i->url;
        return ['id'=>$i->id,'label_en'=>$i->label_en,'label_ne'=>$i->label_ne,'url'=>$url,
            'icon'=>$i->icon,'target'=>$i->target ?: '_self','visibility'=>$i->visibility ?: 'all',
            'children'=>$all->where('parent_id',$i->id)->sortBy('sort_order')
                ->map(fn($c)=>$this->serialize($c,$all))->values()->all()];
    }
    private function filter(array $menus, ?User $user): array {
        $keep = function(array $items) use (&$keep,$user) {
            return collect($items)->filter(function($i) use ($user) {
                return match($i['visibility'] ?? 'all') {
                    'guest' => $user === null,
                    'auth' => $user !== null,
                    default => true,
                };
            })->map(fn($i)=>[...$i,'children'=>$keep($i['children'] ?? [])])->values()->all();
        };
        return array_map($keep, $menus);
    }
}
