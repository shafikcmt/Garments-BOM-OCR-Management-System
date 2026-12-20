<?php

use App\Http\Controllers\Production\ProductionReportController;
use Illuminate\Support\Facades\Route;

/*
 * Production Reports (Line Plan, DPR). Every screen has its own permission so
 * Admin can give a person only what they need from Admin > Users > Permissions
 * (module "Production Reports"). Admin passes every check through Gate::before.
 */
Route::prefix('production-reports')
    ->middleware(['auth'])
    ->name('production_reports.')
    ->group(function () {
        Route::middleware('can:production_reports.view')->group(function () {
            Route::get('/', [ProductionReportController::class, 'index'])->name('index');
            Route::get('/export', [ProductionReportController::class, 'export'])->middleware('can:production_reports.dashboard.export')->name('export');
        });

        Route::middleware('can:production_reports.line_plan.view')->group(function () {
            Route::get('/line-plan', [ProductionReportController::class, 'plan'])->name('plan');
            Route::middleware('can:production_reports.line_plan.create')->group(function () {
                Route::post('/line-plan', [ProductionReportController::class, 'planStore'])->name('plan.store');
                Route::delete('/line-plan/{plan}', [ProductionReportController::class, 'planDestroy'])->name('plan.destroy');
            });
        });

        Route::middleware('can:production_reports.dpr.view')->group(function () {
            Route::get('/entry', [ProductionReportController::class, 'entry'])->name('entry');
            Route::post('/entry', [ProductionReportController::class, 'entryStore'])->middleware('can:production_reports.dpr.create')->name('entry.store');
            Route::post('/entry/approve', [ProductionReportController::class, 'entryApprove'])->middleware('can:production_reports.dpr.approve')->name('entry.approve');
        });

        Route::middleware('can:production_reports.upload.create')->group(function () {
            Route::get('/upload', [ProductionReportController::class, 'upload'])->name('upload');
            Route::post('/upload', [ProductionReportController::class, 'uploadStore'])->name('upload.store');
            Route::post('/upload/{upload}/confirm', [ProductionReportController::class, 'uploadConfirm'])->name('upload.confirm');
            Route::post('/upload/{upload}/cancel', [ProductionReportController::class, 'uploadCancel'])->name('upload.cancel');
        });
    });
