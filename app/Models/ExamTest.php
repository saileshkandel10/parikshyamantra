<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
class ExamTest extends Model {
 use SoftDeletes;
 public const STATUSES=['draft','submitted','under_review','approved','published','archived','rejected','correction_requested'];
 protected $guarded=[]; protected $fillable=['uuid','slug','title_en','title_ne','description_en','description_ne','instructions_en','instructions_ne','examination_id','examination_category_id','syllabus_version_id','organization_id','created_by','visibility','status','duration_minutes','total_marks','passing_marks','passing_percentage','negative_marking_mode','negative_marks_global','question_count_target','max_attempts','access_type','price','currency','starts_at','ends_at','result_visibility','answer_key_release','answer_key_release_at','shuffle_questions','shuffle_options','multiple_select_scoring','language_mode','current_version','published_version_id','submitted_at','approved_at','published_at','created_at','updated_at','deleted_at','test_type','is_previous_year'];
 protected function casts(): array { return ['starts_at'=>'datetime','ends_at'=>'datetime','answer_key_release_at'=>'datetime','submitted_at'=>'datetime','approved_at'=>'datetime','published_at'=>'datetime','shuffle_questions'=>'boolean','shuffle_options'=>'boolean','total_marks'=>'decimal:2','passing_marks'=>'decimal:2','price'=>'decimal:2','is_previous_year'=>'boolean']; }
 protected static function booted(): void { static::creating(fn($m)=>$m->uuid ??= (string)Str::uuid()); }
 public function creator(): BelongsTo { return $this->belongsTo(User::class,'created_by'); }
 public function organization(): BelongsTo { return $this->belongsTo(Organization::class); }
 public function examination(): BelongsTo { return $this->belongsTo(Examination::class); }
 public function category(): BelongsTo { return $this->belongsTo(ExaminationCategory::class,'examination_category_id'); }
 public function syllabusVersion(): BelongsTo { return $this->belongsTo(SyllabusVersion::class); }
 public function sections(): HasMany { return $this->hasMany(TestSection::class)->orderBy('sort_order'); }
 public function testQuestions(): HasMany { return $this->hasMany(TestQuestion::class)->orderBy('sort_order'); }
 public function rules(): HasMany { return $this->hasMany(TestQuestionRule::class)->orderBy('sort_order'); }
 public function versions(): HasMany { return $this->hasMany(TestVersion::class)->orderByDesc('version_number'); }
 public function publishedVersion(): BelongsTo { return $this->belongsTo(TestVersion::class,'published_version_id'); }
 public function attempts(): HasMany { return $this->hasMany(ExamAttempt::class); }
 public function assignments(): HasMany { return $this->hasMany(TestAssignment::class); }
 public function schedules(): HasMany { return $this->hasMany(ExaminationSchedule::class); }
 public function reviewComments(): HasMany { return $this->hasMany(TestReviewComment::class)->oldest(); }
 public function hasUnpublishedChanges(): bool { return $this->published_version_id && $this->publishedVersion && $this->publishedVersion->version_number < $this->current_version; }
 public function isAvailableNow(): bool { $n=now(); return $this->status==='published' && $this->published_version_id && (!$this->starts_at || $this->starts_at->lte($n)) && (!$this->ends_at || $this->ends_at->gte($n)); }
 public function scopeVisibleTo(Builder $q, User $u): Builder {
   if ($u->isCentralAdmin() || $u->can('tests.view')) return $q;
   $orgs=$u->activeOrganizations()->pluck('organizations.id');
   return $q->where(fn($x)=>$x->where('created_by',$u->id)->orWhere(fn($o)=>$o->where('visibility','organization')->whereIn('organization_id',$orgs)));
 }
}
