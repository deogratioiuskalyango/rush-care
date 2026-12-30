<?php

use App\Http\Controllers\Api\AssistantController;
use App\Http\Controllers\Api\AuditController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DemandController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\FacilityController;
use App\Http\Controllers\Api\MeController;
use App\Http\Controllers\Api\MemberController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Middleware\AuthenticateDemandSource;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    // Outlet data feeds (Rush Care bridge, partner pharmacies): authenticated by source key, not a user.
    Route::post('demand/observations', [DemandController::class, 'ingest'])
        ->middleware([AuthenticateDemandSource::class, 'throttle:120,1']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::post('auth/mfa/setup', [AuthController::class, 'mfaSetup']);
        Route::post('auth/mfa/confirm', [AuthController::class, 'mfaConfirm'])->middleware('throttle:10,1');
        Route::get('me', [MeController::class, 'show']);

        // Everything below acts inside one organisation (X-Org-Id header) under RLS.
        Route::middleware('org')->group(function () {
            Route::get('facilities', [FacilityController::class, 'index']);
            Route::post('facilities', [FacilityController::class, 'store']);
            Route::get('members', [MemberController::class, 'index']);
            Route::post('members', [MemberController::class, 'store']);
            Route::get('audit-events', [AuditController::class, 'index']);

            Route::get('documents', [DocumentController::class, 'index']);
            Route::post('documents', [DocumentController::class, 'store']);
            Route::get('documents/{id}', [DocumentController::class, 'show'])->whereUuid('id');
            Route::post('documents/{id}/versions', [DocumentController::class, 'storeVersion'])->whereUuid('id');
            Route::post('document-versions/{id}/submit', [DocumentController::class, 'submit'])->whereUuid('id');
            Route::post('document-versions/{id}/approve', [DocumentController::class, 'approve'])->whereUuid('id')->middleware('throttle:10,1');
            Route::post('document-versions/{id}/reject', [DocumentController::class, 'reject'])->whereUuid('id')->middleware('throttle:10,1');
            Route::post('document-versions/{id}/acknowledge', [DocumentController::class, 'acknowledge'])->whereUuid('id')->middleware('throttle:10,1');
            Route::get('document-versions/{id}/training-records', [DocumentController::class, 'trainingRecords'])->whereUuid('id');
            Route::get('document-versions/{id}/file', [DocumentController::class, 'file'])->whereUuid('id');

            Route::get('substances', [ProductController::class, 'substances']);
            Route::post('substances', [ProductController::class, 'storeSubstance']);
            Route::post('substances/{id}/review', [ProductController::class, 'reviewSubstance'])->whereUuid('id')->middleware('throttle:10,1');
            Route::get('products', [ProductController::class, 'index']);
            Route::post('products', [ProductController::class, 'store']);
            Route::get('products/{id}', [ProductController::class, 'show'])->whereUuid('id');
            Route::patch('products/{id}', [ProductController::class, 'update'])->whereUuid('id');
            Route::post('products/{id}/review', [ProductController::class, 'review'])->whereUuid('id')->middleware('throttle:10,1');
            Route::post('products/{id}/packs', [ProductController::class, 'storePack'])->whereUuid('id');
            Route::post('products/{id}/registrations', [ProductController::class, 'storeRegistration'])->whereUuid('id');
            Route::get('products/{id}/sellable', [ProductController::class, 'sellable'])->whereUuid('id');
            Route::patch('registrations/{id}', [ProductController::class, 'updateRegistration'])->whereUuid('id');

            Route::get('demand-sources', [DemandController::class, 'sources']);
            Route::post('demand-sources', [DemandController::class, 'storeSource']);
            Route::patch('demand-sources/{id}', [DemandController::class, 'updateSource'])->whereUuid('id');
            Route::post('demand-sources/{id}/key', [DemandController::class, 'issueKey'])->whereUuid('id');
            Route::get('demand/unmapped', [DemandController::class, 'unmapped']);
            Route::post('product-mappings', [DemandController::class, 'storeMapping']);
            Route::get('demand/series', [DemandController::class, 'series']);
            Route::post('forecasts', [DemandController::class, 'forecast'])->middleware('throttle:30,1');
            Route::get('forecasts', [DemandController::class, 'forecasts']);

            Route::post('assistant/ask', [AssistantController::class, 'ask'])->middleware('throttle:60,1');
        });
    });
});
