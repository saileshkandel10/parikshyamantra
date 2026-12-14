<?php
namespace App\Models;
use App\Models\Concerns\HasContentWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class HomepageBanner extends Model { use SoftDeletes; protected $guarded=[]; protected function casts():array{return ['is_active'=>'boolean','starts_at'=>'datetime','ends_at'=>'datetime'];} public function scopeActiveNow($q){return $q->where('status','published')->where('is_active',true)->where(fn($x)=>$x->whereNull('starts_at')->orWhere('starts_at','<=',now()))->where(fn($x)=>$x->whereNull('ends_at')->orWhere('ends_at','>',now()))->orderBy('sort_order')->orderBy('id');} }
