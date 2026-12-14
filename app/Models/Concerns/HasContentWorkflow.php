<?php
namespace App\Models\Concerns;
use App\Models\ContentRevision;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Shared Phase 10 content workflow: statuses, scheduling, revisions. */
trait HasContentWorkflow {
    public static function contentStatuses(): array {
        return ['draft','submitted','under_review','approved','published','rejected','correction','archived'];
    }
    /** Column holding the author (StudyMaterial uses uploaded_by). */
    public function contentAuthorColumn(): string { return 'author_id'; }
    public function contentAuthorId(): ?int { return $this->{$this->contentAuthorColumn()} ? (int)$this->{$this->contentAuthorColumn()} : null; }
    public function author(): BelongsTo { return $this->belongsTo(User::class, $this->contentAuthorColumn()); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewer_id'); }
    public function contentTypeKey(): string { return class_basename(static::class); }
    public function revisions() {
        return ContentRevision::where('content_type', $this->contentTypeKey())
            ->where('content_id', $this->getKey())->latest('id');
    }
    /** Public = published AND publish_at due AND not expired. */
    public function scopePubliclyVisible(Builder $q): Builder {
        return $q->where('status','published')
            ->where(fn($x)=>$x->whereNull('publish_at')->orWhere('publish_at','<=',now()))
            ->where(fn($x)=>$x->whereNull('expires_at')->orWhere('expires_at','>',now()));
    }
    public function isPubliclyVisible(): bool {
        return $this->status==='published'
            && (!$this->publish_at || $this->publish_at->lte(now()))
            && (!$this->expires_at || $this->expires_at->gt(now()));
    }
    public function seoArray(string $fallbackTitle='', ?string $fallbackDesc=null, ?string $url=null): array {
        return [
            'title'=>$this->meta_title_en ?: $fallbackTitle,
            'title_ne'=>$this->meta_title_ne ?? null,
            'description'=>$this->meta_description_en ?: $fallbackDesc,
            'description_ne'=>$this->meta_description_ne ?? null,
            'og_image'=>$this->og_image ?? null,
            'canonical'=>$this->canonical_url ?: $url,
            'robots'=>$this->robots ?: 'index,follow',
        ];
    }
}
