<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
class Tag extends Model {
    protected $fillable = ['name_en','name_ne','slug'];
    public function questions(): BelongsToMany { return $this->belongsToMany(Question::class,'question_tag'); }
}
