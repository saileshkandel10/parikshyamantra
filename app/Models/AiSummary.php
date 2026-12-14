<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AiSummary extends Model { protected $guarded=[]; protected function casts(): array { return ['key_points'=>'array','flashcards'=>'array','self_check'=>'array']; } }
