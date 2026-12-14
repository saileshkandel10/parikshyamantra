<?php
namespace App\Models;
use App\Models\Concerns\HasContentWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class NavigationMenuItem extends Model { protected $guarded=[]; protected function casts():array{return ['is_active'=>'boolean'];} public function menu(){return $this->belongsTo(NavigationMenu::class,'navigation_menu_id');} public function page(){return $this->belongsTo(CmsPage::class,'page_id');} public function parent(){return $this->belongsTo(self::class,'parent_id');} public function children(){return $this->hasMany(self::class,'parent_id')->orderBy('sort_order');} }
