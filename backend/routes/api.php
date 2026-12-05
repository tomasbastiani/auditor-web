<?php

use App\Http\Controllers\Api\AgencyController;
use App\Http\Controllers\Api\AuditController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\FindingController;
use App\Http\Controllers\Api\FindingTypeController;
use App\Http\Controllers\Api\ProspectController;
use App\Http\Controllers\Api\PublicReportController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SiteController;
use App\Http\Controllers\Api\UserController;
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

    // Logo de la agencia (público: va en el informe compartido)
    Route::get('/public/agencies/{slug}/logo', [AgencyController::class, 'logo']);

    // Informe compartido por link (solo lectura)
    Route::middleware('throttle:60,1')->group(function () {
        Route::get('/public/reports/{token}', [PublicReportController::class, 'show']);
        Route::get('/public/reports/{token}/screenshots/{device}', [PublicReportController::class, 'screenshot']);
    });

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
        Route::get('/audits/{audit}/compare/{other}', [ReportController::class, 'compare']);
        Route::post('/audits/{audit}/report/pdf', [ReportController::class, 'generatePdf'])->middleware('throttle:10,1');
        Route::get('/audits/{audit}/report/pdf', [ReportController::class, 'downloadPdf']);
        Route::post('/audits/{audit}/share', [ReportController::class, 'share']);
        Route::delete('/audits/{audit}/share', [ReportController::class, 'revoke']);
        Route::get('/dashboard', DashboardController::class);
        Route::patch('/findings/{finding}', [FindingController::class, 'update']);

        // Agencia (solo owner)
        Route::middleware('role:owner')->group(function () {
            Route::get('/agency', [AgencyController::class, 'show']);
            Route::put('/agency', [AgencyController::class, 'update']);
            Route::post('/agency/logo', [AgencyController::class, 'uploadLogo']);
            Route::delete('/agency/logo', [AgencyController::class, 'deleteLogo']);
            Route::apiResource('users', UserController::class)->except('show');
            Route::get('/finding-types', [FindingTypeController::class, 'index']);
            Route::put('/finding-types/{findingType}', [FindingTypeController::class, 'update']);
        });
    });
});
