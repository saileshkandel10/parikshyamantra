<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AiConversation extends Model { protected $guarded=[]; public function messages(){return $this->hasMany(AiMessage::class)->orderBy('id');} public function user(){return $this->belongsTo(User::class);} }
