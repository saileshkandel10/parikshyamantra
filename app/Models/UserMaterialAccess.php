<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class UserMaterialAccess extends Model { protected $guarded=[]; protected $table='user_material_access';
 protected function casts(): array { return ['expires_at'=>'datetime','revoked_at'=>'datetime']; } }
