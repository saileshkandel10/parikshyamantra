<?php
use App\Domain\Identity\Roles;
use App\Http\Controllers\Examination\ReevaluationController;
use App\Http\Controllers\Examination\StudentTestController;
use App\Http\Controllers\Examination\TestBuilderController;
use Illuminate\Support\Facades\Route;

/* Examination engine (Phase 5): builder under admin/teacher, attempts under student. */
$builder=function(string $portal, array $roles){
    Route::prefix($portal)->name($portal.'.')
        ->middleware(['auth','verified','role:'.implode('|',$roles)])
        ->group(function(){
            Route::prefix('tests')->name('tests.')->group(function(){
                Route::get('/',[TestBuilderController::class,'index'])->name('index');
                Route::get('/create',[TestBuilderController::class,'create'])->name('create');
                Route::post('/',[TestBuilderController::class,'store'])->name('store');
                Route::get('/{test}',[TestBuilderController::class,'show'])->whereNumber('test')->name('show');
                Route::get('/{test}/edit',[TestBuilderController::class,'edit'])->whereNumber('test')->name('edit');
                Route::match(['put','patch','post'],'/{test}',[TestBuilderController::class,'update'])->whereNumber('test')->name('update');
                Route::delete('/{test}',[TestBuilderController::class,'destroy'])->whereNumber('test')->name('destroy');
                Route::get('/{test}/questions',[TestBuilderController::class,'questions'])->whereNumber('test')->name('questions');
                Route::post('/{test}/questions',[TestBuilderController::class,'addQuestion'])->whereNumber('test')->name('questions.add');
                Route::delete('/{test}/questions/{testQuestion}',[TestBuilderController::class,'removeQuestion'])->whereNumber(['test','testQuestion'])->name('questions.remove');
                Route::post('/{test}/questions/reorder',[TestBuilderController::class,'reorder'])->whereNumber('test')->name('questions.reorder');
                Route::post('/{test}/sections',[TestBuilderController::class,'storeSection'])->whereNumber('test')->name('sections.store');
                Route::delete('/{test}/sections/{section}',[TestBuilderController::class,'destroySection'])->whereNumber(['test','section'])->name('sections.destroy');
                Route::post('/{test}/rules',[TestBuilderController::class,'storeRule'])->whereNumber('test')->name('rules.store');
                Route::delete('/{test}/rules/{rule}',[TestBuilderController::class,'destroyRule'])->whereNumber(['test','rule'])->name('rules.destroy');
                Route::post('/{test}/generate',[TestBuilderController::class,'generate'])->whereNumber('test')->name('generate');
                Route::get('/{test}/preview',[TestBuilderController::class,'preview'])->whereNumber('test')->name('preview');
                Route::post('/{test}/transition',[TestBuilderController::class,'transition'])->whereNumber('test')->name('transition');
                Route::post('/{test}/comments',[TestBuilderController::class,'comment'])->whereNumber('test')->name('comments.store');
                Route::post('/{test}/release-results',[TestBuilderController::class,'releaseResults'])->whereNumber('test')->name('release-results');
            });
        });
};
$builder('admin', Roles::adminPortal());
$builder('teacher', array_merge(Roles::teacherPortal(), Roles::institutionPortal()));

Route::prefix('admin')->name('admin.')->middleware(['auth','verified','role:'.implode('|',Roles::adminPortal())])->group(function(){
    Route::get('/reevaluations',[ReevaluationController::class,'index'])->name('reevaluations.index');
    Route::get('/reevaluations/{reevaluation}',[ReevaluationController::class,'show'])->whereNumber('reevaluation')->name('reevaluations.show');
    Route::post('/reevaluations/{reevaluation}/action',[ReevaluationController::class,'action'])->whereNumber('reevaluation')->name('reevaluations.action');
});

Route::prefix('student')->name('student.')->middleware(['auth','verified','role:'.Roles::STUDENT])->group(function(){
    Route::get('/tests',[StudentTestController::class,'index'])->name('tests.index');
    Route::get('/tests/{test}',[StudentTestController::class,'show'])->whereNumber('test')->name('tests.show');
    Route::post('/tests/{test}/start',[StudentTestController::class,'start'])->whereNumber('test')->middleware('throttle:10,1')->name('tests.start');
    Route::get('/attempts/{attempt}',[StudentTestController::class,'attempt'])->whereNumber('attempt')->name('attempts.show');
    Route::get('/attempts/{attempt}/sync',[StudentTestController::class,'sync'])->whereNumber('attempt')->middleware('throttle:120,1')->name('attempts.sync');
    Route::post('/attempts/{attempt}/questions/{attemptQuestion}/save',[StudentTestController::class,'save'])
        ->whereNumber(['attempt','attemptQuestion'])->middleware('throttle:120,1')->name('attempts.save');
    Route::post('/attempts/{attempt}/submit',[StudentTestController::class,'submit'])->whereNumber('attempt')->middleware('throttle:10,1')->name('attempts.submit');
    Route::get('/attempts/{attempt}/result',[StudentTestController::class,'result'])->whereNumber('attempt')->name('attempts.result');
    Route::post('/attempts/{attempt}/reevaluation',[StudentTestController::class,'requestReevaluation'])->whereNumber('attempt')->middleware('throttle:5,1')->name('attempts.reevaluation');
    Route::get('/attempts/{attempt}/questions/{attemptQuestion}/image/{index}',[StudentTestController::class,'image'])
        ->whereNumber(['attempt','attemptQuestion','index'])->name('attempts.image');
    Route::get('/attempts/{attempt}/questions/{attemptQuestion}/option-image/{key}',[StudentTestController::class,'optionImage'])
        ->whereNumber(['attempt','attemptQuestion','key'])->name('attempts.option-image');
});
