<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class QuestionOptionTranslation extends Model {
    protected $fillable = ['question_option_id','locale','body'];
    public function option(): BelongsTo { return $this->belongsTo(QuestionOption::class,'question_option_id'); }
}
