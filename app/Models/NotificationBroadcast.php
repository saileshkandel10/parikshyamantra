<?php
namespace App\Models;
use App\Models\Concerns\HasContentWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class NotificationBroadcast extends Model { protected $guarded=[]; protected function casts():array{return ['channels'=>'array'];} public function sender(){return $this->belongsTo(User::class,'sent_by');} }
