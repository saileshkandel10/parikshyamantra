<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class TeacherProfile extends Model
{
    public const TYPE_INTERNAL = 'internal';
    public const TYPE_EXTERNAL = 'external';
    public const TYPE_GUEST = 'guest';
    public const TYPE_ASSISTANT = 'assistant';
    public const TYPE_ACADEMIC_REVIEWER = 'academic_reviewer';

    /** Types a user may apply for (academic reviewer is admin-appointed). */
    public const APPLICABLE_TYPES = [self::TYPE_INTERNAL, self::TYPE_EXTERNAL, self::TYPE_GUEST, self::TYPE_ASSISTANT];
    public const ALL_TYPES = [self::TYPE_INTERNAL, self::TYPE_EXTERNAL, self::TYPE_GUEST, self::TYPE_ASSISTANT, self::TYPE_ACADEMIC_REVIEWER];

    protected $guarded = []; protected $fillable=['user_id','type','headline','bio','qualification','experience_years','subjects','is_verified','verified_at','created_at','updated_at','teacher_type','slug','headline_en','headline_ne','bio_en','bio_ne','intro_video_url','social_links','is_public','verification_status','verified_by'];

    protected function casts(): array
    {
        return [
            'is_verified' => 'boolean',
            'is_public' => 'boolean',
            'verified_at' => 'datetime',
            'experience_years' => 'integer',
            'social_links' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (TeacherProfile $p) {
            $p->teacher_type ??= $p->type ?? self::TYPE_EXTERNAL;
            $p->type ??= $p->teacher_type;
            if (!$p->slug && $p->user_id) {
                $name = User::whereKey($p->user_id)->value('name') ?? 'teacher';
                $p->slug = Str::slug($name).'-'.$p->user_id;
            }
        });
        static::saving(function (TeacherProfile $p) {
            // Keep Phase 2 columns in sync with Phase 7 columns.
            if ($p->isDirty('teacher_type')) $p->type = $p->teacher_type;
            if ($p->isDirty('headline_en')) $p->headline = $p->headline_en;
            if ($p->isDirty('bio_en')) $p->bio = $p->bio_en;
            if ($p->isDirty('verification_status')) {
                $p->is_verified = $p->verification_status === 'verified';
            }
        });
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function verifier(): BelongsTo { return $this->belongsTo(User::class, 'verified_by'); }
    public function specializations(): HasMany { return $this->hasMany(TeacherSpecialization::class); }

    public function isVerified(): bool
    {
        return $this->verification_status === 'verified' || (bool) $this->is_verified;
    }

    public function embedUrl(): ?string
    {
        return CourseLesson::embedUrlFor($this->intro_video_url);
    }
}
