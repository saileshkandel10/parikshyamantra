<?php

namespace App\Models;

use App\Models\Concerns\DirectoryRecord;
use Database\Factories\SyllabusVersionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SyllabusVersion extends Model
{
    /** @use HasFactory<SyllabusVersionFactory> */
    use DirectoryRecord, HasFactory, SoftDeletes;

    public const STATUSES = ['draft','published','archived'];
    protected $fillable = ['examination_id','exam_level_id','title_en','title_ne','version_label','effective_from_bs','effective_from_ad','status','is_current','published_at','description_en','description_ne','sort_order','is_active','created_by','updated_by'];

    protected function casts(): array
    {
        return ['is_active'=>'boolean','is_current'=>'boolean','sort_order'=>'integer','effective_from_ad'=>'date','published_at'=>'datetime'];
    }

    public function examination(): BelongsTo { return $this->belongsTo(Examination::class); }
    public function examLevel(): BelongsTo { return $this->belongsTo(ExamLevel::class, 'exam_level_id'); }
    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'syllabus_version_subject')
            ->withPivot(['full_marks','pass_marks','weightage','sort_order'])
            ->withTimestamps()
            ->orderBy('syllabus_version_subject.sort_order')
            ->orderBy('subjects.name_en');
    }
    public function items(): HasMany { return $this->hasMany(SyllabusItem::class)->orderBy('sort_order')->orderBy('title_en'); }
    public function references(): MorphMany { return $this->morphMany(ExaminationReference::class, 'referenceable')->orderBy('sort_order'); }
    public function isPublished(): bool { return $this->status === 'published'; }
}
