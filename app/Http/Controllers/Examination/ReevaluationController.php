<?php
namespace App\Http\Controllers\Examination;
use App\Domain\Examination\EvaluationService;
use App\Http\Controllers\Controller;
use App\Models\ReevaluationRequest;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ReevaluationController extends Controller
{
    public function __construct(private EvaluationService $evaluation, private AuditLogger $audit) {}
    public function index(Request $r){
        abort_unless($r->user()->can('tests.reevaluate.manage'),403);
        $q=ReevaluationRequest::with(['attempt.test:id,title_en','user:id,name,email'])->latest();
        if ($r->filled('status')) $q->where('status',$r->status);
        return Inertia::render('Tests/Reevaluations',['requests'=>$q->paginate(20)->withQueryString(),'filters'=>$r->only(['status'])]);
    }
    public function show(Request $r, ReevaluationRequest $reevaluation){
        abort_unless($r->user()->can('tests.reevaluate.manage'),403);
        $reevaluation->load(['attempt.test','attempt.questions','user:id,name,email']);
        return Inertia::render('Tests/ReevaluationShow',['request'=>$reevaluation,
            'questions'=>$reevaluation->attempt->questions->map(fn($aq)=>[
                'id'=>$aq->id,'snapshot'=>$aq->snapshot,'answer'=>$aq->answer,'answer_key'=>$aq->key_override ?: $aq->answer_key,
                'marks'=>$aq->marks,'marks_awarded'=>$aq->marks_awarded,'is_correct'=>$aq->is_correct])]);
    }
    public function action(Request $r, ReevaluationRequest $reevaluation){
        abort_unless($r->user()->can('tests.reevaluate.manage'),403);
        $data=$r->validate(['action'=>'required|in:start_review,resolve,reject','resolution_note'=>'nullable|string|max:2000',
            'overrides'=>'nullable|array','overrides.*.attempt_question_id'=>'required|integer',
            'overrides.*.correct_keys'=>'nullable|array','overrides.*.correct_keys.*'=>'integer',
            'overrides.*.numeric_answer'=>'nullable|numeric','overrides.*.reason'=>'nullable|string|max:500']);
        DB::transaction(function() use ($r,$reevaluation,$data){
            $attempt=$reevaluation->attempt;
            if ($data['action']==='start_review') {
                abort_unless($reevaluation->status==='requested',422);
                $reevaluation->update(['status'=>'under_review','reviewer_id'=>$r->user()->id]);
            } elseif ($data['action']==='reject') {
                abort_unless(in_array($reevaluation->status,['requested','under_review'],true),422);
                abort_if(empty($data['resolution_note']),422,'Resolution note required.');
                $reevaluation->update(['status'=>'rejected','reviewer_id'=>$r->user()->id,
                    'resolution_note'=>$data['resolution_note'],'reviewed_at'=>now(),'new_score'=>$attempt->score]);
            } else {
                abort_unless(in_array($reevaluation->status,['requested','under_review'],true),422);
                foreach (($data['overrides']??[]) as $ov) {
                    $aq=$attempt->questions()->whereKey($ov['attempt_question_id'])->firstOrFail();
                    $key=$aq->key_override ?: $aq->answer_key;
                    if (isset($ov['correct_keys'])) $key['correct_keys']=array_map('intval',$ov['correct_keys']);
                    if (isset($ov['numeric_answer'])) $key['numeric_answer']=(string)$ov['numeric_answer'];
                    $aq->forceFill(['key_override'=>$key,'key_override_reason'=>$ov['reason']??$data['resolution_note']??'Re-evaluation'])->save();
                }
                $old=$attempt->score;
                $this->evaluation->evaluate($attempt->fresh());
                $reevaluation->update(['status'=>'resolved','reviewer_id'=>$r->user()->id,
                    'resolution_note'=>$data['resolution_note']??null,'reviewed_at'=>now(),
                    'old_score'=>$old,'new_score'=>$attempt->fresh()->score]);
            }
        });
        $this->audit->log('attempts.reevaluation_'.$data['action'],$r->user(),$reevaluation->attempt);
        if (in_array($data['action'],['resolve','reject'],true)) {
            $reevaluation->user->notify(new \App\Notifications\ReevaluationResolvedNotification(
                $data['action']==='resolve' ? 'resolved' : 'rejected', $reevaluation->exam_attempt_id));
        }
        return back()->with('success','Re-evaluation updated.');
    }
}
