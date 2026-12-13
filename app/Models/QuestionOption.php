<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class QuestionOption extends Model {
    protected $fillable = ['question_id','sort_order','is_correct','image_path'];
    protected function casts(): array { return ['is_correct'=>'boolean','sort_order'=>'integer']; }
    public function question(): BelongsTo { return $this->belongsTo(Question::class); }
    public function translations(): HasMany { return $this->hasMany(QuestionOptionTranslation::class); }
    public function body(string $locale): ?string { return $this->translations->firstWhere('locale',$locale)?->body; }
}
