<?php
namespace App\Models;
use App\Models\Concerns\HasContentWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Article extends Model { use SoftDeletes, HasContentWorkflow; protected $guarded=[]; protected function casts():array{return ['tags'=>'array','is_featured'=>'boolean','affairs_date'=>'date','publish_at'=>'datetime','expires_at'=>'datetime','published_at'=>'datetime'];} public function category(){return $this->belongsTo(ArticleCategory::class,'article_category_id');} public function examination(){return $this->belongsTo(Examination::class);} public function examinationCategory(){return $this->belongsTo(ExaminationCategory::class,'examination_category_id');} }
