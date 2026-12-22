<?php

use App\Http\Controllers\PoTracking\ExportPoController;
use App\Http\Controllers\PoTracking\ExportPoFileController;
use App\Http\Controllers\PoTracking\ExportPoImportController;
use Illuminate\Support\Facades\Route;

/*
 * PO Tracking: the buyers' export POs and their PDFs. Permission-based, not
 * role-based, so Admin can give it to one person (Admin > Users > Permissions).
 * The controllers also check the buyer.
 */
Route::prefix('po-tracking')
    ->middleware(['auth', 'can:po_tracking.view'])
    ->name('po_tracking.')
    ->group(function () {
        Route::get('/', [ExportPoController::class, 'index'])->name('index');
        Route::get('/export', [ExportPoController::class, 'export'])->middleware('can:po_tracking.export')->name('export');

        Route::get('/files', [ExportPoFileController::class, 'index'])->name('files.index');
        Route::get('/files/{file}/open', [ExportPoFileController::class, 'open'])->name('files.open');
        Route::post('/files', [ExportPoFileController::class, 'store'])->middleware('can:po_tracking.create')->name('files.store');
        Route::middleware('can:po_tracking.edit')->group(function () {
            Route::get('/files/match', [ExportPoFileController::class, 'match'])->name('files.match');
            Route::post('/files/match', [ExportPoFileController::class, 'linkMatches'])->name('files.match.save');
            Route::post('/{po}/pdf', [ExportPoFileController::class, 'attach'])->whereNumber('po')->middleware('can:po_tracking.create')->name('files.attach');
            Route::delete('/{po}/pdf/{file}', [ExportPoFileController::class, 'detach'])->whereNumber('po')->name('files.detach');
        });
        Route::post('/files/{file}/link', [ExportPoFileController::class, 'link'])->middleware('can:po_tracking.edit')->name('files.link');
        Route::delete('/files/{file}', [ExportPoFileController::class, 'destroy'])->name('files.destroy');

        Route::middleware('can:po_tracking.create')->group(function () {
            Route::get('/create', [ExportPoController::class, 'create'])->name('create');
            Route::post('/', [ExportPoController::class, 'store'])->name('store');

            Route::get('/import', [ExportPoImportController::class, 'index'])->name('import.index');
            Route::post('/import', [ExportPoImportController::class, 'upload'])->name('import.upload');
            Route::post('/import/save', [ExportPoImportController::class, 'save'])->name('import.save');
            Route::delete('/import', [ExportPoImportController::class, 'cancel'])->name('import.cancel');
            Route::delete('/import/{batch}', [ExportPoImportController::class, 'undo'])->name('import.undo');
        });
        Route::middleware('can:po_tracking.edit')->group(function () {
            Route::get('/{po}/edit', [ExportPoController::class, 'edit'])->whereNumber('po')->name('edit');
            Route::put('/{po}', [ExportPoController::class, 'update'])->whereNumber('po')->name('update');
        });
        Route::get('/{po}', [ExportPoController::class, 'show'])->whereNumber('po')->name('show');
        Route::delete('/{po}', [ExportPoController::class, 'destroy'])->whereNumber('po')->middleware('can:po_tracking.delete')->name('destroy');
    });
