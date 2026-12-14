<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AppWaitlist extends Model {
    protected $table = 'app_waitlist';
    protected $guarded = [];
    protected $fillable = ['email','source','created_at','updated_at'];
}
