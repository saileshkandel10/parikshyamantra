<?php
namespace App\Domain\Content;
use App\Domain\Communication\NotificationDispatcher;
use App\Models\Article;
use App\Models\Notice;
use App\Models\User;
use App\Notifications\ContentNotification;
use Illuminate\Database\Eloquent\Builder;

/** Resolves notice/article audiences and dispatches via preferences. */
class NoticeDispatcher {
    public function audienceQuery(Notice $n): Builder {
        $q = User::query()->where('status','active');
        return match($n->audience) {
            'students' => $q->role('Student'),
            'teachers' => $q->role(['Internal Teacher','External Teacher','Assistant Teacher','Guest Teacher']),
            'institutions' => $q->role(['Institution Owner','Institution Admin','Institution Staff']),
            'organization' => $q->whereHas('organizations', fn($o)=>$o->where('organizations.id',$n->organization_id)
                ->where('organization_user.status','active')),
            default => $q, // all
        };
    }
    public function dispatch(Notice $n): int {
        $count = 0; $d = app(NotificationDispatcher::class);
        $this->audienceQuery($n)->chunkById(200, function($users) use ($n,$d,&$count) {
            foreach ($users as $u) {
                $d->send($u, 'notices', new ContentNotification($n->title_en, \Illuminate\Support\Str::limit(strip_tags((string)$n->body_en),160), '/notices/'.$n->slug, 'notices'));
                $count++;
            }
        });
        return $count;
    }
    public function dispatchArticle(Article $a): int {
        $count = 0; $d = app(NotificationDispatcher::class);
        $url = ($a->type==='current_affairs' ? '/current-affairs/' : '/blog/').$a->slug;
        User::where('status','active')->role('Student')->chunkById(200, function($users) use ($a,$d,$url,&$count) {
            foreach ($users as $u) {
                $d->send($u, 'notices', new ContentNotification($a->title_en, \Illuminate\Support\Str::limit(strip_tags((string)($a->excerpt_en ?: $a->body_en)),160), $url, 'notices'));
                $count++;
            }
        });
        return $count;
    }
    /** Can this user (or guest) see the notice detail? Org isolation enforced. */
    public static function visibleTo(Notice $n, ?User $u): bool {
        if (!$n->isPubliclyVisible()) {
            return $u && ($u->isCentralAdmin() || $u->can('content.review') || $n->contentAuthorId()===$u->id);
        }
        return match($n->audience) {
            'all' => true,
            'students' => $u && $u->hasRole('Student'),
            'teachers' => $u && $u->hasAnyRole(['Internal Teacher','External Teacher','Assistant Teacher','Guest Teacher']),
            'institutions' => $u && $u->hasAnyRole(['Institution Owner','Institution Admin','Institution Staff']),
            'organization' => $u && ($u->isCentralAdmin() || $u->activeOrganizations()->where('organizations.id',$n->organization_id)->exists()),
            default => false,
        };
    }
}
