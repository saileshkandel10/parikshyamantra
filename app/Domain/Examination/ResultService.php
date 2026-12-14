<?php
namespace App\Domain\Examination;
use App\Models\ExamAttempt;
use Illuminate\Support\Facades\DB;

class ResultService
{
    /** Release result per test result_visibility (manual/hidden need manager release). */
    public function maybeRelease(ExamAttempt $attempt): ExamAttempt
    {
        if ($attempt->result_released_at || !$attempt->isTerminal()) return $attempt;
        $test=$attempt->test;
        $release=false;
        if ($test->result_visibility==='immediate') $release=true;
        elseif ($test->result_visibility==='after_end' && $test->ends_at && $test->ends_at->isPast()) $release=true;
        elseif ($test->result_visibility==='after_end' && !$test->ends_at) $release=true;
        if ($release) $attempt->forceFill(['result_released_at'=>now()])->save();
        return $attempt;
    }

    public function answerKeyReleased(ExamAttempt $attempt): bool
    {
        $test=$attempt->test;
        return match($test->answer_key_release){
            'immediate'=>$attempt->isTerminal(),
            'after_result'=>(bool)$attempt->result_released_at,
            'on_date'=>$test->answer_key_release_at ? $test->answer_key_release_at->isPast() : false,
            default=>false, // never
        };
    }

    /** Rank among best attempt per user on same test version. */
    public function rankAndPercentile(ExamAttempt $attempt): array
    {
        $best=ExamAttempt::where('test_version_id',$attempt->test_version_id)
            ->whereIn('status',['submitted','auto_submitted'])
            ->select('user_id', DB::raw('MAX(score) as best_score'), DB::raw('MIN(submitted_at) as first_submitted'))
            ->groupBy('user_id')->get()
            ->sortBy([['best_score','desc'],['first_submitted','asc']])->values();
        $total=$best->count();
        $myBest=$best->firstWhere('user_id',$attempt->user_id);
        if (!$myBest || $total===0) return ['rank'=>null,'percentile'=>null,'total_students'=>$total];
        $rank=$best->search(fn($r)=>(int)$r->user_id===(int)$attempt->user_id)+1;
        $below=$best->filter(fn($r)=>(float)$r->best_score < (float)$myBest->best_score)->count();
        $percentile=$total>1?round($below/($total-1)*100,2):100.0;
        return ['rank'=>$rank,'percentile'=>$percentile,'total_students'=>$total];
    }
}
