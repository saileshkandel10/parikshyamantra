<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AiMessage extends Model { protected $guarded=[]; protected function casts(): array { return ['meta'=>'array']; } public function conversation(){return $this->belongsTo(AiConversation::class,'ai_conversation_id');} }
