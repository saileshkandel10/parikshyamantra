<?php
namespace App\Models;
use App\Models\Concerns\HasContentWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class CmsPage extends Model { use SoftDeletes, HasContentWorkflow; protected $guarded=[]; protected $table='cms_pages'; protected function casts():array{return ['show_in_footer'=>'boolean','publish_at'=>'datetime','expires_at'=>'datetime','published_at'=>'datetime'];} }
