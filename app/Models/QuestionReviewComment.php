<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class QuestionReviewComment extends Model {
    protected $fillable = ['question_id','user_id','body'];
    public function question(): BelongsTo { return $this->belongsTo(Question::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
