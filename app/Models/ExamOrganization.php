<?php

namespace App\Models;

use App\Models\Concerns\DirectoryRecord;
use Database\Factories\ExamOrganizationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ExamOrganization extends Model
{
    /** @use HasFactory<ExamOrganizationFactory> */
    use DirectoryRecord, HasFactory, SoftDeletes;

    public const TYPES = ['government','bank','security','university','private','ngo','other'];
    protected $fillable = ['name_en','name_ne','slug','type','website','email','phone','address','description_en','description_ne','sort_order','is_active','created_by','updated_by'];

    protected function casts(): array
    {
        return ['is_active'=>'boolean','sort_order'=>'integer'];
    }
    public function examinations(): HasMany { return $this->hasMany(Examination::class)->orderBy('sort_order')->orderBy('name_en'); }
}
