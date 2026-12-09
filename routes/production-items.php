<?php

use App\Http\Controllers\Shared\ProductionItemController;
use App\Http\Controllers\Shared\ProductionItemSetupController;
use Illuminate\Support\Facades\Route;

/*
 * Production Item Master. Store, Admin, Management and Merchant can open it
 * (or anyone given production_items.view); creating, editing and the type /
 * category setup each have their own permission. Not under /store, because
 * Merchandising uses it too.
 */
Route::prefix('production-items')
    ->middleware(['auth', 'role_or_perm:store|admin|management|merchant|production_items.view'])
    ->name('production_items.')
    ->group(function () {
        Route::get('/', [ProductionItemController::class, 'index'])->name('index');
        Route::get('/export', [ProductionItemController::class, 'export'])->name('export');
        Route::get('/check', [ProductionItemController::class, 'check'])->name('check');
        Route::get('/search', [ProductionItemController::class, 'search'])->name('search');

        // Approvers (chosen by Admin) approve or return; the controller checks who is one.
        Route::post('/{item}/approve', [ProductionItemController::class, 'approve'])->name('approve');
        Route::post('/{item}/return', [ProductionItemController::class, 'sendBack'])->name('return');
        Route::post('/{item}/store-verify', [ProductionItemController::class, 'storeVerify'])->middleware('can:production_items.store_verify')->name('store_verify');

        Route::middleware('can:production_items.setup')->group(function () {
            Route::get('/setup', [ProductionItemSetupController::class, 'index'])->name('setup');
            Route::post('/setup/types', [ProductionItemSetupController::class, 'storeType'])->name('setup.types.store');
            Route::put('/setup/types/{type}', [ProductionItemSetupController::class, 'updateType'])->name('setup.types.update');
            Route::post('/setup/categories', [ProductionItemSetupController::class, 'storeCategory'])->name('setup.categories.store');
            Route::put('/setup/categories/{category}', [ProductionItemSetupController::class, 'updateCategory'])->name('setup.categories.update');
            Route::post('/setup/approvers', [ProductionItemSetupController::class, 'storeApprover'])->name('setup.approvers.store');
            Route::delete('/setup/approvers/{approver}', [ProductionItemSetupController::class, 'destroyApprover'])->name('setup.approvers.destroy');
        });

        Route::middleware('can:production_items.create')->group(function () {
            Route::get('/create', [ProductionItemController::class, 'create'])->name('create');
            Route::post('/', [ProductionItemController::class, 'store'])->name('store');
            Route::get('/template', [ProductionItemController::class, 'template'])->name('template');
            Route::post('/import', [ProductionItemController::class, 'import'])->name('import');
        });

        Route::middleware('can:production_items.edit')->group(function () {
            Route::get('/{item}/edit', [ProductionItemController::class, 'edit'])->name('edit');
            Route::put('/{item}', [ProductionItemController::class, 'update'])->name('update');
            Route::post('/{item}/toggle', [ProductionItemController::class, 'toggle'])->name('toggle');
        });
    });
