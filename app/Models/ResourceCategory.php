<?php
namespace App\Models;
use App\Models\Concerns\HasContentWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class ResourceCategory extends Model { use SoftDeletes; protected $guarded=[]; protected function casts():array{return ['is_active'=>'boolean'];} public function parent(){return $this->belongsTo(self::class,'parent_id');} public function children(){return $this->hasMany(self::class,'parent_id')->orderBy('sort_order');} public function materials(){return $this->hasMany(StudyMaterial::class);} }
