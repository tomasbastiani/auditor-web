<?php

use App\Http\Controllers\Api\AuditController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ProspectController;
use App\Http\Controllers\Api\SiteController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 — Auditor Web
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {
    Route::get('/health', fn () => response()->json(['ok' => true, 'app' => config('app.name')]));

    // Autenticación
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:20,1');

    // Capturas por URL firmada y temporal (las <img> no pueden mandar el token)
    Route::get('/audits/{audit}/screenshots/{device}', [AuditController::class, 'screenshot'])
        ->whereIn('device', ['desktop', 'mobile'])
        ->middleware('signed:relative')
        ->name('audits.screenshot');

    Route::middleware(['auth:sanctum', 'agency'])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);

        // Trabajo diario (owner y member)
        Route::apiResource('prospects', ProspectController::class);
        Route::apiResource('sites', SiteController::class);
        Route::post('/sites/{site}/audits', [AuditController::class, 'storeForSite'])->middleware('throttle:30,1');
        Route::get('/audits', [AuditController::class, 'index']);
        Route::post('/audits', [AuditController::class, 'store'])->middleware('throttle:30,1');
        Route::get('/audits/{audit}', [AuditController::class, 'show']);
        Route::post('/audits/{audit}/retry', [AuditController::class, 'retry']);
    });
});
