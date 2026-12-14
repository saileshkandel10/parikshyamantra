<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Question extends Model
{
    use SoftDeletes;

    public const TYPES = ['single_choice', 'multiple_select', 'true_false', 'matching', 'numerical'];

    public const STATUSES = ['draft', 'submitted', 'under_review', 'approved', 'published', 'rejected', 'correction_requested'];

    public const DIFFICULTIES = ['easy', 'medium', 'hard', 'expert'];

    protected $fillable = [
        'uuid', 'code', 'type', 'status', 'difficulty', 'marks', 'negative_marks',
        'subject_id', 'topic_id', 'subtopic_id', 'syllabus_item_id', 'examination_id',
        'examination_category_id', 'passage_id', 'created_by', 'organization_id',
        'visibility', 'language_mode', 'numeric_answer', 'numeric_tolerance',
        'numeric_unit_en', 'numeric_unit_ne', 'source_title', 'source_url',
        'source_year_bs', 'source_year_ad', 'examination_reference_id',
        'duplicate_hash', 'source', 'ai_review_required', 'current_version', 'published_version_id',
        'submitted_at', 'approved_at', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'marks' => 'decimal:2',
            'negative_marks' => 'decimal:2',
            'numeric_answer' => 'decimal:6',
            'numeric_tolerance' => 'decimal:6',
            'current_version' => 'integer',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'published_at' => 'datetime',
            'ai_review_required' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Question $question) {
            $question->uuid ??= (string) Str::uuid();
        });
    }

    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function organization(): BelongsTo { return $this->belongsTo(Organization::class); }
    public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
    public function topic(): BelongsTo { return $this->belongsTo(Topic::class); }
    public function subtopic(): BelongsTo { return $this->belongsTo(Subtopic::class); }
    public function syllabusItem(): BelongsTo { return $this->belongsTo(SyllabusItem::class); }
    public function examination(): BelongsTo { return $this->belongsTo(Examination::class); }
    public function category(): BelongsTo { return $this->belongsTo(ExaminationCategory::class, 'examination_category_id'); }
    public function passage(): BelongsTo { return $this->belongsTo(QuestionPassage::class, 'passage_id'); }
    public function reference(): BelongsTo { return $this->belongsTo(ExaminationReference::class, 'examination_reference_id'); }
    public function translations(): HasMany { return $this->hasMany(QuestionTranslation::class); }
    public function options(): HasMany { return $this->hasMany(QuestionOption::class)->orderBy('sort_order'); }
    public function matchPairs(): HasMany { return $this->hasMany(QuestionMatchPair::class)->orderBy('sort_order'); }
    public function images(): HasMany { return $this->hasMany(QuestionImage::class)->orderBy('sort_order'); }
    public function tags(): BelongsToMany { return $this->belongsToMany(Tag::class, 'question_tag'); }
    public function versions(): HasMany { return $this->hasMany(QuestionVersion::class)->orderByDesc('version_number'); }
    public function publishedVersion(): BelongsTo { return $this->belongsTo(QuestionVersion::class, 'published_version_id'); }
    public function reviews(): HasMany { return $this->hasMany(QuestionReview::class)->latest(); }
    public function reviewComments(): HasMany { return $this->hasMany(QuestionReviewComment::class)->oldest(); }

    public function stem(string $locale): ?string
    {
        return $this->translations->firstWhere('locale', $locale)?->stem;
    }

    public function hasUnpublishedChanges(): bool
    {
        return $this->published_version_id !== null
            && $this->publishedVersion !== null
            && $this->publishedVersion->version_number < $this->current_version;
    }

    /** Questions visible to a user in list scope (policy view() is the per-record gate). */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isCentralAdmin() || $user->can('questions.view')) {
            return $query;
        }

        $orgIds = $user->activeOrganizations()->pluck('organizations.id');

        return $query->where(function (Builder $q) use ($user, $orgIds) {
            $q->where('created_by', $user->id)
                ->orWhereHas('reviews', fn (Builder $r) => $r->where('reviewer_id', $user->id))
                ->orWhere(fn (Builder $o) => $o->where('visibility', 'organization')->whereIn('organization_id', $orgIds));
        });
    }
}
