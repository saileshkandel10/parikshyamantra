<?php
namespace App\Models;
use App\Models\Concerns\HasContentWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class ArticleCategory extends Model { use SoftDeletes; protected $guarded=[]; protected function casts():array{return ['is_active'=>'boolean'];} public function articles(){return $this->hasMany(Article::class);} }
