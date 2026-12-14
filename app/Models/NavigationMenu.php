<?php
namespace App\Models;
use App\Models\Concerns\HasContentWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class NavigationMenu extends Model { protected $guarded=[]; public function items(){return $this->hasMany(NavigationMenuItem::class)->orderBy('sort_order')->orderBy('id');} }
