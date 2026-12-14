<?php
namespace App\Domain\Examination;
use App\Models\AttemptQuestion;
use App\Models\ExamAttempt;

/**
 * Server-side scoring only. JavaScript never computes scores.
 * multiple_select partial: marks * max(0, (correctPicks - wrongPicks) / totalCorrect)
 * matching: marks * correctPairs / totalPairs. Numerical: |answer-key| <= tolerance.
 * Negative marks apply only to incorrect attempted questions (not partial-credit
 * answers that earned > 0, and never to unattempted).
 */
class EvaluationService
{
    public function evaluate(ExamAttempt $attempt): ExamAttempt
    {
        $attempt->loadMissing(['questions','test']);
        $score=0.0;$correct=0;$incorrect=0;$unattempted=0;
        foreach ($attempt->questions as $aq) {
            [$awarded,$isCorrect,$attempted] = $this->scoreQuestion($aq, $attempt->test->multiple_select_scoring ?? 'all_or_nothing');
            $aq->forceFill(['marks_awarded'=>round($awarded,2),'is_correct'=>$attempted ? $isCorrect : null])->save();
            $score += $awarded;
            if (!$attempted) $unattempted++; elseif ($isCorrect) $correct++; else $incorrect++;
        }
        $total=(float)$attempt->total_marks;
        $pct=$total>0?round($score/$total*100,2):0.0;
        $test=$attempt->test;
        $passed=null;
        if ($test->passing_marks !== null) $passed=$score >= (float)$test->passing_marks;
        elseif ($test->passing_percentage !== null) $passed=$pct >= (float)$test->passing_percentage;
        $attempt->forceFill(['score'=>round($score,2),'percentage'=>$pct,'passed'=>$passed,
            'correct_count'=>$correct,'incorrect_count'=>$incorrect,'unattempted_count'=>$unattempted])->save();
        return $attempt->fresh();
    }

    /** @return array{0:float,1:bool,2:bool} awarded, fully correct, attempted */
    public function scoreQuestion(AttemptQuestion $aq, string $multipleMode='all_or_nothing'): array
    {
        $key=$aq->key_override ?: $aq->answer_key;
        $answer=$aq->answer;
        $type=$aq->snapshot['type'] ?? null;
        $marks=(float)$aq->marks; $negative=(float)$aq->negative_marks;
        if ($answer===null || $answer===[] || $answer==='' || (is_array($answer) && ($answer['selected']??null)===[] && !isset($answer['value']) && empty($answer['mapping']))) {
            return [0.0,false,false];
        }
        $awarded=0.0;$full=false;
        switch ($type) {
            case 'single_choice': case 'true_false':
                $sel=array_map('intval',(array)($answer['selected']??[]));
                $full=$sel===[(int)($key['correct_keys'][0]??-1)];
                $awarded=$full?$marks:-$negative; break;
            case 'multiple_select':
                $sel=array_values(array_unique(array_map('intval',(array)($answer['selected']??[]))));
                $correctKeys=array_map('intval',$key['correct_keys']??[]);
                sort($sel);$sorted=$correctKeys;sort($sorted);
                $full=$sel===$sorted;
                if ($full) $awarded=$marks;
                elseif ($multipleMode==='partial' && count($correctKeys)>0) {
                    $hits=count(array_intersect($sel,$correctKeys));
                    $misses=count(array_diff($sel,$correctKeys));
                    $awarded=$marks*max(0,($hits-$misses)/count($correctKeys));
                    if ($awarded<=0) $awarded=-$negative;
                } else $awarded=-$negative;
                break;
            case 'matching':
                $mapping=(array)($answer['mapping']??[]);
                if (!$mapping) return [0.0,false,false];
                $pairs=$key['pairs']??[]; $hits=0;
                foreach ($pairs as $left=>$right) if (isset($mapping[(string)$left]) && (int)$mapping[(string)$left]===(int)$right) $hits++;
                $full=$hits===count($pairs) && count($pairs)>0;
                $awarded=count($pairs)?$marks*$hits/count($pairs):0;
                if ($awarded<=0) $awarded=-$negative;
                break;
            case 'numerical':
                if (!isset($answer['value']) || $answer['value']==='' || !is_numeric($answer['value'])) return [0.0,false,false];
                $diff=abs((float)$answer['value']-(float)($key['numeric_answer']??0));
                $full=$diff <= (float)($key['numeric_tolerance']??0);
                $awarded=$full?$marks:-$negative; break;
            default: $awarded=0;
        }
        return [round($awarded,2),$full,true];
    }

    public function subjectAnalysis(ExamAttempt $attempt): array
    {
        $attempt->loadMissing(['questions.subject']);
        $out=[];
        foreach ($attempt->questions as $aq) {
            $sid=$aq->subject_id ?? 0;
            $out[$sid] ??= ['subject_id'=>$aq->subject_id,'subject_en'=>$aq->subject?->name_en ?? 'General','subject_ne'=>$aq->subject?->name_ne ?? 'सामान्य','total'=>0.0,'obtained'=>0.0,'correct'=>0,'incorrect'=>0,'unattempted'=>0];
            $out[$sid]['total']+=(float)$aq->marks;
            $out[$sid]['obtained']+=(float)($aq->marks_awarded??0);
            if ($aq->answer===null || $aq->answer===[]) $out[$sid]['unattempted']++;
            elseif ($aq->is_correct) $out[$sid]['correct']++; else $out[$sid]['incorrect']++;
        }
        return array_values($out);
    }
}
