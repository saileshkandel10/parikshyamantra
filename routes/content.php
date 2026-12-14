<?php
use App\Domain\Identity\Roles;
use App\Http\Controllers\Admin\ContentController as AdminContent;
use App\Http\Controllers\Admin\ContentSettingsController;
use App\Http\Controllers\Public\ContentController;
use Illuminate\Support\Facades\Route;

/* Phase 10 — Content Management & Communication. */

// Public content
Route::get('/page/{slug}', [ContentController::class,'page'])->name('public.page');
Route::get('/blog', fn(\Illuminate\Http\Request $r)=>app(ContentController::class)->articles($r,'blog'))->name('public.blog.index');
Route::get('/blog/{slug}', fn(\Illuminate\Http\Request $r,string $slug)=>app(ContentController::class)->article($r,$slug,'blog'))->name('public.blog.show');
Route::get('/current-affairs', fn(\Illuminate\Http\Request $r)=>app(ContentController::class)->articles($r,'current_affairs'))->name('public.current-affairs.index');
Route::get('/current-affairs/{slug}', fn(\Illuminate\Http\Request $r,string $slug)=>app(ContentController::class)->article($r,$slug,'current_affairs'))->name('public.current-affairs.show');
Route::get('/notices', [ContentController::class,'notices'])->name('public.notices.index');
Route::get('/notices/{slug}', [ContentController::class,'notice'])->name('public.notices.show');
Route::get('/notices/{slug}/attachment', [ContentController::class,'noticeAttachment'])->name('public.notices.attachment');
Route::get('/resources', [ContentController::class,'resources'])->name('public.resources.index');
Route::get('/resources/{slug}', [ContentController::class,'resource'])->name('public.resources.show');
Route::get('/resources/{material}/download', [ContentController::class,'downloadResource'])
    ->whereNumber('material')->name('resources.download');
Route::get('/resources/{material}/view', [ContentController::class,'viewResource'])
    ->whereNumber('material')->name('resources.view');
Route::get('/resources/{material}/signed-download', [ContentController::class,'signedDownload'])
    ->whereNumber('material')->middleware('signed')->name('resources.download.signed');
Route::get('/sitemap.xml', [ContentController::class,'sitemap'])->name('public.sitemap');
Route::get('/robots.txt', [ContentController::class,'robots'])->name('public.robots');

// Admin content (generic across types) + menus/categories/communication
Route::prefix('admin')->name('admin.')
    ->middleware(['auth','verified','role:'.implode('|',Roles::adminPortal())])
    ->group(function () {
        Route::prefix('content')->name('content.')->group(function () {
            Route::get('/menus', [ContentSettingsController::class,'menus'])->name('menus');
            Route::post('/menus/items', [ContentSettingsController::class,'storeMenuItem'])->name('menus.items.store');
            Route::match(['put','patch','post'],'/menus/items/{item}', [ContentSettingsController::class,'updateMenuItem'])->whereNumber('item')->name('menus.items.update');
            Route::delete('/menus/items/{item}', [ContentSettingsController::class,'destroyMenuItem'])->whereNumber('item')->name('menus.items.destroy');
            Route::post('/menus/items/{item}/move', [ContentSettingsController::class,'moveMenuItem'])->whereNumber('item')->name('menus.items.move');
            Route::get('/categories', [ContentSettingsController::class,'categories'])->name('categories');
            Route::post('/categories/{kind}', [ContentSettingsController::class,'storeCategory'])->whereIn('kind',['article','resource'])->name('categories.store');
            Route::match(['put','patch','post'],'/categories/{kind}/{id}', [ContentSettingsController::class,'updateCategory'])->whereNumber('id')->name('categories.update');
            Route::delete('/categories/{kind}/{id}', [ContentSettingsController::class,'destroyCategory'])->whereNumber('id')->name('categories.destroy');

            Route::get('/{type}', [AdminContent::class,'index'])->whereIn('type',['pages','articles','notices','materials','banners'])->name('index');
            Route::get('/{type}/create', [AdminContent::class,'create'])->whereIn('type',['pages','articles','notices','materials','banners'])->name('create');
            Route::post('/{type}', [AdminContent::class,'store'])->whereIn('type',['pages','articles','notices','materials','banners'])->name('store');
            Route::get('/{type}/{id}/edit', [AdminContent::class,'edit'])->whereNumber('id')->name('edit');
            Route::match(['put','patch','post'],'/{type}/{id}', [AdminContent::class,'update'])->whereNumber('id')->name('update');
            Route::delete('/{type}/{id}', [AdminContent::class,'destroy'])->whereNumber('id')->name('destroy');
            Route::post('/{type}/{id}/transition', [AdminContent::class,'transition'])->whereNumber('id')->name('transition');
            Route::get('/{type}/{id}/preview', [AdminContent::class,'preview'])->whereNumber('id')->name('preview');
        });
        Route::get('/communication', [ContentSettingsController::class,'communication'])->name('communication');
        Route::post('/communication/test-email', [ContentSettingsController::class,'testEmail'])
            ->middleware('throttle:5,10')->name('communication.test-email');
        Route::post('/communication/test-sms', [ContentSettingsController::class,'testSms'])
            ->middleware('throttle:5,10')->name('communication.test-sms');
        Route::post('/communication/broadcast', [ContentSettingsController::class,'broadcast'])
            ->middleware('throttle:5,60')->name('communication.broadcast');
    });

// Teacher material workflow transition (own materials)
Route::prefix('teacher')->name('teacher.')
    ->middleware(['auth','verified','role:'.implode('|',Roles::teacherPortal())])
    ->group(function () {
        Route::post('/materials/{material}/transition', function (\Illuminate\Http\Request $r, \App\Models\StudyMaterial $material) {
            abort_unless($material->uploaded_by === $r->user()->id, 403);
            $data = $r->validate(['action'=>'required|in:submit','comment'=>'nullable|string|max:2000']);
            app(\App\Domain\Content\ContentWorkflowService::class)
                ->transition($r->user(), $material, $data['action'], $data['comment'] ?? null);
            return back()->with('success','Material submitted for review.');
        })->whereNumber('material')->name('materials.transition');
    });

// Notification centre for any authenticated user (category filter)
Route::middleware(['auth','verified'])->group(function () {
    Route::get('/notifications', function (\Illuminate\Http\Request $r) {
        $q = $r->user()->notifications();
        if ($r->filled('category')) $q->where('data->category', $r->category);
        $rows = $q->paginate(20)->withQueryString();
        $rows->getCollection()->transform(fn($n)=>[
            'id'=>$n->id,'type'=>class_basename($n->type),'data'=>$n->data,
            'read_at'=>$n->read_at?->toIso8601String(),'created_at'=>$n->created_at?->toIso8601String()]);
        return \Inertia\Inertia::render('Notifications/Index',[
            'notifications'=>$rows,'unreadCount'=>$r->user()->unreadNotifications()->count(),
            'filters'=>$r->only(['category']),
            'categories'=>\App\Domain\Communication\NotificationPreferences::CATEGORIES]);
    })->name('notifications.index');
    Route::post('/notifications/read-all', function (\Illuminate\Http\Request $r) {
        $r->user()->unreadNotifications->markAsRead();
        return back()->with('success','All notifications marked as read.');
    })->name('notifications.read-all');
    Route::post('/notifications/{id}/read', function (\Illuminate\Http\Request $r, string $id) {
        $r->user()->notifications()->whereKey($id)->firstOrFail()->markAsRead();
        return back();
    })->name('notifications.read');
    Route::put('/profile/notification-preferences', function (\Illuminate\Http\Request $r) {
        $data = $r->validate(['preferences'=>'required|array',
            'preferences.*.in_app'=>'boolean','preferences.*.email'=>'boolean','preferences.*.sms'=>'boolean']);
        foreach ($data['preferences'] as $category=>$p) {
            if (!in_array($category,\App\Domain\Communication\NotificationPreferences::CATEGORIES,true)) continue;
            \App\Models\NotificationPreference::updateOrCreate(
                ['user_id'=>$r->user()->id,'category'=>$category],
                ['in_app'=>(bool)($p['in_app']??true),'email'=>(bool)($p['email']??true),'sms'=>(bool)($p['sms']??false)]);
        }
        return back()->with('success','Notification preferences saved.');
    })->name('profile.notification-preferences');
});
