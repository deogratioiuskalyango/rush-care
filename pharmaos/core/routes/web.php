<?php

use Illuminate\Support\Facades\Route;

// API-only service. The web app lives in pharmaos/web.
Route::get('/', fn () => response()->json(['service' => 'pharmaos-core', 'api' => url('/api/v1')]));
