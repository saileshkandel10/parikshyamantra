<?php
namespace App\Http\Controllers\Commerce;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\ExamTest;
use App\Models\PackageItem;
use App\Models\ProductPackage;
use App\Models\StudyMaterial;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
/** Teacher packages: own drafts only; central admin publishes. */
class TeacherPackageController extends Controller
{
    public function index(Request $r)
    {
        $packages=ProductPackage::where('created_by',$r->user()->id)->with('items')->latest()->get()
            ->map(fn($p)=>['id'=>$p->id,'type'=>$p->type,'title_en'=>$p->title_en,'price'=>(float)$p->price,
                'status'=>$p->status,'items_count'=>$p->items->count()]);
        return Inertia::render('Commerce/TeacherPackages',[
            'packages'=>$packages,
            'courses'=>Course::where('status','published')
                ->where(fn($q)=>$q->where('owner_user_id',$r->user()->id)->orWhere('teacher_id',$r->user()->id))
                ->get(['id','title_en']),
            'tests'=>ExamTest::where('status','published')->where('created_by',$r->user()->id)->get(['id','title_en']),
            'materials'=>StudyMaterial::where('status','published')->where('uploaded_by',$r->user()->id)->get(['id','title_en']),
        ]);
    }
    public function store(Request $r)
    {
        $d=$r->validate(['type'=>'required|in:test_package,material_package,course_package',
            'title_en'=>'required|string|max:255','title_ne'=>'required|string|max:255',
            'description_en'=>'nullable|string','price'=>'required|numeric|min:0',
            'validity_days'=>'nullable|integer|min:1',
            'items'=>'required|array|min:1','items.*.type'=>'in:course,exam_test,study_material',
            'items.*.id'=>'integer']);
        // Items must belong to this teacher.
        foreach($d['items'] as $item){
            $ok=match($item['type']){
                'course'=>Course::where('id',$item['id'])->where(fn($q)=>$q
                    ->where('owner_user_id',$r->user()->id)->orWhere('teacher_id',$r->user()->id))->exists(),
                'exam_test'=>ExamTest::where('id',$item['id'])->where('created_by',$r->user()->id)->exists(),
                'study_material'=>StudyMaterial::where('id',$item['id'])->where('uploaded_by',$r->user()->id)->exists(),
                default=>false};
            abort_unless($ok,422,'Package items must be your own published content.');
        }
        $pkg=ProductPackage::create([...collect($d)->except('items')->all(),'status'=>'draft',
            'slug'=>Str::slug($d['title_en']).'-'.Str::lower(Str::random(5)),
            'created_by'=>$r->user()->id]);
        foreach($d['items'] as $i=>$item)
            PackageItem::create(['package_id'=>$pkg->id,'item_type'=>$item['type'],
                'item_id'=>$item['id'],'sort_order'=>$i]);
        return back()->with('success','Package draft created. Admin will review and publish it.');
    }
}
