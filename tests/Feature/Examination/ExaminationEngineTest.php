<?php
namespace Tests\Feature\Examination;
use App\Domain\Examination\AttemptService;
use App\Domain\Identity\Roles;
use App\Domain\QuestionBank\QuestionService;
use App\Models\AttemptEvent;
use App\Models\ExamAttempt;
use App\Models\ExamTest;
use App\Models\Organization;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExaminationEngineTest extends TestCase
{
    use RefreshDatabase;
    private Subject $subject; private int $seq=0;
    protected function setUp(): void { parent::setUp(); $this->subject=Subject::factory()->create(['slug'=>'gk']); }

    private function publishedQuestion(User $owner, array $over=[]): Question
    {
        $this->seq++;
        $q=app(QuestionService::class)->create($owner, array_merge([
            'type'=>'single_choice','difficulty'=>'easy','marks'=>2,'negative_marks'=>0.5,
            'subject_id'=>$this->subject->id,'visibility'=>'platform','language_mode'=>'bilingual',
            'translations'=>['en'=>['stem'=>"Question {$this->seq} stem?",'explanation'=>'Secret explanation '.$this->seq],
                             'ne'=>['stem'=>"प्रश्न {$this->seq}?",'explanation'=>'व्याख्या']],
            'options'=>[
                ['is_correct'=>true,'translations'=>['en'=>'Right','ne'=>'सही']],
                ['is_correct'=>false,'translations'=>['en'=>'Wrong','ne'=>'गलत']],
            ],
        ],$over));
        $q->forceFill(['status'=>'published','published_version_id'=>$q->versions()->first()->id,'published_at'=>now()])->save();
        return $q->fresh();
    }
    private function makeTest(User $creator, array $over=[]): ExamTest
    {
        return ExamTest::create(array_merge([
            'slug'=>'test-'.uniqid(),'title_en'=>'Mock Test','title_ne'=>'मक परीक्षा','created_by'=>$creator->id,
            'visibility'=>'platform','status'=>'draft','duration_minutes'=>30,'passing_marks'=>2,
            'negative_marking_mode'=>'per_question','max_attempts'=>2,'access_type'=>'free',
            'result_visibility'=>'immediate','answer_key_release'=>'after_result','language_mode'=>'bilingual',
        ],$over));
    }
    private function publishTest(ExamTest $test, User $approver): ExamTest
    {
        $this->actingAs($test->creator)->post(route('teacher.tests.transition',$test->id),['action'=>'submit'])->assertSessionHasNoErrors();
        $this->actingAs($approver)->post(route('admin.tests.transition',$test->id),['action'=>'approve'])->assertSessionHasNoErrors();
        $publisher=$test->creator->can('tests.publish')?$test->creator:$approver;
        $portal=$publisher->hasAnyRole(Roles::teacherPortal())?'teacher':'admin';
        $this->actingAs($publisher)->post(route($portal.'.tests.transition',$test->id),['action'=>'publish'])->assertSessionHasNoErrors();
        return $test->fresh();
    }
    private function readyTest(int $questions=2, array $over=[]): array
    {
        $teacher=$this->makeUser(Roles::INTERNAL_TEACHER);
        $manager=$this->makeUser(Roles::EXAMINATION_MANAGER);
        $test=$this->makeTest($teacher,$over);
        for($i=0;$i<$questions;$i++){
            $q=$this->publishedQuestion($teacher);
            $test->testQuestions()->create(['question_id'=>$q->id,'sort_order'=>$i,'source'=>'manual']);
        }
        app(\App\Domain\Examination\TestBuilderService::class)->recalculate($test);
        return [$this->publishTest($test,$manager),$teacher,$manager];
    }

    public function test_builder_crud_manual_unpublished_blocked_and_approval_self_blocked(): void
    {
        $teacher=$this->makeUser(Roles::INTERNAL_TEACHER);
        $this->actingAs($teacher)->post(route('teacher.tests.store'),[
            'title_en'=>'Loksewa Mock','title_ne'=>'लोकसेवा मक','visibility'=>'platform','duration_minutes'=>60,
            'passing_percentage'=>40,'negative_marking_mode'=>'per_question','access_type'=>'free',
            'result_visibility'=>'immediate','answer_key_release'=>'after_result','language_mode'=>'bilingual',
            'multiple_select_scoring'=>'all_or_nothing',
        ])->assertSessionHasNoErrors();
        $test=ExamTest::firstOrFail();
        $draft=app(QuestionService::class)->create($teacher,[
            'type'=>'single_choice','difficulty'=>'easy','marks'=>1,'negative_marks'=>0,'subject_id'=>$this->subject->id,
            'visibility'=>'platform','language_mode'=>'en','translations'=>['en'=>['stem'=>'Draft q?']],
            'options'=>[['is_correct'=>true,'translations'=>['en'=>'A']],['is_correct'=>false,'translations'=>['en'=>'B']]]]);
        $this->actingAs($teacher)->post(route('teacher.tests.questions.add',$test->id),['question_id'=>$draft->id])
            ->assertSessionHasErrors('question_id');
        $q=$this->publishedQuestion($teacher);
        $this->actingAs($teacher)->post(route('teacher.tests.questions.add',$test->id),['question_id'=>$q->id])->assertSessionHasNoErrors();
        $this->assertSame(2.0,(float)$test->fresh()->total_marks);
        // Creator (teacher, no review perm) cannot approve; manager can.
        $this->actingAs($teacher)->post(route('teacher.tests.transition',$test->id),['action'=>'submit'])->assertSessionHasNoErrors();
        $this->actingAs($teacher)->post(route('teacher.tests.transition',$test->id),['action'=>'approve'])->assertForbidden();
        $managerCreator=$this->makeUser(Roles::EXAMINATION_MANAGER);
        $own=$this->makeTest($managerCreator);
        $own->testQuestions()->create(['question_id'=>$q->id,'sort_order'=>0]);
        $this->actingAs($managerCreator)->post(route('admin.tests.transition',$own->id),['action'=>'submit'])->assertSessionHasNoErrors();
        $this->actingAs($managerCreator)->post(route('admin.tests.transition',$own->id),['action'=>'approve'])->assertForbidden(); // self-approve blocked
    }

    public function test_random_selection_and_insufficient_pool(): void
    {
        $teacher=$this->makeUser(Roles::INTERNAL_TEACHER);
        for($i=0;$i<3;$i++) $this->publishedQuestion($teacher);
        $test=$this->makeTest($teacher);
        $test->rules()->create(['subject_id'=>$this->subject->id,'difficulty'=>'easy','question_count'=>2]);
        $this->actingAs($teacher)->post(route('teacher.tests.generate',$test->id))->assertSessionHasNoErrors();
        $this->assertSame(2,$test->testQuestions()->where('source','random')->count());
        $test->rules()->create(['subject_id'=>$this->subject->id,'difficulty'=>'hard','question_count'=>5]);
        $this->actingAs($teacher)->post(route('teacher.tests.generate',$test->id))->assertSessionHasErrors('rules');
        $this->assertSame(2,$test->testQuestions()->where('source','random')->count()); // no partial fill
    }

    public function test_publish_immutable_and_edit_keeps_snapshot(): void
    {
        [$test,$teacher]= $this->readyTest(1);
        $version=$test->publishedVersion;
        $this->assertNotNull($version);
        $this->actingAs($teacher)->put(route('teacher.tests.update',$test->id),[
            'title_en'=>'Changed Title','title_ne'=>'परिवर्तन','visibility'=>'platform','duration_minutes'=>45,
            'passing_marks'=>1,'negative_marking_mode'=>'none','access_type'=>'free','result_visibility'=>'immediate',
            'answer_key_release'=>'never','language_mode'=>'en','multiple_select_scoring'=>'partial',
        ])->assertSessionHasNoErrors();
        $test->refresh();
        $this->assertSame('draft',$test->status);
        $this->assertSame($version->id,$test->published_version_id);
        $this->assertSame('Mock Test',$version->fresh()->snapshot['title_en']);
        $this->expectException(\RuntimeException::class);
        $version->update(['change_note'=>'tamper']);
    }

    public function test_start_rules_paid_window_max_attempts_duplicate_resume_org_isolation(): void
    {
        [$test]= $this->readyTest(1,['max_attempts'=>1]);
        $student=$this->makeUser(Roles::STUDENT);
        $this->actingAs($student)->post(route('student.tests.start',$test->id))->assertRedirect();
        $attempt=ExamAttempt::firstOrFail();
        // Duplicate start resumes same attempt.
        $this->actingAs($student)->post(route('student.tests.start',$test->id))
            ->assertRedirect(route('student.attempts.show',$attempt->id));
        $this->assertSame(1,ExamAttempt::count());
        $this->assertTrue(AttemptEvent::where('event','duplicate_start_blocked')->exists());
        $this->actingAs($student)->postJson(route('student.attempts.submit',$attempt->id),[])->assertOk();
        $this->actingAs($student)->post(route('student.tests.start',$test->id))->assertForbidden(); // max attempts
        // Paid locked.
        [$paid]= $this->readyTest(1,['access_type'=>'paid','price'=>500]);
        $this->actingAs($student)->post(route('student.tests.start',$paid->id))->assertForbidden();
        // Future window.
        [$future]= $this->readyTest(1,['starts_at'=>now()->addDay()]);
        $this->actingAs($student)->post(route('student.tests.start',$future->id))->assertForbidden();
        // Org isolation.
        $org=Organization::create(['name'=>'Org A','slug'=>'org-a','type'=>'institution','status'=>'active','owner_user_id'=>$student->id]);
        [$orgTest]= $this->readyTest(1,['visibility'=>'organization','organization_id'=>$org->id]);
        $outsider=$this->makeUser(Roles::STUDENT);
        $this->actingAs($outsider)->post(route('student.tests.start',$orgTest->id))->assertForbidden();
        $this->actingAs($outsider)->get(route('student.tests.show',$orgTest->id))->assertForbidden();
    }

    public function test_attempt_payload_has_no_answer_keys_and_save_resume_revision_conflict(): void
    {
        [$test]= $this->readyTest(2);
        $student=$this->makeUser(Roles::STUDENT);
        $this->actingAs($student)->post(route('student.tests.start',$test->id));
        $attempt=ExamAttempt::firstOrFail();
        $response=$this->actingAs($student)->get(route('student.attempts.show',$attempt->id))->assertOk();
        $content=$response->getContent();
        $this->assertStringNotContainsString('Secret explanation',$content);
        $this->assertStringNotContainsString('is_correct',$content);
        $this->assertStringNotContainsString('correct_keys',$content);
        $aq=$attempt->questions()->first();
        $this->actingAs($student)->postJson(route('student.attempts.save',[$attempt->id,$aq->id]),
            ['answer'=>['selected'=>[0]],'is_marked_for_review'=>true,'revision'=>0])
            ->assertOk()->assertJson(['saved'=>true,'revision'=>1]);
        // Refresh resume: saved answer present.
        $this->actingAs($student)->get(route('student.attempts.show',$attempt->id))
            ->assertInertia(fn(Assert $p)=>$p->component('Student/Attempt')->where('questions.0.answer.selected',[0])
                ->where('questions.0.is_marked_for_review',true));
        // Stale revision -> 409 with server state (concurrent save reconciliation).
        $this->actingAs($student)->postJson(route('student.attempts.save',[$attempt->id,$aq->id]),
            ['answer'=>['selected'=>[1]],'revision'=>0])->assertStatus(409)->assertJson(['server_revision'=>1]);
        $this->assertSame([0],$aq->fresh()->answer['selected']);
    }

    public function test_double_submission_idempotent_and_scoring_negative(): void
    {
        [$test]= $this->readyTest(2); // 2 marks each, -0.5 wrong
        $student=$this->makeUser(Roles::STUDENT);
        $this->actingAs($student)->post(route('student.tests.start',$test->id));
        $attempt=ExamAttempt::firstOrFail();
        [$a,$b]=$attempt->questions()->get();
        $this->actingAs($student)->postJson(route('student.attempts.save',[$attempt->id,$a->id]),['answer'=>['selected'=>[0]],'revision'=>0])->assertOk();
        $this->actingAs($student)->postJson(route('student.attempts.save',[$attempt->id,$b->id]),['answer'=>['selected'=>[1]],'revision'=>0])->assertOk();
        $this->actingAs($student)->postJson(route('student.attempts.submit',$attempt->id),['idempotency_key'=>'key-1'])->assertOk();
        $first=$attempt->fresh();
        $this->assertSame(1.5,(float)$first->score); // 2 - 0.5
        $this->assertSame([1,1,0],[$first->correct_count,$first->incorrect_count,$first->unattempted_count]);
        $this->actingAs($student)->postJson(route('student.attempts.submit',$attempt->id),['idempotency_key'=>'key-1'])->assertOk();
        $this->actingAs($student)->postJson(route('student.attempts.submit',$attempt->id),[])->assertOk();
        $this->assertSame(1.5,(float)$attempt->fresh()->score);
        $this->assertSame(1,AttemptEvent::where('exam_attempt_id',$attempt->id)->where('event','submitted')->count());
    }

    public function test_timeout_auto_submit_and_expire_command(): void
    {
        [$test]= $this->readyTest(1);
        $student=$this->makeUser(Roles::STUDENT);
        $this->actingAs($student)->post(route('student.tests.start',$test->id));
        $attempt=ExamAttempt::firstOrFail();
        $attempt->forceFill(['expires_at'=>now()->subMinute()])->save();
        $aq=$attempt->questions()->first();
        $this->actingAs($student)->postJson(route('student.attempts.save',[$attempt->id,$aq->id]),
            ['answer'=>['selected'=>[0]],'revision'=>0])->assertStatus(410);
        $this->assertSame('auto_submitted',$attempt->fresh()->status);
        // Command path.
        $student2=$this->makeUser(Roles::STUDENT);
        $this->actingAs($student2)->post(route('student.tests.start',$test->id));
        $a2=ExamAttempt::where('user_id',$student2->id)->firstOrFail();
        $a2->forceFill(['expires_at'=>now()->subMinute()])->save();
        Artisan::call('exams:expire-attempts');
        $this->assertSame('auto_submitted',$a2->fresh()->status);
    }

    public function test_expired_session_401_then_relogin_resume_and_unauthorized(): void
    {
        [$test]= $this->readyTest(1);
        $student=$this->makeUser(Roles::STUDENT);
        $this->actingAs($student)->post(route('student.tests.start',$test->id));
        $attempt=ExamAttempt::firstOrFail(); $aq=$attempt->questions()->first();
        $this->postJson(route('student.attempts.save',[$attempt->id,$aq->id]),['answer'=>['selected'=>[0]],'revision'=>0]);
        // actingAs persists; simulate guest by logging out via fresh request without auth:
        auth()->logout();
        $this->postJson(route('student.attempts.save',[$attempt->id,$aq->id]),['answer'=>['selected'=>[0]],'revision'=>0])->assertUnauthorized();
        // Re-login resumes same attempt.
        $this->actingAs($student)->get(route('student.attempts.show',$attempt->id))->assertOk();
        // Other student unauthorized everywhere + logged.
        $other=$this->makeUser(Roles::STUDENT);
        $this->actingAs($other)->get(route('student.attempts.show',$attempt->id))->assertForbidden();
        $this->actingAs($other)->postJson(route('student.attempts.save',[$attempt->id,$aq->id]),['answer'=>['selected'=>[0]],'revision'=>0])->assertForbidden();
        $this->actingAs($other)->postJson(route('student.attempts.submit',$attempt->id),[])->assertForbidden();
        $this->actingAs($other)->get(route('student.attempts.result',$attempt->id))->assertForbidden();
        $this->assertTrue(AttemptEvent::where('event','unauthorized_access')->exists());
    }

    public function test_scoring_all_types_partial_matching_numerical(): void
    {
        $teacher=$this->makeUser(Roles::INTERNAL_TEACHER);
        $manager=$this->makeUser(Roles::EXAMINATION_MANAGER);
        $test=$this->makeTest($teacher,['multiple_select_scoring'=>'partial','passing_marks'=>1]);
        $qs=[
            $this->publishedQuestion($teacher,['type'=>'multiple_select','marks'=>4,'negative_marks'=>1,
                'translations'=>['en'=>['stem'=>'Multi?'],'ne'=>['stem'=>'बहु?']],
                'options'=>[['is_correct'=>true,'translations'=>['en'=>'A','ne'=>'क']],
                            ['is_correct'=>true,'translations'=>['en'=>'B','ne'=>'ख']],
                            ['is_correct'=>false,'translations'=>['en'=>'C','ne'=>'ग']]]]),
            $this->publishedQuestion($teacher,['type'=>'matching','marks'=>2,'negative_marks'=>0,'options'=>[],
                'translations'=>['en'=>['stem'=>'Match'],'ne'=>['stem'=>'मिलाउनुहोस्']],
                'match_pairs'=>[['left_en'=>'A','left_ne'=>'क','right_en'=>'1','right_ne'=>'१'],
                                ['left_en'=>'B','left_ne'=>'ख','right_en'=>'2','right_ne'=>'२']]]),
            $this->publishedQuestion($teacher,['type'=>'numerical','marks'=>2,'negative_marks'=>0.5,'options'=>[],
                'translations'=>['en'=>['stem'=>'2+2?'],'ne'=>['stem'=>'२+२?']],
                'numeric_answer'=>4,'numeric_tolerance'=>0.1]),
            $this->publishedQuestion($teacher,['type'=>'true_false','marks'=>1,'negative_marks'=>0,'options'=>[],
                'translations'=>['en'=>['stem'=>'Sky is blue'],'ne'=>['stem'=>'आकाश निलो छ']],'true_false_answer'=>true]),
        ];
        foreach($qs as $i=>$q) $test->testQuestions()->create(['question_id'=>$q->id,'sort_order'=>$i]);
        app(\App\Domain\Examination\TestBuilderService::class)->recalculate($test);
        $test=$this->publishTest($test,$manager);
        $student=$this->makeUser(Roles::STUDENT);
        $this->actingAs($student)->post(route('student.tests.start',$test->id));
        $attempt=ExamAttempt::firstOrFail(); $rows=$attempt->questions()->get();
        $answers=[['selected'=>[0,2]],['mapping'=>['0'=>0,'1'=>0]],['value'=>4.05],['selected'=>[0]]];
        foreach($rows as $i=>$row)
            $this->actingAs($student)->postJson(route('student.attempts.save',[$attempt->id,$row->id]),
                ['answer'=>$answers[$i],'revision'=>0])->assertOk();
        $this->actingAs($student)->postJson(route('student.attempts.submit',$attempt->id),[])->assertOk();
        $attempt->refresh();
        // multi partial: 4*max(0,(1-1)/2)=0 -> negative -1 ; matching 1/2 => 1 ; numerical 2 ; TF 1 => total 3
        $this->assertSame(3.0,(float)$attempt->score);
        $this->assertSame(2,$attempt->correct_count);
    }

    public function test_result_visibility_answer_key_release_rank_percentile_subject_analysis(): void
    {
        [$test]= $this->readyTest(2,['result_visibility'=>'manual','answer_key_release'=>'on_date','answer_key_release_at'=>now()->addDay(),'max_attempts'=>1]);
        $s1=$this->makeUser(Roles::STUDENT); $s2=$this->makeUser(Roles::STUDENT);
        foreach([[$s1,0],[$s2,1]] as [$student,$pick]){
            $this->actingAs($student)->post(route('student.tests.start',$test->id));
            $attempt=ExamAttempt::where('user_id',$student->id)->firstOrFail();
            foreach($attempt->questions as $aq)
                $this->actingAs($student)->postJson(route('student.attempts.save',[$attempt->id,$aq->id]),['answer'=>['selected'=>[$pick]],'revision'=>0]);
            $this->actingAs($student)->postJson(route('student.attempts.submit',$attempt->id),[]);
        }
        $a1=ExamAttempt::where('user_id',$s1->id)->firstOrFail();
        // Manual: not released, no keys.
        $this->actingAs($s1)->get(route('student.attempts.result',$a1->id))
            ->assertInertia(fn(Assert $p)=>$p->where('released',false)->where('keysReleased',false));
        // Manager releases.
        $manager=$this->makeUser(Roles::EXAMINATION_MANAGER);
        $this->actingAs($manager)->post(route('admin.tests.release-results',$test->id))->assertSessionHasNoErrors();
        $this->actingAs($s1)->get(route('student.attempts.result',$a1->id))
            ->assertInertia(fn(Assert $p)=>$p->where('released',true)->where('keysReleased',false)
                ->where('rank.rank',1)->where('rank.percentile',100)
                ->has('subjectAnalysis',1)->where('subjectAnalysis.0.correct',2));
        $this->assertStringNotContainsString('Secret explanation',
            $this->actingAs($s1)->get(route('student.attempts.result',$a1->id))->getContent());
    }

    public function test_reevaluation_key_override_recomputes_and_audits(): void
    {
        [$test]= $this->readyTest(1);
        $student=$this->makeUser(Roles::STUDENT);
        $this->actingAs($student)->post(route('student.tests.start',$test->id));
        $attempt=ExamAttempt::firstOrFail(); $aq=$attempt->questions()->first();
        $this->actingAs($student)->postJson(route('student.attempts.save',[$attempt->id,$aq->id]),['answer'=>['selected'=>[1]],'revision'=>0]);
        $this->actingAs($student)->postJson(route('student.attempts.submit',$attempt->id),[]);
        $this->assertSame(-0.5,(float)$attempt->fresh()->score);
        $this->actingAs($student)->post(route('student.attempts.reevaluation',$attempt->id),
            ['reason'=>'The marked answer is actually correct.'])->assertSessionHasNoErrors();
        $req=\App\Models\ReevaluationRequest::firstOrFail();
        $manager=$this->makeUser(Roles::EXAMINATION_MANAGER);
        $this->actingAs($manager)->post(route('admin.reevaluations.action',$req->id),[
            'action'=>'resolve','resolution_note'=>'Key corrected after review.',
            'overrides'=>[['attempt_question_id'=>$aq->id,'correct_keys'=>[1],'reason'=>'Wrong key']],
        ])->assertSessionHasNoErrors();
        $this->assertSame(2.0,(float)$attempt->fresh()->score);
        $this->assertSame('resolved',$req->fresh()->status);
        $this->assertSame(2.0,(float)$req->fresh()->new_score);
        $this->assertNotNull($aq->fresh()->key_override);
        $this->assertSame([0],$aq->fresh()->answer_key['correct_keys']); // original preserved
    }

    public function test_multiple_simultaneous_students_isolated(): void
    {
        [$test]= $this->readyTest(2,['max_attempts'=>1]);
        $students=[];$attempts=[];
        for($i=0;$i<20;$i++){
            $s=$this->makeUser(Roles::STUDENT); $students[]=$s;
            $this->actingAs($s)->post(route('student.tests.start',$test->id))->assertRedirect();
            $attempts[]=ExamAttempt::where('user_id',$s->id)->firstOrFail();
        }
        foreach($attempts as $i=>$attempt){
            foreach($attempt->questions as $aq)
                $this->actingAs($students[$i])->postJson(route('student.attempts.save',[$attempt->id,$aq->id]),
                    ['answer'=>['selected'=>[$i%2]],'revision'=>0])->assertOk();
        }
        foreach($attempts as $i=>$attempt){
            $this->actingAs($students[$i])->postJson(route('student.attempts.submit',$attempt->id),[])->assertOk();
            $this->assertSame($i%2===0?4.0:-1.0,(float)$attempt->fresh()->score);
        }
        $this->assertSame(20,ExamAttempt::count());
    }
}
