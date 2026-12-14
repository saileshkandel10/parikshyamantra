<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StudyPlanTask extends Model { protected $guarded=[]; protected function casts(): array { return ['scheduled_on'=>'date','completed_at'=>'datetime']; } public function plan(){return $this->belongsTo(StudyPlan::class,'study_plan_id');} public function subject(){return $this->belongsTo(Subject::class);} public function topic(){return $this->belongsTo(Topic::class);} }
