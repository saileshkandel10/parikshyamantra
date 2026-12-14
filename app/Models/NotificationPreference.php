<?php
namespace App\Models;
use App\Models\Concerns\HasContentWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class NotificationPreference extends Model { protected $guarded=[]; protected function casts():array{return ['in_app'=>'boolean','email'=>'boolean','sms'=>'boolean'];} public function user(){return $this->belongsTo(User::class);} }
