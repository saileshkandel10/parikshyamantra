<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class AttendanceRecord extends Model {
 protected $guarded=[]; protected $fillable=['attendance_session_id','user_id','status','remarks','created_at','updated_at'];
 public function session(): BelongsTo { return $this->belongsTo(AttendanceSession::class,'attendance_session_id'); }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
