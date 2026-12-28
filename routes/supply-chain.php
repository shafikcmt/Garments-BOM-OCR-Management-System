<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\SupplyChain\DashboardController;
use App\Http\Controllers\SupplyChain\WorkspaceController;
use App\Http\Controllers\SupplyChain\BookingController;
use App\Http\Controllers\SupplyChain\PaymentRequestController;
use App\Http\Controllers\SupplyChain\SentEmailController;
use App\Http\Controllers\SupplyChain\ReportController;

// Supply Chain reports — read-only summaries of this department's columns.
// Kept in their own group because they are shared with Admin / Management,
// while the main supply chain group below stays supply_chain-only. The download
// routes re-check the role in ReportController.
// Supplier delivery follow-up: promised date against what arrived, per PO and
// supplier. Read-only, shared with Admin and Management; buyer-scoped in the
// controller.
Route::get('supply-chain/supplier-delivery', [\App\Http\Controllers\SupplyChain\SupplierDeliveryController::class, 'index'])
    ->middleware(['auth', 'role:supply_chain,admin,management'])
    ->name('supply_chain.supplier_delivery');

Route::prefix('supply-chain/reports')
    ->middleware(['auth', 'role:supply_chain,admin,management'])
    ->name('supply_chain.reports.')
    ->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/pdf', [ReportController::class, 'pdf'])->name('pdf');
        Route::get('/excel', [ReportController::class, 'excel'])->name('excel');
    });

Route::prefix('supply-chain')
    ->middleware(['auth', 'role:supply_chain'])
    ->name('supply_chain.')
    ->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/workspace', [WorkspaceController::class, 'index'])->name('workspace');

        Route::get('/sent-emails', [SentEmailController::class, 'index'])->name('sent_emails.index');


        Route::get('/payment-requests', [PaymentRequestController::class, 'index'])->name('payment_requests.index');
        Route::get('/payment-requests/create', [PaymentRequestController::class, 'create'])->name('payment_requests.create');
        Route::get('/payment-requests/preview', [PaymentRequestController::class, 'preview'])->name('payment_requests.preview');
        // Print several existing PRAs as one sheet (read-only). Declared before the
        // {paymentRequest} routes so "combined" is never read as an id.
        Route::get('/payment-requests/combined', [PaymentRequestController::class, 'combined'])->name('payment_requests.combined');
        Route::get('/payment-requests/combined/pdf', [PaymentRequestController::class, 'combinedPdf'])->name('payment_requests.combined_pdf');
        Route::get('/payment-requests/combined/excel', [PaymentRequestController::class, 'combinedExcel'])->name('payment_requests.combined_excel');
        Route::post('/payment-requests', [PaymentRequestController::class, 'store'])->name('payment_requests.store');
        Route::get('/payment-requests/my-status', [PaymentRequestController::class, 'myStatus'])->name('payment_requests.my_status');
        Route::post('/payment-requests/{paymentRequest}/resubmit', [PaymentRequestController::class, 'resubmit'])->name('payment_requests.resubmit');
        // Take lines (e.g. one vendor's) off a PRA, or cancel the whole PRA.
        Route::post('/payment-requests/{paymentRequest}/remove-lines', [PaymentRequestController::class, 'removeLines'])->name('payment_requests.remove_lines');
        Route::post('/payment-requests/{paymentRequest}/cancel', [PaymentRequestController::class, 'cancel'])->name('payment_requests.cancel');
        Route::get('/payment-requests/{paymentRequest}', [PaymentRequestController::class, 'show'])->name('payment_requests.show');
        Route::get('/payment-requests/{paymentRequest}/download-pdf', [PaymentRequestController::class, 'downloadPdf'])->name('payment_requests.download_pdf');
        Route::get('/payment-requests/{paymentRequest}/download-excel', [PaymentRequestController::class, 'downloadExcel'])->name('payment_requests.download_excel');
        Route::post('/payment-requests/{paymentRequest}/email', [PaymentRequestController::class, 'sendEmail'])->name('payment_requests.email');

        Route::get('/booking-generate', [BookingController::class, 'index'])->name('bookings.index');
        Route::get('/booking-generate/data', [BookingController::class, 'data'])->name('bookings.data');
        Route::get('/destinations', [\App\Http\Controllers\SupplyChain\BookingDestinationController::class, 'index'])->name('destinations.index');
        Route::post('/destinations', [\App\Http\Controllers\SupplyChain\BookingDestinationController::class, 'store'])->name('destinations.store');
        Route::put('/destinations/{destination}', [\App\Http\Controllers\SupplyChain\BookingDestinationController::class, 'update'])->name('destinations.update');
        Route::delete('/destinations/{destination}', [\App\Http\Controllers\SupplyChain\BookingDestinationController::class, 'destroy'])->name('destinations.destroy');
        Route::get('/format-profiles', [\App\Http\Controllers\SupplyChain\BookingFormatProfileController::class, 'index'])->name('format_profiles.index');
        Route::post('/format-profiles', [\App\Http\Controllers\SupplyChain\BookingFormatProfileController::class, 'store'])->name('format_profiles.store');
        Route::put('/format-profiles/{profile}', [\App\Http\Controllers\SupplyChain\BookingFormatProfileController::class, 'update'])->name('format_profiles.update');
        Route::delete('/format-profiles/{profile}', [\App\Http\Controllers\SupplyChain\BookingFormatProfileController::class, 'destroy'])->name('format_profiles.destroy');
        Route::post('/booking-generate/destinations', [BookingController::class, 'storeDestination'])->name('bookings.destinations.store');
        Route::post('/booking-generate/draft', [BookingController::class, 'saveDraft'])->name('bookings.draft.save');
        Route::post('/booking-generate/draft/discard', [BookingController::class, 'discardDraft'])->name('bookings.draft.discard');
        Route::post('/booking-generate/bulk-preview', [BookingController::class, 'bulkPreview'])->name('bookings.bulk_preview');
        Route::post('/booking-generate/bulk-generate', [BookingController::class, 'bulkGenerate'])->name('bookings.bulk_generate');
        Route::post('/booking-generate/batch-preview', [BookingController::class, 'batchPreview'])->name('bookings.batch_preview');
        Route::post('/booking-generate/batch-generate', [BookingController::class, 'batchGenerate'])->name('bookings.batch_generate');
        Route::post('/booking-generate/bulk-complete', [BookingController::class, 'bulkComplete'])->name('bookings.bulk_complete');
        Route::post('/booking-generate/release-rows', [BookingController::class, 'releaseRows'])->name('bookings.release_rows');
        Route::post('/booking-generate/{excelRow}/preview', [BookingController::class, 'preview'])->name('bookings.preview');
        Route::post('/booking-generate/{excelRow}', [BookingController::class, 'generate'])->name('bookings.generate');
        Route::post('/booking-generate/po/{bookingPo}/regenerate-preview', [BookingController::class, 'regeneratePreview'])->name('bookings.regenerate_preview');
        Route::post('/booking-generate/po/{bookingPo}/regenerate', [BookingController::class, 'regenerate'])->name('bookings.regenerate');
        Route::get('/booking-generate/po/{bookingPo}', [BookingController::class, 'show'])->name('bookings.show');
        Route::put('/booking-generate/po/{bookingPo}', [BookingController::class, 'update'])->name('bookings.update');
        Route::post('/booking-generate/po/{bookingPo}/complete', [BookingController::class, 'complete'])->name('bookings.complete');
        Route::get('/booking-generate/po/{bookingPo}/print', [BookingController::class, 'print'])->name('bookings.print');
        Route::get('/booking-generate/po/{bookingPo}/download', [BookingController::class, 'download'])->name('bookings.download');
        Route::get('/booking-generate/po/{bookingPo}/download-excel', [BookingController::class, 'downloadExcel'])->name('bookings.download_excel');
        Route::post('/booking-generate/po/{bookingPo}/email', [BookingController::class, 'sendEmail'])->name('bookings.email');
    });
