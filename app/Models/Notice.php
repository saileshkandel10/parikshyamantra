<?php
namespace App\Models;
use App\Models\Concerns\HasContentWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Notice extends Model { use SoftDeletes, HasContentWorkflow; protected $guarded=[]; protected $hidden=['attachment_path']; protected function casts():array{return ['is_pinned'=>'boolean','notify_on_publish'=>'boolean','publish_at'=>'datetime','expires_at'=>'datetime','published_at'=>'datetime'];} public function organization(){return $this->belongsTo(Organization::class);} public function examination(){return $this->belongsTo(Examination::class);} public function examinationCategory(){return $this->belongsTo(ExaminationCategory::class,'examination_category_id');} }
