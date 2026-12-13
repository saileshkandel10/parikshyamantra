<?php

namespace App\Models;

use App\Models\Concerns\DirectoryRecord;
use Database\Factories\TopicFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Topic extends Model
{
    /** @use HasFactory<TopicFactory> */
    use DirectoryRecord, HasFactory, SoftDeletes;

    protected $fillable = ['subject_id','name_en','name_ne','slug','description_en','description_ne','sort_order','is_active','created_by','updated_by'];

    protected function casts(): array
    {
        return ['is_active'=>'boolean','sort_order'=>'integer'];
    }

    public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
    public function subtopics(): HasMany { return $this->hasMany(Subtopic::class)->orderBy('sort_order')->orderBy('name_en'); }
    public function syllabusItems(): HasMany { return $this->hasMany(SyllabusItem::class); }
}
