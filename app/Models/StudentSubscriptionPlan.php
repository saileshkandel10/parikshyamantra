<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StudentSubscriptionPlan extends Model { protected $guarded=[];
 protected function casts(): array { return ['price'=>'decimal:2','features'=>'array','is_active'=>'boolean']; } }
