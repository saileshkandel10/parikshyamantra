<?php

namespace App\Models;

use App\Models\Concerns\DirectoryRecord;
use Database\Factories\ExaminationReferenceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class ExaminationReference extends Model
{
    /** @use HasFactory<ExaminationReferenceFactory> */
    use DirectoryRecord, HasFactory, SoftDeletes;

    public const TYPES = ['official_notice','official_syllabus','website','book','document','other'];
    protected $fillable = ['referenceable_type','referenceable_id','title_en','title_ne','type','url','document_path','publisher','published_date','description_en','description_ne','sort_order','is_active','created_by','updated_by'];

    protected function casts(): array
    {
        return ['is_active'=>'boolean','sort_order'=>'integer','published_date'=>'date'];
    }

    protected $appends = ['document_url'];

    public function referenceable(): MorphTo { return $this->morphTo(); }

    public function getDocumentUrlAttribute(): ?string
    {
        return $this->document_path ? Storage::disk('public')->url($this->document_path) : null;
    }
}
