<?php
namespace App\Domain\Examination;
use App\Domain\QuestionBank\QuestionSnapshotService;
use App\Models\ExamTest;
use App\Models\TestVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TestBuilderService
{
    public function __construct(private QuestionSnapshotService $snapshots) {}

    public function recalculate(ExamTest $test): ExamTest
    {
        $test->loadMissing('testQuestions.question');
        $total=$test->testQuestions->sum(fn($tq)=>$tq->effectiveMarks());
        $test->forceFill(['total_marks'=>round($total,2)])->save();
        return $test;
    }

    /** @return list<string> publish-readiness errors */
    public function readinessErrors(ExamTest $test): array
    {
        $test->loadMissing('testQuestions.question');
        $errors=[];
        $count=$test->testQuestions->count();
        if ($count===0) $errors[]='Add at least one question.';
        if ($test->question_count_target && $count !== (int)$test->question_count_target)
            $errors[]="Question count {$count} does not match target {$test->question_count_target}.";
        $unpublished=$test->testQuestions->filter(fn($tq)=>$tq->question->status!=='published' || !$tq->question->published_version_id)->count();
        if ($unpublished) $errors[]="{$unpublished} question(s) are not published.";
        $total=$test->testQuestions->sum(fn($tq)=>$tq->effectiveMarks());
        if ($total<=0) $errors[]='Total marks must be greater than zero.';
        if ($test->passing_marks===null && $test->passing_percentage===null) $errors[]='Set passing marks or passing percentage.';
        if ($test->passing_marks!==null && (float)$test->passing_marks>$total) $errors[]='Passing marks cannot exceed total marks.';
        if ((int)$test->duration_minutes<=0) $errors[]='Duration must be greater than zero.';
        if ($test->starts_at && $test->ends_at && $test->ends_at->lte($test->starts_at)) $errors[]='End time must be after start time.';
        if ($test->access_type==='paid' && (!$test->price || (float)$test->price<=0)) $errors[]='Paid tests need a price.';
        return $errors;
    }

    public function assertReady(ExamTest $test): void
    {
        $errors=$this->readinessErrors($test);
        if ($errors) throw ValidationException::withMessages(['test'=>$errors]);
    }

    /** Build immutable published snapshot; attempts run only from this. */
    public function publish(ExamTest $test, User $actor): TestVersion
    {
        $this->assertReady($test);
        return DB::transaction(function() use ($test,$actor){
            $locked=ExamTest::lockForUpdate()->findOrFail($test->id);
            $locked->loadMissing(['sections','testQuestions.question','testQuestions.section']);
            $items=[];
            foreach ($locked->testQuestions as $tq) {
                $snap=$this->snapshots->snapshotForAttempt($tq->question);
                if (!$snap) throw ValidationException::withMessages(['test'=>['A question has no published version.']]);
                $items[]=[
                    'question_id'=>$tq->question_id,'question_version_id'=>$snap['version_id'],
                    'content_hash'=>$snap['content_hash'],'section_id'=>$tq->section_id,
                    'subject_id'=>$tq->question->subject_id,'sort_order'=>$tq->sort_order,
                    'marks'=>$tq->effectiveMarks(),'negative_marks'=>$tq->effectiveNegative($locked),
                    'snapshot'=>$snap['snapshot'],
                ];
            }
            $versionNumber=(int)$locked->current_version+1;
            $snapshot=[
                'uuid'=>$locked->uuid,'slug'=>$locked->slug,'title_en'=>$locked->title_en,'title_ne'=>$locked->title_ne,
                'description_en'=>$locked->description_en,'description_ne'=>$locked->description_ne,
                'instructions_en'=>$locked->instructions_en,'instructions_ne'=>$locked->instructions_ne,
                'examination_id'=>$locked->examination_id,'syllabus_version_id'=>$locked->syllabus_version_id,
                'duration_minutes'=>(int)$locked->duration_minutes,
                'total_marks'=>round(array_sum(array_column($items,'marks')),2),
                'passing_marks'=>$locked->passing_marks!==null?(float)$locked->passing_marks:null,
                'passing_percentage'=>$locked->passing_percentage!==null?(float)$locked->passing_percentage:null,
                'negative_marking_mode'=>$locked->negative_marking_mode,
                'multiple_select_scoring'=>$locked->multiple_select_scoring,
                'language_mode'=>$locked->language_mode,
                'shuffle_questions'=>(bool)$locked->shuffle_questions,'shuffle_options'=>(bool)$locked->shuffle_options,
                'sections'=>$locked->sections->map(fn($s)=>['id'=>$s->id,'subject_id'=>$s->subject_id,'title_en'=>$s->title_en,'title_ne'=>$s->title_ne,'sort_order'=>$s->sort_order])->values()->all(),
                'items'=>$items,
            ];
            $version=TestVersion::create([
                'exam_test_id'=>$locked->id,'version_number'=>$versionNumber,'snapshot'=>$snapshot,
                'content_hash'=>hash('sha256',json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)),
                'created_by'=>$actor->id,'change_note'=>'Published','created_at'=>now(),
            ]);
            $locked->forceFill(['status'=>'published','current_version'=>$versionNumber,
                'published_version_id'=>$version->id,'published_at'=>now(),'total_marks'=>$snapshot['total_marks']])->save();
            return $version;
        });
    }

    /** Student-safe question content: strips explanation + answer keys. */
    public static function studentSafeSnapshot(array $snapshot, bool $shuffleOptions=false, ?int $seed=null): array
    {
        $options=[];
        foreach (($snapshot['options']??[]) as $i=>$o) {
            $options[]=['key'=>$i,'image_path'=>$o['image_path']??null,'translations'=>$o['translations']??[]];
        }
        if ($shuffleOptions) { if ($seed!==null) mt_srand($seed); shuffle($options); }
        $lefts=[];$rights=[];
        foreach (($snapshot['match_pairs']??[]) as $i=>$p) {
            $lefts[]=['key'=>$i,'en'=>$p['left_en']??null,'ne'=>$p['left_ne']??null];
            $rights[]=['key'=>$i,'en'=>$p['right_en']??null,'ne'=>$p['right_ne']??null];
        }
        if ($rights) { if ($seed!==null) mt_srand($seed+7); shuffle($rights); }
        $translations=[];
        foreach (($snapshot['translations']??[]) as $locale=>$tr) $translations[$locale]=['stem'=>$tr['stem']??null];
        return [
            'type'=>$snapshot['type']??null,'difficulty'=>$snapshot['difficulty']??null,
            'language_mode'=>$snapshot['language_mode']??'bilingual','translations'=>$translations,
            'options'=>$options,'match_lefts'=>$lefts,'match_rights'=>$rights,
            'numeric_unit_en'=>$snapshot['numeric']['unit_en']??null,'numeric_unit_ne'=>$snapshot['numeric']['unit_ne']??null,
            'images'=>$snapshot['images']??[],'passage'=>$snapshot['passage']??null,
            'mapping'=>$snapshot['mapping']??[],
        ];
    }

    public static function answerKeyFromSnapshot(array $snapshot): array
    {
        $correct=[];
        foreach (($snapshot['options']??[]) as $i=>$o) if (!empty($o['is_correct'])) $correct[]=$i;
        $pairs=[];
        foreach (($snapshot['match_pairs']??[]) as $i=>$p) $pairs[(string)$i]=$i;
        $explanations=[];
        foreach (($snapshot['translations']??[]) as $locale=>$tr) $explanations[$locale]=$tr['explanation']??null;
        return ['correct_keys'=>$correct,'pairs'=>$pairs,
            'numeric_answer'=>$snapshot['numeric']['answer']??null,
            'numeric_tolerance'=>$snapshot['numeric']['tolerance']??null,
            'explanations'=>$explanations];
    }
}
