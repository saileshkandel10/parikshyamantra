<?php

namespace App\Models;

use App\Models\Concerns\DirectoryRecord;
use Database\Factories\SyllabusItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SyllabusItem extends Model
{
    /** @use HasFactory<SyllabusItemFactory> */
    use DirectoryRecord, HasFactory, SoftDeletes;

    protected $fillable = ['syllabus_version_id','subject_id','topic_id','subtopic_id','parent_id','title_en','title_ne','description_en','description_ne','marks','sort_order','is_active','created_by','updated_by'];

    protected function casts(): array
    {
        return ['is_active'=>'boolean','sort_order'=>'integer','marks'=>'decimal:2'];
    }

    public function syllabusVersion(): BelongsTo { return $this->belongsTo(SyllabusVersion::class); }
    public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
    public function topic(): BelongsTo { return $this->belongsTo(Topic::class); }
    public function subtopic(): BelongsTo { return $this->belongsTo(Subtopic::class); }
    public function parent(): BelongsTo { return $this->belongsTo(self::class, 'parent_id'); }
    public function children(): HasMany { return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('title_en'); }
}
