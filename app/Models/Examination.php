<?php

namespace App\Models;

use App\Models\Concerns\DirectoryRecord;
use Database\Factories\ExaminationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Examination extends Model
{
    /** @use HasFactory<ExaminationFactory> */
    use DirectoryRecord, HasFactory, SoftDeletes;

    public const MODES = ['online','offline','both'];
    protected $fillable = ['examination_category_id','exam_organization_id','name_en','name_ne','slug','code','description_en','description_ne','mode','sort_order','is_active','created_by','updated_by'];

    protected function casts(): array
    {
        return ['is_active'=>'boolean','sort_order'=>'integer'];
    }

    public function category(): BelongsTo { return $this->belongsTo(ExaminationCategory::class, 'examination_category_id'); }
    public function examOrganization(): BelongsTo { return $this->belongsTo(ExamOrganization::class, 'exam_organization_id'); }
    public function levels(): HasMany { return $this->hasMany(ExamLevel::class)->orderBy('sort_order')->orderBy('name_en'); }
    public function syllabusVersions(): HasMany { return $this->hasMany(SyllabusVersion::class)->orderByDesc('is_current')->orderBy('sort_order'); }
    public function references(): MorphMany { return $this->morphMany(ExaminationReference::class, 'referenceable')->orderBy('sort_order'); }
    public function tests(): HasMany { return $this->hasMany(ExamTest::class); }
    public function courses(): HasMany { return $this->hasMany(Course::class); }
    public function materials(): HasMany { return $this->hasMany(StudyMaterial::class); }
}
