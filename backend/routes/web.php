<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// API-only backend: the SPA lives in ../frontend and every endpoint is under /api
// (routes/api.php). Nothing answers at / or /api: a visitor gets the same JSON 404
// as any unknown path, so the root advertises nothing.

// health check for monitors / load balancers: 200 when the app and its database
// answer, 503 otherwise. Bare JSON, so it doesn't reveal the framework either.
Route::get('/up', function () {
    try {
        DB::select('select 1');
    } catch (Throwable) {
        return response()->json(['status' => 'down'], 503);
    }

    return response()->json(['status' => 'ok']);
})->name('health');
