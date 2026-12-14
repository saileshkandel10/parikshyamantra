<?php
use App\Domain\Identity\Roles;
use App\Http\Controllers\Admin\FinanceController;
use App\Http\Controllers\Commerce\CommerceController;
use App\Http\Controllers\Commerce\TeacherPackageController;
use Illuminate\Support\Facades\Route;

/* Phase 9 — Commerce & Financial Management. Manual verification first;
   gateways only when merchant credentials + toggle are configured. */

// Public catalogue
Route::get('/packages', [CommerceController::class,'packages'])->name('packages.index');
Route::get('/packages/{slug}', [CommerceController::class,'packageShow'])->name('packages.show');

// Gateway callbacks (server-verified inside; never trust frontend success)
Route::match(['get','post'], '/payments/{provider}/callback', [CommerceController::class,'gatewayCallback'])
    ->whereIn('provider',['esewa','khalti','fonepay'])->name('commerce.gateway.callback');

// Student commerce
Route::prefix('student')->name('student.')
    ->middleware(['auth','verified','role:'.Roles::STUDENT])
    ->group(function () {
        Route::get('/cart', [CommerceController::class,'cartPage'])->name('cart');
        Route::post('/cart/add', [CommerceController::class,'addToCart'])->name('cart.add');
        Route::delete('/cart/{item}', [CommerceController::class,'removeFromCart'])->whereNumber('item')->name('cart.remove');
        Route::post('/cart/clear', [CommerceController::class,'clearCart'])->name('cart.clear');
        Route::post('/cart/coupon', [CommerceController::class,'applyCoupon'])->name('cart.coupon');
        Route::delete('/cart/coupon', [CommerceController::class,'removeCoupon'])->name('cart.coupon.remove');
        Route::post('/checkout', [CommerceController::class,'checkout'])
            ->middleware('throttle:20,60')->name('checkout');
        Route::get('/orders/{order}', [CommerceController::class,'orderShow'])->whereNumber('order')->name('orders.show');
        Route::post('/orders/{order}/proof', [CommerceController::class,'uploadProof'])
            ->whereNumber('order')->middleware('throttle:20,60')->name('orders.proof');
        Route::post('/orders/{order}/pay/{provider}', [CommerceController::class,'gatewayInitiate'])
            ->whereNumber('order')->whereIn('provider',['esewa','khalti','fonepay'])->name('orders.pay');
        Route::post('/orders/{order}/refund-request', [CommerceController::class,'requestRefund'])
            ->whereNumber('order')->name('orders.refund-request');
        Route::get('/invoices/{invoice}', [CommerceController::class,'invoiceShow'])
            ->whereNumber('invoice')->name('invoices.show');
        Route::get('/subscriptions', [CommerceController::class,'subscriptions'])->name('subscriptions');
    });

// Payment proof file (owner or finance staff; checked in controller)
Route::get('/payment-proofs/{proof}/file', [CommerceController::class,'proofFile'])
    ->middleware(['auth','verified'])->whereNumber('proof')->name('commerce.proof.file');

// Teacher packages (draft; admin publishes)
Route::prefix('teacher')->name('teacher.')
    ->middleware(['auth','verified','role:'.implode('|', Roles::teacherPortal())])
    ->group(function () {
        Route::get('/packages', [TeacherPackageController::class,'index'])->name('packages.index');
        Route::post('/packages', [TeacherPackageController::class,'store'])->name('packages.store');
    });

// Admin finance
Route::prefix('admin/finance')->name('admin.finance.')
    ->middleware(['auth','verified','role:'.implode('|', Roles::adminPortal())])
    ->group(function () {
        Route::get('/dashboard', [FinanceController::class,'dashboard'])->name('dashboard');
        Route::get('/orders', [FinanceController::class,'orders'])->name('orders');
        Route::get('/orders/{order}', [FinanceController::class,'orderShow'])->whereNumber('order')->name('orders.show');
        Route::get('/proofs', [FinanceController::class,'proofs'])->name('proofs');
        Route::post('/proofs/{proof}/approve', [FinanceController::class,'approveProof'])->whereNumber('proof')->name('proofs.approve');
        Route::post('/proofs/{proof}/reject', [FinanceController::class,'rejectProof'])->whereNumber('proof')->name('proofs.reject');
        Route::get('/refunds', [FinanceController::class,'refunds'])->name('refunds');
        Route::post('/refunds/{refund}/process', [FinanceController::class,'processRefund'])->whereNumber('refund')->name('refunds.process');
        Route::post('/refunds/{refund}/reject', [FinanceController::class,'rejectRefund'])->whereNumber('refund')->name('refunds.reject');
        Route::get('/transactions', [FinanceController::class,'transactions'])->name('transactions');
        Route::get('/ledger', [FinanceController::class,'ledger'])->name('ledger');
        Route::get('/reports', [FinanceController::class,'reports'])->name('reports');
        Route::get('/coupons', [FinanceController::class,'coupons'])->name('coupons');
        Route::post('/coupons', [FinanceController::class,'storeCoupon'])->name('coupons.store');
        Route::patch('/coupons/{coupon}/toggle', [FinanceController::class,'toggleCoupon'])->whereNumber('coupon')->name('coupons.toggle');
        Route::get('/packages', [FinanceController::class,'packages'])->name('packages');
        Route::post('/packages', [FinanceController::class,'storePackage'])->name('packages.store');
        Route::patch('/packages/{package}/status', [FinanceController::class,'updatePackageStatus'])->whereNumber('package')->name('packages.status');
        Route::get('/student-plans', [FinanceController::class,'studentPlans'])->name('student-plans');
        Route::post('/student-plans', [FinanceController::class,'storeStudentPlan'])->name('student-plans.store');
        Route::patch('/student-plans/{plan}/toggle', [FinanceController::class,'toggleStudentPlan'])->whereNumber('plan')->name('student-plans.toggle');
        Route::get('/settings', [FinanceController::class,'settingsPage'])->name('settings');
        Route::patch('/settings', [FinanceController::class,'updateSettings'])->name('settings.update');
    });
