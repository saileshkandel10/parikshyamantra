<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class QuestionMatchPair extends Model {
    protected $fillable = ['question_id','sort_order','left_en','left_ne','right_en','right_ne'];
    public function question(): BelongsTo { return $this->belongsTo(Question::class); }
}
