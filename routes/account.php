<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Account\DashboardController;
use App\Http\Controllers\Account\WorkspaceController;
use App\Http\Controllers\Account\PaymentController;

Route::prefix('account')
    ->middleware(['auth', 'role:account'])
    ->name('account.')
    ->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/workspace', [WorkspaceController::class, 'index'])->name('workspace');

        Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::post('/payments/{paymentRequest}/record', [PaymentController::class, 'record'])->name('payments.record');
    });

// The payment tracker, the back-to-back limit dashboard and the SC/LC list. Accounts, Admin and
// Management may open them; only Accounts and Admin may change anything (checked in the controllers).
Route::prefix('account')
    ->middleware(['auth', 'role:account,admin,management'])
    ->name('account.')
    ->group(function () {
        Route::get('/tracker', [\App\Http\Controllers\Account\PaymentTrackerController::class, 'tracker'])->name('tracker');
        Route::get('/tracker/export', [\App\Http\Controllers\Account\PaymentTrackerController::class, 'trackerExport'])->name('tracker.export');
        Route::post('/tracker/details', [\App\Http\Controllers\Account\PaymentTrackerController::class, 'saveDetails'])->name('tracker.details');
        Route::get('/b2b', [\App\Http\Controllers\Account\PaymentTrackerController::class, 'b2b'])->name('b2b');
        Route::get('/b2b/export', [\App\Http\Controllers\Account\PaymentTrackerController::class, 'b2bExport'])->name('b2b.export');
        Route::get('/contracts', [\App\Http\Controllers\Account\SalesContractController::class, 'index'])->name('contracts.index');
        Route::post('/contracts', [\App\Http\Controllers\Account\SalesContractController::class, 'save'])->name('contracts.save');
        Route::post('/contracts/import', [\App\Http\Controllers\Account\SalesContractController::class, 'import'])->name('contracts.import');
        Route::delete('/contracts/{contract}', [\App\Http\Controllers\Account\SalesContractController::class, 'destroy'])->name('contracts.destroy');
    });
