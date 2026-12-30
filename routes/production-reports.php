<?php

use App\Http\Controllers\Production\ProductionQualityShipmentController as Q;
use App\Http\Controllers\Production\ProductionReportController;
use App\Http\Middleware\EnsureProductionManualEntry as ManualEntry;
use Illuminate\Support\Facades\Route;

/*
 * Production Reports (Line Plan, DPR). Every screen has its own permission so
 * Admin can give a person only what they need from Admin > Users > Permissions
 * (module "Production Reports"). Admin passes every check through Gate::before.
 *
 * The hand-entry routes carry the ManualEntry middleware: they are closed while
 * config production.manual_entry is off (Excel upload only).
 */
Route::prefix('production-reports')
    ->middleware(['auth'])
    ->name('production_reports.')
    ->group(function () {
        Route::middleware('can:production_reports.view')->group(function () {
            Route::get('/', [\App\Http\Controllers\Production\ProductionOverviewController::class, 'index'])->name('index');
            Route::get('/days', [\App\Http\Controllers\Production\ProductionOverviewController::class, 'days'])->name('days');
            Route::get('/sewing', [ProductionReportController::class, 'index'])->name('production');
            Route::get('/export', [ProductionReportController::class, 'export'])->middleware('can:production_reports.dashboard.export')->name('export');
        });

        Route::middleware('can:production_reports.line_plan.view')->group(function () {
            Route::get('/line-plan', [ProductionReportController::class, 'plan'])->name('plan');
            Route::middleware('can:production_reports.line_plan.create')->group(function () {
                Route::post('/line-plan', [ProductionReportController::class, 'planStore'])->middleware(ManualEntry::class.':line_plan')->name('plan.store');
                Route::delete('/line-plan/{plan}', [ProductionReportController::class, 'planDestroy'])->name('plan.destroy');
                Route::post('/line-plan/off-days', [ProductionReportController::class, 'offDayStore'])->name('off_days.store');
                Route::delete('/line-plan/off-days/{offDay}', [ProductionReportController::class, 'offDayDestroy'])->name('off_days.destroy');
                Route::post('/line-plan/duty-days', [ProductionReportController::class, 'dutyDayStore'])->name('duty_days.store');
                Route::delete('/line-plan/duty-days/{dutyDay}', [ProductionReportController::class, 'dutyDayDestroy'])->name('duty_days.destroy');
            });
        });

        Route::middleware(['can:production_reports.dpr.view', ManualEntry::class.':dpr'])->group(function () {
            Route::get('/entry', [ProductionReportController::class, 'entry'])->name('entry');
            Route::post('/entry', [ProductionReportController::class, 'entryStore'])->middleware('can:production_reports.dpr.create')->name('entry.store');
            Route::post('/entry/approve', [ProductionReportController::class, 'entryApprove'])->middleware('can:production_reports.dpr.approve')->name('entry.approve');
        });

        Route::middleware('can:production_reports.dhu.view')->group(function () {
            Route::get('/dhu', [Q::class, 'dhu'])->name('dhu');
            Route::get('/dhu/entry', [Q::class, 'dhuEntry'])->middleware(ManualEntry::class.':dhu')->name('dhu.entry');
            Route::post('/dhu/entry', [Q::class, 'dhuEntryStore'])->middleware(['can:production_reports.dhu.create', ManualEntry::class.':dhu'])->name('dhu.entry.store');
            Route::post('/dhu/entry/approve', [Q::class, 'dhuEntryApprove'])->middleware(['can:production_reports.dhu.approve', ManualEntry::class.':dhu'])->name('dhu.entry.approve');
        });

        Route::middleware('can:production_reports.shipment.view')->group(function () {
            Route::get('/shipment', [Q::class, 'shipment'])->name('shipment');
            Route::middleware('can:production_reports.shipment.create')->group(function () {
                Route::post('/shipment', [Q::class, 'shipmentStore'])->middleware(ManualEntry::class.':shipment')->name('shipment.store');
                Route::delete('/shipment/{row}', [Q::class, 'shipmentDestroy'])->name('shipment.destroy');
            });
        });

        Route::get('/machine-efficiency', [\App\Http\Controllers\Production\ProductionOverviewController::class, 'machine'])->middleware('can:production_reports.machine.view')->name('machine');

        Route::middleware('can:production_reports.mail.manage')->prefix('mail')->name('mail.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Production\ProductionMailController::class, 'index'])->name('index');
            Route::post('/recipients', [\App\Http\Controllers\Production\ProductionMailController::class, 'store'])->name('store');
            Route::post('/recipients/bulk', [\App\Http\Controllers\Production\ProductionMailController::class, 'bulk'])->name('bulk');
            Route::patch('/recipients/{recipient}', [\App\Http\Controllers\Production\ProductionMailController::class, 'update'])->name('update');
            Route::post('/responsibles', [\App\Http\Controllers\Production\ProductionMailController::class, 'responsibles'])->name('responsibles');
            Route::post('/settings', [\App\Http\Controllers\Production\ProductionMailController::class, 'settings'])->name('settings');
        });

        Route::post('/mail/send', [ProductionReportController::class, 'mailSend'])->middleware('can:production_reports.mail.send')->name('mail.send');

        // Upload Excel: the all-types right or an entry right for one type; the
        // controller then checks the type of each file (ProductionReportUpload::allowedTypes).
        Route::middleware('can:production_reports.upload.any')->group(function () {
            Route::get('/upload', [ProductionReportController::class, 'upload'])->name('upload');
            Route::post('/upload', [ProductionReportController::class, 'uploadStore'])->name('upload.store');
            Route::post('/upload/{upload}/confirm', [ProductionReportController::class, 'uploadConfirm'])->name('upload.confirm');
            Route::post('/upload/{upload}/cancel', [ProductionReportController::class, 'uploadCancel'])->name('upload.cancel');
        });
    });
