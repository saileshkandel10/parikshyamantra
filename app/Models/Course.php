<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
class Course extends Model {
 use SoftDeletes;
 protected $guarded=[]; protected $fillable=['slug','title_en','title_ne','description_en','description_ne','examination_id','examination_category_id','subject_id','teacher_id','organization_id','level','language_mode','access_type','price','compare_at_price','currency','status','certificate_enabled','thumbnail_path','sort_order','created_at','updated_at','deleted_at','owner_type','owner_user_id','submitted_at','approved_at','published_at'];
 protected function casts(): array { return ['price'=>'decimal:2','compare_at_price'=>'decimal:2','certificate_enabled'=>'boolean','submitted_at'=>'datetime','approved_at'=>'datetime','published_at'=>'datetime']; }
 public function examination(): BelongsTo { return $this->belongsTo(Examination::class); }
 public function category(): BelongsTo { return $this->belongsTo(ExaminationCategory::class,'examination_category_id'); }
 public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
 public function teacher(): BelongsTo { return $this->belongsTo(User::class,'teacher_id'); }
 public function owner(): BelongsTo { return $this->belongsTo(User::class,'owner_user_id'); }
 public function organization(): BelongsTo { return $this->belongsTo(Organization::class); }
 public function lessons(): HasMany { return $this->hasMany(CourseLesson::class)->orderBy('sort_order')->orderBy('id'); }
 public function publishedLessons(): HasMany { return $this->lessons()->where('status','published'); }
 public function sections(): HasMany { return $this->hasMany(CourseSection::class)->orderBy('sort_order')->orderBy('id'); }
 public function publishedSections(): HasMany { return $this->sections()->where('is_published',true); }
 public function instructors(): HasMany { return $this->hasMany(CourseInstructor::class); }
 public function activeInstructors(): HasMany { return $this->instructors()->where('status','active'); }
 public function assignments(): HasMany { return $this->hasMany(Assignment::class); }
 public function liveClasses(): HasMany { return $this->hasMany(LiveClass::class)->orderBy('starts_at'); }
 public function announcements(): HasMany { return $this->hasMany(CourseAnnouncement::class)->latest('published_at'); }
 public function reviewComments(): HasMany { return $this->hasMany(CourseReviewComment::class)->latest('id'); }
 public function materials(): HasMany { return $this->hasMany(StudyMaterial::class); }
 public function enrollments(): HasMany { return $this->hasMany(Enrollment::class); }
 public function organizationAssignments(): HasMany { return $this->hasMany(OrganizationCourseAssignment::class); }
 public function instructorFor(User|int $user): ?CourseInstructor {
   $id = $user instanceof User ? $user->id : $user;
   if ($this->relationLoaded('instructors')) {
     return $this->instructors->first(fn($i)=>$i->user_id===$id);
   }
   return $this->instructors()->where('user_id',$id)->first();
 }
 public function activeInstructorFor(User|int $user): ?CourseInstructor {
   $i = $this->instructorFor($user);
   return ($i && $i->status==='active') ? $i : null;
 }
 public function isOwner(User $user): bool {
   return $this->owner_user_id === $user->id || $this->teacher_id === $user->id
     || optional($this->activeInstructorFor($user))->instructor_role === 'owner';
 }
 /** Sum of active instructor revenue shares (teacher pool split). */
 public function instructorShareTotal(): float {
   return (float) $this->activeInstructors()->sum('revenue_share_percent');
 }
}
