<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class ProductPackage extends Model { use SoftDeletes; protected $guarded=[];
 protected function casts(): array { return ['price'=>'decimal:2','compare_price'=>'decimal:2']; }
 public function items(){ return $this->hasMany(PackageItem::class,'package_id')->orderBy('sort_order'); }
 public function creator(){ return $this->belongsTo(User::class,'created_by'); } }
