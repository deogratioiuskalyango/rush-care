<?php

use Botble\Base\Facades\AdminHelper;
use Botble\RushCare\Http\Controllers\Admin\DeliveryController;
use Botble\RushCare\Http\Controllers\Admin\ProductController;
use Botble\RushCare\Http\Controllers\Admin\RecallController;
use Botble\RushCare\Http\Controllers\Admin\RiderController;
use Botble\RushCare\Http\Controllers\Admin\ShopsController;
use Botble\RushCare\Http\Controllers\Admin\StorefrontController;
use Botble\RushCare\Http\Controllers\Admin\SynonymController;
use Botble\RushCare\Http\Controllers\Admin\WebPrescriptionController as AdminWebPrescriptionController;
use Botble\RushCare\Http\Controllers\Admin\ZoneController;
use Botble\RushCare\Http\Controllers\RefillReminderController;
use Botble\RushCare\Http\Controllers\RiderAppController;
use Botble\RushCare\Http\Controllers\WebPrescriptionController;
use Botble\Theme\Facades\Theme;
use Illuminate\Support\Facades\Route;

AdminHelper::registerRoutes(function (): void {
    Route::prefix('rush-care')->name('rush-care.')->group(function (): void {
        Route::group(['prefix' => 'products', 'as' => 'products.', 'permissions' => 'rush-care.products'], function (): void {
            Route::get('/', [ProductController::class, 'index'])->name('index');
            Route::get('create', [ProductController::class, 'create'])->name('create');
            Route::post('/', [ProductController::class, 'store'])->name('store');
            Route::post('seed', [ProductController::class, 'seed'])->name('seed');
            Route::get('{product}', [ProductController::class, 'edit'])->name('edit')->whereUuid('product');
            Route::post('{product}', [ProductController::class, 'update'])->name('update')->whereUuid('product');
        });

        Route::group(['prefix' => 'shops', 'as' => 'shops.', 'permissions' => 'rush-care.shops'], function (): void {
            Route::get('/', [ShopsController::class, 'index'])->name('index');
            Route::post('payments', [ShopsController::class, 'recordPayment'])->name('payment');
        });

        Route::group(['prefix' => 'recalls', 'as' => 'recalls.', 'permissions' => 'rush-care.recalls'], function (): void {
            Route::get('/', [RecallController::class, 'index'])->name('index');
            Route::post('/', [RecallController::class, 'store'])->name('store');
        });

        Route::group(['prefix' => 'deliveries', 'as' => 'deliveries.', 'permissions' => 'rush-care.deliveries'], function (): void {
            Route::get('/', [DeliveryController::class, 'index'])->name('index');
            Route::post('sync', [DeliveryController::class, 'sync'])->name('sync');
            Route::get('{delivery}', [DeliveryController::class, 'show'])->name('show')->whereUuid('delivery');
            Route::post('{delivery}/assign', [DeliveryController::class, 'assign'])->name('assign')->whereUuid('delivery');
            Route::post('{delivery}/status', [DeliveryController::class, 'status'])->name('status')->whereUuid('delivery');
            Route::post('{delivery}/delivered', [DeliveryController::class, 'markDelivered'])->name('delivered')->whereUuid('delivery');
        });

        Route::group(['prefix' => 'riders', 'as' => 'riders.', 'permissions' => 'rush-care.riders'], function (): void {
            Route::get('/', [RiderController::class, 'index'])->name('index');
            Route::post('/', [RiderController::class, 'store'])->name('store');
            Route::post('{rider}/link', [RiderController::class, 'link'])->name('link')->whereUuid('rider');
            Route::post('{rider}/toggle', [RiderController::class, 'toggle'])->name('toggle')->whereUuid('rider');
        });

        Route::group(['prefix' => 'search-names', 'as' => 'synonyms.', 'permissions' => 'rush-care.products'], function (): void {
            Route::get('/', [SynonymController::class, 'index'])->name('index');
            Route::post('/', [SynonymController::class, 'store'])->name('store');
            Route::post('seed', [SynonymController::class, 'seed'])->name('seed');
            Route::post('{synonym}/review', [SynonymController::class, 'review'])->name('review')->whereUuid('synonym');
            Route::delete('{synonym}', [SynonymController::class, 'destroy'])->name('destroy')->whereUuid('synonym');
        });

        Route::group(['prefix' => 'website-stock', 'as' => 'storefront.', 'permissions' => 'rush-care.storefront'], function (): void {
            Route::get('/', [StorefrontController::class, 'index'])->name('index');
            Route::post('{product}', [StorefrontController::class, 'link'])->name('link')->whereNumber('product');
        });

        Route::group(['prefix' => 'web-prescriptions', 'as' => 'prescriptions.', 'permissions' => 'rush-care.prescriptions'], function (): void {
            Route::get('/', [AdminWebPrescriptionController::class, 'index'])->name('index');
            Route::get('{prescription}/photo', [AdminWebPrescriptionController::class, 'photo'])->name('photo')->whereUuid('prescription');
            Route::post('{prescription}/review', [AdminWebPrescriptionController::class, 'review'])->name('review')->whereUuid('prescription');
        });

        Route::group(['prefix' => 'zones', 'as' => 'zones.', 'permissions' => 'rush-care.delivery-zones'], function (): void {
            Route::get('/', [ZoneController::class, 'index'])->name('index');
            Route::post('/', [ZoneController::class, 'store'])->name('store');
            Route::post('defaults', [ZoneController::class, 'defaults'])->name('defaults');
            Route::post('{zone}', [ZoneController::class, 'update'])->name('update')->whereUuid('zone');
            Route::post('{zone}/toggle', [ZoneController::class, 'toggle'])->name('toggle')->whereUuid('zone');
        });
    });
});

// Rider phone page: a private link per rider (token, not a login). Rate limited.
Theme::registerRoutes(function (): void {
    Route::prefix('rider/{token}')->name('rush-care.rider.')->middleware('throttle:60,1')
        ->where(['token' => '[A-Za-z0-9]{40}'])
        ->group(function (): void {
            Route::get('/', [RiderAppController::class, 'index'])->name('index');
            Route::post('deliveries/{delivery}/start', [RiderAppController::class, 'start'])->name('start')->whereUuid('delivery');
            Route::post('deliveries/{delivery}/delivered', [RiderAppController::class, 'delivered'])->name('delivered')->whereUuid('delivery');
            Route::post('deliveries/{delivery}/failed', [RiderAppController::class, 'failed'])->name('failed')->whereUuid('delivery');
        });
});

// Reorder reminders: opt-in from the order page (signed link), stop from the message (private token).
Theme::registerRoutes(function (): void {
    Route::post('upload-prescription', [WebPrescriptionController::class, 'store'])
        ->middleware('throttle:6,1')->name('rush-care.prescription.store');

    Route::post('refill-reminders/{order}', [RefillReminderController::class, 'store'])
        ->middleware(['signed', 'throttle:10,1'])->name('rush-care.refill.store')->whereNumber('order');
    Route::prefix('refill/stop/{token}')->middleware('throttle:30,1')->where(['token' => '[A-Za-z0-9]{40}'])->group(function (): void {
        Route::get('/', [RefillReminderController::class, 'stopPage'])->name('rush-care.refill.stop');
        Route::post('/', [RefillReminderController::class, 'stop'])->name('rush-care.refill.stop.confirm');
    });
});
