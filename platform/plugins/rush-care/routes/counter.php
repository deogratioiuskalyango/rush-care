<?php

use Botble\RushCare\Http\Controllers\Counter\BillingController;
use Botble\RushCare\Http\Controllers\Counter\CounterController;
use Botble\RushCare\Http\Controllers\Counter\ImportController;
use Botble\RushCare\Http\Controllers\Counter\OwnerControlController;
use Botble\RushCare\Http\Controllers\Counter\PrescriptionController;
use Botble\RushCare\Http\Controllers\Counter\ProductsController;
use Botble\RushCare\Http\Controllers\Counter\RecordsController;
use Botble\RushCare\Http\Controllers\Counter\SalesController;
use Botble\RushCare\Http\Controllers\Counter\StockController;
use Botble\RushCare\Http\Controllers\Counter\SyncController;
use Botble\RushCare\Http\Controllers\Counter\TeamController;
use Botble\RushCare\Http\Controllers\Owner\DashboardController;
use Botble\RushCare\Http\Controllers\Owner\LoginCodeController;
use Botble\RushCare\Http\Controllers\Owner\SignupController;
use Botble\RushCare\Http\Middleware\BlockWhenReadOnly;
use Botble\RushCare\Http\Middleware\EnsureShopMember;
use Illuminate\Support\Facades\Route;

// Counter and shop stock screens. Signed in with the owner/pharmacist admin session until
// Phase 2 adds device pairing and attendant PINs.
// 'permission' => false: access comes from rc_memberships (EnsureShopMember), not Botble ACL flags.
// No 'core' middleware: the counter needs none of the CMS admin pipeline.
Route::group(['prefix' => 'counter', 'as' => 'rush-care.counter.', 'permission' => false,
    'middleware' => ['web', 'auth', EnsureShopMember::class]], function (): void {
        Route::get('/', [CounterController::class, 'sell'])->name('sell');
        Route::get('owner', DashboardController::class)->name('owner');
        Route::post('owner/setup-done', [DashboardController::class, 'finishSetup'])->name('setup.done');
        Route::get('sales', [SalesController::class, 'index'])->name('sales');
        Route::get('sales/{sale}', [SalesController::class, 'show'])->name('sale')->whereUuid('sale');
        Route::get('billing', [BillingController::class, 'index'])->name('billing');
        Route::post('billing/pay', [BillingController::class, 'pay'])->name('billing.pay')->middleware('throttle:10,1');
        Route::get('billing/return', [BillingController::class, 'back'])->name('billing.return')->middleware('throttle:30,1');
        Route::get('records', [RecordsController::class, 'index'])->name('records');
        Route::get('records/download', [RecordsController::class, 'download'])->name('records.download')->middleware('throttle:20,1');
        Route::get('sales/{sale}/prescription/photo', [PrescriptionController::class, 'photo'])->name('sale.rx.photo')->whereUuid('sale');
        Route::post('sales/{sale}/prescription/photo', [PrescriptionController::class, 'upload'])->name('sale.rx.upload')->whereUuid('sale')->middleware('throttle:20,1');
        Route::post('sales/{sale}/void', [SalesController::class, 'void'])->name('sale.void')->whereUuid('sale')->middleware('throttle:30,1');
        Route::get('stock', [StockController::class, 'index'])->name('stock');
        Route::get('stock/in', [StockController::class, 'create'])->name('stock-in');
        Route::post('stock/in', [StockController::class, 'store'])->name('stock-in.store')->middleware(BlockWhenReadOnly::class)->middleware('throttle:60,1');
        Route::get('products', [ProductsController::class, 'index'])->name('products');
        Route::post('products', [ProductsController::class, 'store'])->name('products.store')->middleware(BlockWhenReadOnly::class)->middleware('throttle:60,1');
        Route::get('products/{item}', [ProductsController::class, 'edit'])->name('product')->whereUuid('item');
        Route::post('products/{item}', [ProductsController::class, 'update'])->name('product.update')->whereUuid('item')->middleware(BlockWhenReadOnly::class)->middleware('throttle:60,1');
        Route::get('import', [ImportController::class, 'create'])->name('import');
        Route::get('import/template.csv', [ImportController::class, 'template'])->name('import.template');
        Route::post('import', [ImportController::class, 'upload'])->name('import.upload')->middleware(BlockWhenReadOnly::class)->middleware('throttle:20,1');
        Route::post('import/confirm', [ImportController::class, 'confirm'])->name('import.confirm')->middleware(BlockWhenReadOnly::class)->middleware('throttle:20,1');
        Route::post('import/cancel', [ImportController::class, 'cancel'])->name('import.cancel');
        Route::get('team', [TeamController::class, 'index'])->name('team');
        Route::post('team/staff', [TeamController::class, 'storeStaff'])->name('team.staff')->middleware(BlockWhenReadOnly::class)->middleware('throttle:30,1');
        Route::post('team/staff/{staff}', [TeamController::class, 'updateStaff'])->name('team.staff.update')->whereUuid('staff')->middleware(BlockWhenReadOnly::class)->middleware('throttle:30,1');
        Route::post('team/devices', [TeamController::class, 'pairDevice'])->name('team.devices')->middleware(BlockWhenReadOnly::class)->middleware('throttle:10,1');
        Route::post('team/devices/{device}/revoke', [TeamController::class, 'revokeDevice'])->name('team.devices.revoke')->whereUuid('device');
        Route::get('stock/batch/{batch}/adjust', [OwnerControlController::class, 'adjustForm'])->name('adjust')->whereUuid('batch');
        Route::post('stock/batch/{batch}/adjust', [OwnerControlController::class, 'adjust'])->name('adjust.store')->whereUuid('batch')->middleware(BlockWhenReadOnly::class)->middleware('throttle:60,1');
        Route::get('close', [OwnerControlController::class, 'closeForm'])->name('close');
        Route::post('close', [OwnerControlController::class, 'close'])->name('close.store')->middleware('throttle:30,1');
        Route::get('activity', [OwnerControlController::class, 'audit'])->name('audit');
        Route::get('credit', [OwnerControlController::class, 'credit'])->name('credit');
        Route::get('credit/{customer}', [OwnerControlController::class, 'customer'])->name('customer')->whereUuid('customer');
        Route::post('credit/{customer}/repay', [OwnerControlController::class, 'repay'])->name('customer.repay')->whereUuid('customer')->middleware('throttle:60,1');
        Route::post('credit/{customer}/consent', [OwnerControlController::class, 'consent'])->name('customer.consent')->whereUuid('customer')->middleware('throttle:30,1');
        Route::get('credit/{customer}/export', [OwnerControlController::class, 'customerExport'])->name('customer.export')->whereUuid('customer')->middleware('throttle:10,1');
        Route::post('credit/{customer}/erase', [OwnerControlController::class, 'customerErase'])->name('customer.erase')->whereUuid('customer')->middleware('throttle:10,1');
        Route::post('credit/{customer}/remind', [OwnerControlController::class, 'remind'])->name('customer.remind')->whereUuid('customer')->middleware(BlockWhenReadOnly::class)->middleware('throttle:10,1');
        Route::post('owner/summary-phone', [OwnerControlController::class, 'summaryPhone'])->name('summary-phone')->middleware(BlockWhenReadOnly::class)->middleware('throttle:10,1');
        Route::get('api/sync/pull', [SyncController::class, 'pull'])->name('sync.pull')->middleware('throttle:30,1');
        Route::post('api/sync/push', [SyncController::class, 'push'])->name('sync.push')->middleware('throttle:30,1');
    });

// Static counter code: no session needed, so the service worker can cache it.
Route::group(['prefix' => 'counter', 'as' => 'rush-care.counter.', 'middleware' => ['throttle:120,1']], function (): void {
    Route::get('sw.js', [CounterController::class, 'serviceWorker'])->name('sw');
    Route::get('offline', [CounterController::class, 'offline'])->name('offline');
    Route::view('privacy', 'plugins/rush-care::counter.privacy')->name('privacy');
    // A paired phone: no session. The page is a shell; the token lives in the phone's IndexedDB.
    Route::get('device', [CounterController::class, 'device'])->name('device');
    Route::get('manifest.webmanifest', [CounterController::class, 'manifest'])->name('manifest');
    Route::get('assets/{file}', [CounterController::class, 'asset'])->name('asset')->where('file', '[a-z0-9]+\\.js');
});

// New-device sign-in code: signed in, but held until the emailed code is entered (EnforceLoginSecurity).
// 'permission' => false: any signed-in person may finish their own sign-in (Botble checks a flag per route otherwise).
Route::group(['prefix' => 'counter/sign-in-code', 'as' => 'rush-care.login-code.', 'permission' => false, 'middleware' => ['web', 'auth']], function (): void {
    Route::get('/', [LoginCodeController::class, 'show'])->name('show');
    Route::post('/', [LoginCodeController::class, 'verify'])->name('verify')->middleware('throttle:10,1');
    Route::post('resend', [LoginCodeController::class, 'resend'])->name('resend')->middleware('throttle:5,1');
});

// Owner sign-up: public, rate limited. Signed-in users go straight to their shop.
Route::group(['middleware' => ['web']], function (): void {
    Route::get('signup', [SignupController::class, 'create'])->name('rush-care.signup');
    Route::post('signup', [SignupController::class, 'store'])->name('rush-care.signup.store')->middleware('throttle:10,1');
});
