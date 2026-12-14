<?php
namespace App\Domain\Student;

use App\Models\Bookmark;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\ExamTest;
use App\Models\StudentExamGoal;
use App\Models\StudyMaterial;
use App\Models\User;

/**
 * Goal-based recommendations. An item matches when its examination or
 * category equals one of the student's goals (primary goal ranks first).
 * Enrolled courses and already-attempted tests are excluded; bookmarked
 * items get a small boost. Every item carries a human reason label.
 */
class RecommendationService
{
    private function goalIds(User $user): array
    {
        $goals = StudentExamGoal::where('user_id',$user->id)
            ->orderByDesc('is_primary')->orderBy('id')->get();
        return [
            'goals' => $goals,
            'examination_ids' => $goals->pluck('examination_id')->filter()->unique()->values()->all(),
            'category_ids' => $goals->pluck('examination_category_id')->filter()->unique()->values()->all(),
            'primary_examination_id' => $goals->firstWhere('is_primary',true)?->examination_id,
            'primary_category_id' => $goals->firstWhere('is_primary',true)?->examination_category_id,
            'labels' => $goals->mapWithKeys(fn($g)=>[
                'exam_'.$g->examination_id => $g->label(),
                'cat_'.$g->examination_category_id => $g->label(),
            ])->all(),
        ];
    }

    private function reason(array $g, ?int $examId, ?int $catId): ?string
    {
        if ($examId && isset($g['labels']['exam_'.$examId]))
            return 'Matches your '.$g['labels']['exam_'.$examId].' goal';
        if ($catId && isset($g['labels']['cat_'.$catId]))
            return 'Matches your '.$g['labels']['cat_'.$catId].' goal';
        return null;
    }

    private function score(array $g, ?int $examId, ?int $catId, bool $bookmarked): int
    {
        $s = 0;
        if ($examId && $examId === $g['primary_examination_id']) $s += 100;
        elseif ($examId && in_array($examId,$g['examination_ids'],true)) $s += 60;
        if ($catId && $catId === $g['primary_category_id']) $s += 80;
        elseif ($catId && in_array($catId,$g['category_ids'],true)) $s += 40;
        if ($bookmarked) $s += 10;
        return $s;
    }

    public function forUser(User $user, int $limit=6): array
    {
        $g = $this->goalIds($user);
        if ($g['goals']->isEmpty()) return ['courses'=>[],'tests'=>[],'materials'=>[]];

        $bookmarks = Bookmark::where('user_id',$user->id)->get()
            ->map(fn($b)=>$b->bookmarkable_type.':'.$b->bookmarkable_id)->flip();
        $isBookmarked = fn(string $type,int $id)=>isset($bookmarks[$type.':'.$id]);

        $enrolled = Enrollment::where('user_id',$user->id)->pluck('course_id')->all();
        $courses = Course::where('status','published')->whereNotIn('id',$enrolled)
            ->where(fn($q)=>$q->whereIn('examination_id',$g['examination_ids'] ?: [0])
                ->orWhereIn('examination_category_id',$g['category_ids'] ?: [0]))
            ->latest()->limit(30)->get()
            ->map(fn($c)=>['item'=>$c,'reason'=>$this->reason($g,$c->examination_id,$c->examination_category_id),
                'score'=>$this->score($g,$c->examination_id,$c->examination_category_id,$isBookmarked('course',$c->id))])
            ->sortByDesc('score')->take($limit)->values()->all();

        $attempted = ExamAttempt::where('user_id',$user->id)->pluck('exam_test_id')->unique()->all();
        $orgs = $user->activeOrganizations()->pluck('organizations.id');
        $tests = ExamTest::where('status','published')->whereNotNull('published_version_id')
            ->whereNotIn('id',$attempted)
            ->where(fn($q)=>$q->where('visibility','platform')
                ->orWhere(fn($o)=>$o->where('visibility','organization')->whereIn('organization_id',$orgs)))
            ->where(fn($q)=>$q->whereIn('examination_id',$g['examination_ids'] ?: [0])
                ->orWhereIn('examination_category_id',$g['category_ids'] ?: [0]))
            ->latest('published_at')->limit(30)->get()
            ->map(fn($t)=>['item'=>$t,'reason'=>$this->reason($g,$t->examination_id,$t->examination_category_id),
                'score'=>$this->score($g,$t->examination_id,$t->examination_category_id,$isBookmarked('exam_test',$t->id))])
            ->sortByDesc('score')->take($limit)->values()->all();

        $materials = StudyMaterial::where('status','published')
            ->where(fn($q)=>$q->whereIn('examination_id',$g['examination_ids'] ?: [0])
                ->orWhereIn('examination_category_id',$g['category_ids'] ?: [0]))
            ->latest()->limit(30)->get()
            ->map(fn($m)=>['item'=>$m,'reason'=>$this->reason($g,$m->examination_id,$m->examination_category_id),
                'score'=>$this->score($g,$m->examination_id,$m->examination_category_id,$isBookmarked('study_material',$m->id))])
            ->sortByDesc('score')->take($limit)->values()->all();

        return ['courses'=>$courses,'tests'=>$tests,'materials'=>$materials];
    }
}
