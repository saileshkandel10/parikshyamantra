<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class UserTestAccess extends Model { protected $guarded=[]; protected $table='user_test_access';
 protected function casts(): array { return ['expires_at'=>'datetime','revoked_at'=>'datetime']; } }
