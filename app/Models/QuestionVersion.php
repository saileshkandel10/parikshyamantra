<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
/** Immutable full-content snapshot. Historical attempts must preserve this exact content. */
class QuestionVersion extends Model {
    public $timestamps = false;
    protected $fillable = ['question_id','version_number','snapshot','content_hash','change_note','created_by','created_at'];
    protected function casts(): array { return ['snapshot'=>'array','version_number'=>'integer','created_at'=>'datetime']; }
    protected static function booted(): void {
        static::updating(fn () => throw new LogicException('Question versions are immutable.'));
        static::deleting(fn () => throw new LogicException('Question versions are immutable.'));
    }
    public function question(): BelongsTo { return $this->belongsTo(Question::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class,'created_by'); }
}
