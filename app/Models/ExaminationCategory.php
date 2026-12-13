<?php

namespace App\Models;

use App\Models\Concerns\DirectoryRecord;
use Database\Factories\ExaminationCategoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ExaminationCategory extends Model
{
    /** @use HasFactory<ExaminationCategoryFactory> */
    use DirectoryRecord, HasFactory, SoftDeletes;

    protected $fillable = ['parent_id','name_en','name_ne','slug','description_en','description_ne','icon','sort_order','is_active','created_by','updated_by'];

    protected function casts(): array
    {
        return ['is_active'=>'boolean','sort_order'=>'integer'];
    }

    public function parent(): BelongsTo { return $this->belongsTo(self::class, 'parent_id'); }
    public function children(): HasMany { return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name_en'); }
    public function examinations(): HasMany { return $this->hasMany(Examination::class)->orderBy('sort_order')->orderBy('name_en'); }

    /** Depth in the category tree (0 = top level), cycle-safe. */
    public function depth(): int
    {
        $depth = 0; $seen = [$this->id]; $node = $this;
        while ($node->parent_id && ! in_array($node->parent_id, $seen, true)) {
            $seen[] = $node->parent_id; $depth++;
            $node = self::withTrashed()->find($node->parent_id);
            if (! $node) break;
        }
        return $depth;
    }
}
