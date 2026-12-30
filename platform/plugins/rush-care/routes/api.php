<?php

use Botble\RushCare\Http\Controllers\Api\DeviceApiController;
use Botble\RushCare\Http\Controllers\Api\PharmaosRecallController;
use Botble\RushCare\Http\Controllers\Counter\BillingController;
use Botble\RushCare\Http\Controllers\Counter\SyncController;
use Botble\RushCare\Http\Middleware\EnsureDeviceActive;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

// Paired counter phones. No session or cookies: a Sanctum bearer token per device.
// Not in Botble's 'api' group: that group carries the storefront's "API enabled" switch, and the
// counter must keep selling whatever that switch says.
Route::group(['prefix' => 'api/rush-care/v1', 'as' => 'rush-care.api.', 'middleware' => [SubstituteBindings::class]], function (): void {
    // Pesapal IPN: Pesapal calls this (GET or POST); the handler asks Pesapal for the real status.
    Route::match(['get', 'post'], 'payments/pesapal/ipn', [BillingController::class, 'ipn'])->name('pesapal.ipn')->middleware('throttle:60,1');
    // PharmaOS recall.opened webhook, HMAC-signed (see the controller).
    Route::post('pharmaos/recalls', [PharmaosRecallController::class, 'store'])->name('pharmaos.recalls')->middleware('throttle:30,1');
    Route::post('devices/pair', [DeviceApiController::class, 'pair'])->name('pair')->middleware('throttle:rc-pair');

    Route::group(['middleware' => ['auth:sanctum', 'throttle:rc-sync']], function (): void {
        Route::get('sync/pull', [SyncController::class, 'pull'])->name('sync.pull')->middleware(EnsureDeviceActive::class.':sync:pull');
        Route::post('sync/push', [SyncController::class, 'push'])->name('sync.push')->middleware(EnsureDeviceActive::class.':sync:push');
    });
});
