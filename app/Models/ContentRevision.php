<?php
namespace App\Models;
use App\Models\Concerns\HasContentWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class ContentRevision extends Model { protected $guarded=[]; protected function casts():array{return ['snapshot'=>'array'];} public function actor(){return $this->belongsTo(User::class,'actor_id');} }
