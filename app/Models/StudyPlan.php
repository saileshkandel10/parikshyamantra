<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StudyPlan extends Model { protected $guarded=[]; protected function casts(): array { return ['starts_on'=>'date','target_date'=>'date']; } public function tasks(){return $this->hasMany(StudyPlanTask::class)->orderBy('scheduled_on')->orderBy('id');} public function examination(){return $this->belongsTo(Examination::class);} }
