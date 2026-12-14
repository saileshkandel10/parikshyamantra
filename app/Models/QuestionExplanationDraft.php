<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class QuestionExplanationDraft extends Model { protected $guarded=[]; public function question(){return $this->belongsTo(Question::class);} public function creator(){return $this->belongsTo(User::class,'created_by');} }
