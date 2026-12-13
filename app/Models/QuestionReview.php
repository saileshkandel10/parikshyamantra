<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class QuestionReview extends Model {
    protected $fillable = ['question_id','reviewer_id','assigned_by','status','comment','reviewed_at'];
    protected function casts(): array { return ['reviewed_at'=>'datetime']; }
    public function question(): BelongsTo { return $this->belongsTo(Question::class); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class,'reviewer_id'); }
    public function assigner(): BelongsTo { return $this->belongsTo(User::class,'assigned_by'); }
}
