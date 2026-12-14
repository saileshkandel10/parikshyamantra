<?php
namespace App\Http\Controllers\Examination;
use App\Domain\Examination\RandomQuestionSelector;
use App\Domain\Examination\TestBuilderService;
use App\Http\Controllers\Controller;
use App\Models\ExamTest;
use App\Models\Examination;
use App\Models\ExaminationCategory;
use App\Models\Question;
use App\Models\Subject;
use App\Models\SyllabusVersion;
use App\Models\TestQuestion;
use App\Models\TestQuestionRule;
use App\Models\TestReviewComment;
use App\Models\TestSection;
use App\Models\Topic;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class TestBuilderController extends Controller
{
    public function __construct(private TestBuilderService $builder, private RandomQuestionSelector $selector, private AuditLogger $audit) {}
    private function portal(Request $r): string { return str_starts_with($r->route()->getName(),'teacher.') ? 'teacher' : 'admin'; }

    public function index(Request $r)
    {
        $this->authorize('viewAny', ExamTest::class);
        $q=ExamTest::visibleTo($r->user())->with(['examination:id,name_en','creator:id,name'])->withCount(['testQuestions','attempts']);
        if ($r->filled('search')) $q->where(fn($x)=>$x->where('title_en','like','%'.$r->search.'%')->orWhere('title_ne','like','%'.$r->search.'%')->orWhere('slug','like','%'.$r->search.'%'));
        foreach (['status','access_type','examination_id','test_type'] as $f) if ($r->filled($f)) $q->where($f,$r->input($f));
        return Inertia::render('Tests/Index',['portal'=>$this->portal($r),
            'tests'=>$q->latest()->paginate(15)->withQueryString(),
            'filters'=>$r->only(['search','status','access_type','examination_id','test_type']),
            'examinations'=>Examination::where('is_active',true)->orderBy('name_en')->get(['id','name_en','name_ne'])]);
    }

    private function formData(Request $r, ?ExamTest $test=null): array
    {
        return ['portal'=>$this->portal($r),'test'=>$test,
            'examinations'=>Examination::where('is_active',true)->orderBy('name_en')->get(['id','name_en','name_ne']),
            'categories'=>ExaminationCategory::where('is_active',true)->orderBy('sort_order')->get(['id','name_en','name_ne','parent_id']),
            'syllabusVersions'=>SyllabusVersion::where('status','published')->orderByDesc('id')->get(['id','examination_id','title_en','version_label']),
            'organizations'=>$r->user()->activeOrganizations()->get(['organizations.id','organizations.name'])];
    }
    public function create(Request $r){ $this->authorize('create',ExamTest::class); return Inertia::render('Tests/Form',$this->formData($r)); }
    public function edit(Request $r, ExamTest $test){ $this->authorize('update',$test); return Inertia::render('Tests/Form',$this->formData($r,$test)); }

    private function validated(Request $r, ?ExamTest $test=null): array
    {
        return $r->validate([
            'title_en'=>'required|string|max:255','title_ne'=>'required|string|max:255',
            'slug'=>['nullable','string','max:255','alpha_dash',Rule::unique('exam_tests','slug')->ignore($test?->id)],
            'description_en'=>'nullable|string','description_ne'=>'nullable|string',
            'instructions_en'=>'nullable|string','instructions_ne'=>'nullable|string',
            'examination_id'=>'nullable|exists:examinations,id','examination_category_id'=>'nullable|exists:examination_categories,id',
            'syllabus_version_id'=>'nullable|exists:syllabus_versions,id','organization_id'=>'nullable|exists:organizations,id',
            'visibility'=>'required|in:platform,organization,private',
            'duration_minutes'=>'required|integer|min:1|max:1440',
            'passing_marks'=>'nullable|numeric|min:0','passing_percentage'=>'nullable|numeric|min:0|max:100',
            'negative_marking_mode'=>'required|in:none,per_question,global','negative_marks_global'=>'nullable|numeric|min:0',
            'question_count_target'=>'nullable|integer|min:1','max_attempts'=>'nullable|integer|min:1',
            'test_type'=>'nullable|in:practice,mock,examination','access_type'=>'required|in:free,paid','price'=>'nullable|numeric|min:0',
            'starts_at'=>'nullable|date','ends_at'=>'nullable|date|after:starts_at',
            'result_visibility'=>'required|in:immediate,after_end,manual,hidden',
            'answer_key_release'=>'required|in:immediate,after_result,never,on_date','answer_key_release_at'=>'nullable|date',
            'shuffle_questions'=>'boolean','shuffle_options'=>'boolean',
            'multiple_select_scoring'=>'required|in:all_or_nothing,partial','language_mode'=>'required|in:en,ne,bilingual',
        ]);
    }
    public function store(Request $r){
        $this->authorize('create',ExamTest::class);
        $data=$this->validated($r);
        $data['slug']=($data['slug'] ?? null) ?: Str::slug($data['title_en']).'-'.Str::lower(Str::random(6));
        $data['created_by']=$r->user()->id; $data['status']='draft';
        if ($data['visibility']==='organization' && empty($data['organization_id']))
            return back()->withErrors(['organization_id'=>'Select an organization for organization visibility.'])->withInput();
        // Organization isolation: only members (or central admin) may
        // create a test for an organization.
        if (!empty($data['organization_id']) && !$r->user()->isCentralAdmin()
            && !$r->user()->belongsToOrganization((int)$data['organization_id']))
            return back()->withErrors(['organization_id'=>'You do not belong to that organization.'])->withInput();
        $test=ExamTest::create($data);
        $this->audit->log('tests.created',$r->user(),$test);
        return redirect()->route($this->portal($r).'.tests.questions',$test)->with('success','Test created. Add questions.');
    }
    public function update(Request $r, ExamTest $test){
        $this->authorize('update',$test);
        $data=$this->validated($r,$test);
        if (!empty($data['organization_id']) && !$r->user()->isCentralAdmin()
            && !$r->user()->belongsToOrganization((int)$data['organization_id']))
            return back()->withErrors(['organization_id'=>'You do not belong to that organization.'])->withInput();
        $data['slug']=($data['slug'] ?? null) ?: $test->slug;
        DB::transaction(function() use ($test,$data){
            $wasPublished=$test->status==='published';
            $test->update($data);
            if ($wasPublished) $test->forceFill(['status'=>'draft'])->save(); // published snapshot retained
        });
        $this->builder->recalculate($test);
        $this->audit->log('tests.updated',$r->user(),$test);
        return back()->with('success','Test saved.');
    }
    public function destroy(Request $r, ExamTest $test){
        $this->authorize('delete',$test); $test->delete();
        $this->audit->log('tests.deleted',$r->user(),$test);
        return redirect()->route($this->portal($r).'.tests.index')->with('success','Test deleted.');
    }

    public function questions(Request $r, ExamTest $test){
        $this->authorize('view',$test);
        $test->load(['sections.subject','testQuestions.question.translations','testQuestions.question.subject','rules.subject','rules.topic']);
        $pool=Question::where('status','published')->whereNotNull('published_version_id')->with(['translations','subject:id,name_en']);
        if ($r->filled('qsearch')) $pool->whereHas('translations',fn($x)=>$x->where('stem','like','%'.$r->qsearch.'%'));
        foreach (['subject_id','topic_id','difficulty'] as $f) if ($r->filled($f)) $pool->where($f,$r->input($f));
        if ($r->filled('type')) $pool->where('type',$r->type);
        $rules=$test->rules->map(fn($rule)=>array_merge($rule->toArray(),['pool_count'=>$this->selector->poolCount($test,$r->user(),$rule),
            'subject_name'=>$rule->subject?->name_en,'topic_name'=>$rule->topic?->name_en]));
        return Inertia::render('Tests/Questions',['portal'=>$this->portal($r),'test'=>$test,'rules'=>$rules,
            'pool'=>$pool->latest()->paginate(20)->withQueryString(),'filters'=>$r->only(['qsearch','subject_id','topic_id','difficulty','type']),
            'subjects'=>Subject::where('is_active',true)->orderBy('name_en')->get(['id','name_en','name_ne']),
            'topics'=>Topic::where('is_active',true)->orderBy('name_en')->get(['id','subject_id','name_en','name_ne']),
            'readiness'=>$this->builder->readinessErrors($test)]);
    }
    public function addQuestion(Request $r, ExamTest $test){
        $this->authorize('update',$test);
        $data=$r->validate(['question_id'=>'required|exists:questions,id','section_id'=>'nullable|exists:test_sections,id',
            'marks_override'=>'nullable|numeric|min:0','negative_marks_override'=>'nullable|numeric|min:0']);
        $q=Question::findOrFail($data['question_id']);
        if ($q->status!=='published' || !$q->published_version_id) return back()->withErrors(['question_id'=>'Only published questions can be added.']);
        TestQuestion::firstOrCreate(['exam_test_id'=>$test->id,'question_id'=>$q->id],
            ['section_id'=>$data['section_id']??null,'sort_order'=>(int)$test->testQuestions()->max('sort_order')+1,'source'=>'manual',
             'marks_override'=>$data['marks_override']??null,'negative_marks_override'=>$data['negative_marks_override']??null]);
        $this->touchDraft($test); $this->builder->recalculate($test);
        return back()->with('success','Question added.');
    }
    public function removeQuestion(Request $r, ExamTest $test, TestQuestion $testQuestion){
        $this->authorize('update',$test); abort_unless($testQuestion->exam_test_id===$test->id,404);
        $testQuestion->delete(); $this->touchDraft($test); $this->builder->recalculate($test);
        return back()->with('success','Question removed.');
    }
    public function reorder(Request $r, ExamTest $test){
        $this->authorize('update',$test);
        $data=$r->validate(['ids'=>'required|array','ids.*'=>'integer']);
        foreach ($data['ids'] as $i=>$id) TestQuestion::where('exam_test_id',$test->id)->where('id',$id)->update(['sort_order'=>$i]);
        return back()->with('success','Order saved.');
    }
    public function storeSection(Request $r, ExamTest $test){
        $this->authorize('update',$test);
        $data=$r->validate(['title_en'=>'required|string|max:255','title_ne'=>'required|string|max:255','subject_id'=>'nullable|exists:subjects,id']);
        TestSection::create(array_merge($data,['exam_test_id'=>$test->id,'sort_order'=>(int)$test->sections()->max('sort_order')+1]));
        return back()->with('success','Section added.');
    }
    public function destroySection(Request $r, ExamTest $test, TestSection $section){
        $this->authorize('update',$test); abort_unless($section->exam_test_id===$test->id,404); $section->delete();
        return back()->with('success','Section deleted.');
    }
    public function storeRule(Request $r, ExamTest $test){
        $this->authorize('update',$test);
        $data=$r->validate(['section_id'=>'nullable|exists:test_sections,id','subject_id'=>'nullable|exists:subjects,id',
            'topic_id'=>'nullable|exists:topics,id','subtopic_id'=>'nullable|exists:subtopics,id',
            'difficulty'=>'nullable|in:easy,medium,hard,expert','question_type'=>'nullable|in:single_choice,multiple_select,true_false,matching,numerical',
            'question_count'=>'required|integer|min:1','marks_per_question'=>'nullable|numeric|min:0','negative_marks'=>'nullable|numeric|min:0']);
        TestQuestionRule::create(array_merge($data,['exam_test_id'=>$test->id,'sort_order'=>(int)$test->rules()->max('sort_order')+1]));
        return back()->with('success','Random rule added.');
    }
    public function destroyRule(Request $r, ExamTest $test, TestQuestionRule $rule){
        $this->authorize('update',$test); abort_unless($rule->exam_test_id===$test->id,404); $rule->delete();
        return back()->with('success','Rule deleted.');
    }
    public function generate(Request $r, ExamTest $test){
        $this->authorize('update',$test);
        $added=$this->selector->generate($test,$r->user());
        $this->touchDraft($test);
        $this->audit->log('tests.random_generated',$r->user(),$test,null,['added'=>$added]);
        return back()->with('success',"Generated {$added} random question(s).");
    }
    private function touchDraft(ExamTest $test): void { if ($test->status==='published') $test->forceFill(['status'=>'draft'])->save(); }

    public function preview(Request $r, ExamTest $test){
        $this->authorize('view',$test);
        $test->load(['testQuestions.question.translations','testQuestions.question.options.translations','testQuestions.question.matchPairs','testQuestions.question.passage']);
        $showKeys=$r->boolean('keys') && ($test->created_by===$r->user()->id || $r->user()->can('tests.view'));
        $items=$test->testQuestions->map(function($tq) use ($test,$showKeys){
            $snap=app(\App\Domain\QuestionBank\QuestionSnapshotService::class)->snapshotForAttempt($tq->question);
            $full=$snap['snapshot'] ?? [];
            return ['id'=>$tq->id,'marks'=>$tq->effectiveMarks(),'negative_marks'=>$tq->effectiveNegative($test),
                'question'=>TestBuilderService::studentSafeSnapshot($full),
                'answer_key'=>$showKeys?TestBuilderService::answerKeyFromSnapshot($full):null];
        });
        return Inertia::render('Tests/Preview',['portal'=>$this->portal($r),'test'=>$test,'items'=>$items,'showKeys'=>$showKeys,
            'readiness'=>$this->builder->readinessErrors($test)]);
    }

    public function show(Request $r, ExamTest $test){
        $this->authorize('view',$test);
        $test->load(['examination:id,name_en','creator:id,name','versions','reviewComments.user:id,name']);
        $attempts=($r->user()->can('viewResults',$test))
            ? $test->attempts()->with('user:id,name,email')->latest()->paginate(20)->withQueryString() : null;
        return Inertia::render('Tests/Show',['portal'=>$this->portal($r),'test'=>$test,'attempts'=>$attempts,
            'readiness'=>$this->builder->readinessErrors($test),
            'can'=>['update'=>$r->user()->can('update',$test),'review'=>$r->user()->can('review',$test),'publish'=>$r->user()->can('publish',$test)]]);
    }

    public function transition(Request $r, ExamTest $test){
        $data=$r->validate(['action'=>'required|in:submit,start_review,approve,reject,request_correction,publish,archive','comment'=>'nullable|string|max:2000']);
        $action=$data['action']; $user=$r->user();
        DB::transaction(function() use ($r,$test,$action,$data,$user){
            switch($action){
                case 'submit':
                    $this->authorize('update',$test);
                    abort_unless(in_array($test->status,['draft','correction_requested','rejected'],true),422,'Cannot submit from current status.');
                    $this->builder->assertReady($test);
                    $test->forceFill(['status'=>'submitted','submitted_at'=>now()])->save(); break;
                case 'start_review':
                    $this->authorize('review',$test);
                    abort_unless($test->status==='submitted',422,'Test is not submitted.');
                    $test->forceFill(['status'=>'under_review'])->save(); break;
                case 'approve':
                    $this->authorize('review',$test);
                    abort_unless(in_array($test->status,['submitted','under_review'],true),422,'Test is not awaiting review.');
                    $test->forceFill(['status'=>'approved','approved_at'=>now()])->save(); break;
                case 'reject': case 'request_correction':
                    $this->authorize('review',$test);
                    abort_unless(in_array($test->status,['submitted','under_review'],true),422,'Test is not awaiting review.');
                    if (empty($data['comment'])) abort(422,'A comment is required.');
                    $test->forceFill(['status'=>$action==='reject'?'rejected':'correction_requested'])->save(); break;
                case 'publish':
                    $this->authorize('publish',$test);
                    abort_unless($test->status==='approved',422,'Only approved tests can be published.');
                    $this->builder->publish($test,$user); break;
                case 'archive':
                    $this->authorize('update',$test);
                    $test->forceFill(['status'=>'archived'])->save(); break;
            }
            if (!empty($data['comment'])) TestReviewComment::create(['exam_test_id'=>$test->id,'user_id'=>$user->id,'body'=>$data['comment']]);
        });
        $this->audit->log('tests.'.$action,$user,$test);
        if ($action==='publish') {
            $test->refresh();
            $studentIds=\App\Models\StudentExamGoal::query()
                ->where(fn($q)=>$q->where('examination_id',$test->examination_id)
                    ->orWhere('examination_category_id',$test->examination_category_id))
                ->pluck('user_id')->unique();
            \App\Models\User::whereIn('id',$studentIds)->each(fn($s)=>$s->notify(
                new \App\Notifications\TestPublishedForGoalNotification($test->title_en,$test->id)));
        }
        return back()->with('success','Test '.str_replace('_',' ',$action).' done.');
    }
    public function comment(Request $r, ExamTest $test){
        $this->authorize('view',$test);
        $data=$r->validate(['body'=>'required|string|max:2000']);
        TestReviewComment::create(['exam_test_id'=>$test->id,'user_id'=>$r->user()->id,'body'=>$data['body']]);
        return back()->with('success','Comment added.');
    }
    public function releaseResults(Request $r, ExamTest $test){
        $this->authorize('viewResults',$test);
        $count=$test->attempts()->whereIn('status',['submitted','auto_submitted'])->whereNull('result_released_at')
            ->update(['result_released_at'=>now()]);
        $this->audit->log('tests.results_released',$r->user(),$test,null,['count'=>$count]);
        return back()->with('success',"Released {$count} result(s).");
    }
}
