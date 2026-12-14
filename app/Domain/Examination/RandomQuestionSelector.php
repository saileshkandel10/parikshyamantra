<?php
namespace App\Domain\Examination;
use App\Models\ExamTest;
use App\Models\Question;
use App\Models\TestQuestion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RandomQuestionSelector
{
    /** Pool query: published questions visible for this test/creator. */
    public function pool(ExamTest $test, User $actor, $rule)
    {
        $orgIds=$actor->activeOrganizations()->pluck('organizations.id');
        return Question::query()->where('status','published')->whereNotNull('published_version_id')
            ->where(function($q) use ($actor,$orgIds,$test){
                $q->where('visibility','platform')->orWhere('created_by',$actor->id)
                  ->orWhere(fn($o)=>$o->where('visibility','organization')->whereIn('organization_id',$orgIds));
                if ($test->organization_id) $q->orWhere(fn($o)=>$o->where('visibility','organization')->where('organization_id',$test->organization_id));
            })
            ->when($rule->subject_id, fn($q)=>$q->where('subject_id',$rule->subject_id))
            ->when($rule->topic_id, fn($q)=>$q->where('topic_id',$rule->topic_id))
            ->when($rule->subtopic_id, fn($q)=>$q->where('subtopic_id',$rule->subtopic_id))
            ->when($rule->difficulty, fn($q)=>$q->where('difficulty',$rule->difficulty))
            ->when($rule->question_type, fn($q)=>$q->where('type',$rule->question_type));
    }

    public function poolCount(ExamTest $test, User $actor, $rule): int
    {
        $existing=$test->testQuestions()->where('source','manual')->pluck('question_id');
        return $this->pool($test,$actor,$rule)->whereNotIn('id',$existing)->count();
    }

    /** Materialize rules into test_questions; replaces previous random picks only. */
    public function generate(ExamTest $test, User $actor): int
    {
        $test->loadMissing(['rules','testQuestions']);
        if ($test->rules->isEmpty()) throw ValidationException::withMessages(['rules'=>['Add at least one random rule first.']]);
        return DB::transaction(function() use ($test,$actor){
            $manualIds=$test->testQuestions()->where('source','manual')->pluck('question_id')->all();
            // Validate all rules first: no partial silent fill.
            $plan=[];$reserved=$manualIds;
            foreach ($test->rules as $rule) {
                $available=$this->pool($test,$actor,$rule)->whereNotIn('id',$reserved)->count();
                if ($available < (int)$rule->question_count) {
                    throw ValidationException::withMessages(['rules'=>["Rule needs {$rule->question_count} question(s) but only {$available} available in pool."]]);
                }
                $picked=$this->pool($test,$actor,$rule)->whereNotIn('id',$reserved)
                    ->inRandomOrder()->limit((int)$rule->question_count)->pluck('id')->all();
                $plan[]=[$rule,$picked];
                $reserved=array_merge($reserved,$picked);
            }
            $test->testQuestions()->where('source','random')->delete();
            $order=(int)$test->testQuestions()->max('sort_order');
            $added=0;
            foreach ($plan as [$rule,$picked]) {
                foreach ($picked as $qid) {
                    TestQuestion::create(['exam_test_id'=>$test->id,'question_id'=>$qid,'section_id'=>$rule->section_id,
                        'sort_order'=>++$order,'source'=>'random','marks_override'=>$rule->marks_per_question,
                        'negative_marks_override'=>$rule->negative_marks]);
                    $added++;
                }
            }
            app(TestBuilderService::class)->recalculate($test);
            return $added;
        });
    }
}
