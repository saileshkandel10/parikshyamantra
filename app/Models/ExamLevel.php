<?php

namespace App\Models;

use App\Models\Concerns\DirectoryRecord;
use Database\Factories\ExamLevelFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ExamLevel extends Model
{
    /** @use HasFactory<ExamLevelFactory> */
    use DirectoryRecord, HasFactory, SoftDeletes;

    public const TYPES = ['level','position'];
    protected $fillable = ['examination_id','type','name_en','name_ne','slug','code','qualification_en','qualification_ne','description_en','description_ne','sort_order','is_active','created_by','updated_by'];

    protected function casts(): array
    {
        return ['is_active'=>'boolean','sort_order'=>'integer'];
    }

    public function examination(): BelongsTo { return $this->belongsTo(Examination::class); }
    public function syllabusVersions(): HasMany { return $this->hasMany(SyllabusVersion::class)->orderByDesc('is_current')->orderBy('sort_order'); }
}
