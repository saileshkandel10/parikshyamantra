<?php

namespace App\Models;

use App\Models\Concerns\DirectoryRecord;
use Database\Factories\SubjectFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Subject extends Model
{
    /** @use HasFactory<SubjectFactory> */
    use DirectoryRecord, HasFactory, SoftDeletes;

    protected $fillable = ['name_en','name_ne','slug','code','description_en','description_ne','sort_order','is_active','created_by','updated_by'];

    protected function casts(): array
    {
        return ['is_active'=>'boolean','sort_order'=>'integer'];
    }

    public function topics(): HasMany { return $this->hasMany(Topic::class)->orderBy('sort_order')->orderBy('name_en'); }
    public function syllabusVersions(): BelongsToMany
    {
        return $this->belongsToMany(SyllabusVersion::class, 'syllabus_version_subject')
            ->withPivot(['full_marks','pass_marks','weightage','sort_order'])->withTimestamps();
    }
    public function references(): MorphMany { return $this->morphMany(ExaminationReference::class, 'referenceable')->orderBy('sort_order'); }
    public function syllabusItems(): HasMany { return $this->hasMany(SyllabusItem::class); }
}
