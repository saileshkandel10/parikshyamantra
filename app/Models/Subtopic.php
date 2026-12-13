<?php

namespace App\Models;

use App\Models\Concerns\DirectoryRecord;
use Database\Factories\SubtopicFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Subtopic extends Model
{
    /** @use HasFactory<SubtopicFactory> */
    use DirectoryRecord, HasFactory, SoftDeletes;

    protected $fillable = ['topic_id','name_en','name_ne','slug','description_en','description_ne','sort_order','is_active','created_by','updated_by'];

    protected function casts(): array
    {
        return ['is_active'=>'boolean','sort_order'=>'integer'];
    }

    public function topic(): BelongsTo { return $this->belongsTo(Topic::class); }
    public function syllabusItems(): HasMany { return $this->hasMany(SyllabusItem::class); }
}
