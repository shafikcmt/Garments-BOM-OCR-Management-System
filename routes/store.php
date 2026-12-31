<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Store\DashboardController;
use App\Http\Controllers\Store\MaterialDashboardController;
use App\Http\Controllers\Store\WorkspaceController;
use App\Http\Controllers\Store\StockItemController;
use App\Http\Controllers\Store\StockPurchaseController;
use App\Http\Controllers\Store\StockIssueController;
use App\Http\Controllers\Store\GeneralStockLedgerController;
use App\Http\Controllers\Store\StockReferenceImportController;
use App\Http\Controllers\Store\IssueSetupController;
use App\Http\Controllers\Store\PurchaseSetupController;
use App\Http\Controllers\Store\StockSetupController;
use App\Http\Controllers\Store\PurchaseRequisitionController;
use App\Http\Controllers\Store\CategorySummaryController;
use App\Http\Controllers\Store\MonthlyRequisitionReportController;
use App\Http\Controllers\Store\RequirementVsIssueController;
use App\Http\Controllers\Store\StockSummaryController;
use App\Http\Controllers\Store\ReceivingReportController;
use App\Http\Controllers\Store\IssueReportController;
use App\Http\Controllers\Store\MaterialReceivingController;
use App\Http\Controllers\Store\MaterialBulkIssueController;
use App\Http\Controllers\Store\MaterialRequisitionController;
use App\Http\Controllers\Store\MaterialStockLedgerController;
use App\Http\Controllers\Store\ReportController;
use App\Http\Controllers\Store\BillTrackerController;
use App\Http\Controllers\Store\PurchaseQueueController;
use App\Http\Controllers\Store\ComparativeStatementController;
use App\Http\Controllers\Store\InternalPurchaseOrderController;
use App\Http\Controllers\Store\ReceivingPoLookupController;

// Store reports — read-only summaries. Kept in their own group because they are
// shared with Admin / Management (full access) and Merchant (preview only, the
// download routes re-check the role in ReportController). The main store group
// below keeps its original store-only access.
Route::prefix('store/reports')
    ->middleware(['auth', 'role:store,admin,management,merchant'])
    ->name('store.reports.')
    ->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/pdf', [ReportController::class, 'pdf'])->name('pdf');
        Route::get('/excel', [ReportController::class, 'excel'])->name('excel');
    });

/*
 * Phase 3 — the store guards accept a PERMISSION as well as a role.
 *
 * role_or_perm passes when the user holds ANY of the listed roles OR any of the
 * listed permissions. The three roles that could reach these screens yesterday
 * are still listed first and still pass exactly as before, so this step cannot
 * take access from anyone; it only opens a second door for a role that holds
 * the permission but is not one of those three. That is what makes a narrow
 * role — one scoped to General Stock only, say — possible at all: until now a
 * user who was not store, admin or management was refused at the door however
 * many permissions they held.
 *
 * The guards are module-level: General Stock and Buyer / Style Stock can now be
 * granted independently of each other, which is the split the business asked
 * for. Section-level guards (Issues without Receiving) are the next step and
 * need the route order left alone, so they are deliberately not done here.
 *
 * Phase 4 removes the role names, at which point these become permission-only.
 * Not before every module runs on this and has been verified.
 */

// Entry to the store area. Wide on purpose: it only has to admit somebody as
// far as the dashboard, and the module guards below decide what they can then
// open. A user holding any single General Stock or Buyer/Style permission gets
// a landing page rather than a 403 with nowhere to go.
$storeEntry = 'role_or_perm:store|admin|management'
    .'|store.stock_report.view|store.items.view|store.receiving.view'
    .'|store.issues.view|store.requisition.view|store.setup.view'
    .'|store.purchase_cs.view|store.purchase_po.view'
    .'|material.closing_stock.view|material.receiving.view'
    .'|material.bulk_issue.view|material.requisitions.view';

// Module A — General Stock. The outer gate: holding ANY General Stock
// permission gets you into the module, and the section guards below decide
// which of its screens you can actually open.
$generalStock = 'role_or_perm:store|admin|management'
    .'|store.stock_report.view|store.items.view|store.receiving.view'
    .'|store.issues.view|store.requisition.view|store.setup.view';

// The General Stock DASHBOARD, as opposed to the module: every General Stock
// permission except the requisition one. Purchase Requisition is the one
// screen a person outside the Store can be given — a department clerk, or the
// requisition_raiser role — and the dashboard is the Store's own stock
// position, which is not theirs to read. Their landing page is the requisition
// list instead (see /dashboard in routes/web.php). Everyone who could open the
// dashboard on any other right still can.
$generalStockDashboard = 'role_or_perm:store|admin|management'
    .'|store.stock_report.view|store.items.view|store.receiving.view'
    .'|store.issues.view|store.setup.view|store.purchase_cs.view|store.purchase_po.view';

/*
 * Section guards inside General Stock.
 *
 * The module gate above cannot tell Issues from Receiving, so a user granted
 * one was given both. These separate them: each run of routes is wrapped in the
 * guard for the section it belongs to, and a user reaches only the sections
 * they hold a permission for.
 *
 * The three roles are still listed on every one of them, so store, admin and
 * management pass exactly as before and nothing narrows for anyone who has
 * access today. What changes is that a NEW user can now be given
 * store.issues.view alone and get Issues without Receiving.
 *
 * ROUTE ORDER IS UNCHANGED. Wrapping a run in a group does not move it —
 * Laravel registers routes in declaration order either way — so every ordering
 * rule the comments below describe still holds. Setup is declared in three
 * separate runs with Items between them; they are deliberately left where they
 * are and given three groups rather than being gathered into one, because
 * gathering them would be a genuine reorder for no benefit.
 *
 * These decide whether a section can be OPENED. What may then be done inside it
 * is the action guards below (create) and AuthorizesStoreCorrections in the
 * controllers (edit / delete).
 */
$secStockReport = 'role_or_perm:store|admin|management|store.stock_report.view';
$secSetup = 'role_or_perm:store|admin|management|store.setup.view';
$secItems = 'role_or_perm:store|admin|management|store.items.view';
$secReceiving = 'role_or_perm:store|admin|management|store.receiving.view';
$secIssues = 'role_or_perm:store|admin|management|store.issues.view';
$secRequisition = 'role_or_perm:store|admin|management|store.requisition.view';

/*
 * Action guards, for the routes that CREATE a record.
 *
 * Edit and delete were already covered, one layer down: every General Stock
 * controller uses AuthorizesStoreCorrections, which refuses a change to an
 * existing record without store.edit / store.delete. Creation had no check at
 * anything — reaching a section was enough to post a new record into it — so
 * this is the half that was missing.
 *
 * Roles are still listed first, so store, admin and management create exactly
 * what they could create before. The guard bites only for a user who was let
 * into a section by a view permission alone.
 */
$act = fn (string $permission) => 'role_or_perm:store|admin|management|'.$permission;

// Module B — Buyer / Style Stock. Bulk Issuing has its own group further down.
$materialStock = 'role_or_perm:store|admin|management'
    .'|material.closing_stock.view|material.receiving.view|material.requisitions.view';

// Admin and Management are included alongside Store for the same reason the
// bulk-issue group below already includes them: corrections are their
// responsibility, so they have to be able to OPEN the screen that carries the
// record. Reaching a screen is not the same as being able to change it — every
// edit/delete action inside still requires the store.edit / store.delete
// permission, which Store does not hold.
/*
 * Workspace.
 *
 * Deliberately OUTSIDE the store entry group below. That guard asks whether
 * somebody may enter the Store area at all, and any single General Stock
 * permission satisfies it — which is how a Store — General Stock user came to
 * open BOM files nobody had decided they should see. Workspace asks its own
 * question now, and store.workspace.view is the only answer to it.
 *
 * `can:` rather than the project's usual role_or_perm: this one is a
 * permission and nothing else, no role names admitted. It routes through the
 * Gate, so Gate::before keeps super admin working, and the store and
 * management roles reach it by carrying the permission in their bundle rather
 * than by being named here.
 *
 * Granting it per user is the Additional Permissions matrix's job, on the user
 * edit screen, where it appears under General Stock / Workspace like any other
 * permission. It briefly had a screen of its own; one permission did not
 * justify a second place to look, a second menu item and a second set of
 * guard rails to keep in step with the first.
 */
Route::prefix('store')
    ->middleware(['auth'])
    ->name('store.')
    ->group(function () {
        Route::get('/workspace', [WorkspaceController::class, 'index'])
            ->middleware('can:store.workspace.view')
            ->name('workspace');
    });

Route::prefix('store')
    ->middleware(['auth', $storeEntry])
    ->name('store.')
    ->group(function () use ($generalStock, $generalStockDashboard, $materialStock, $secStockReport, $secSetup, $secItems, $secReceiving, $secIssues, $secRequisition, $act) {
        // The dashboard is General Stock's own now, so it sits behind that
        // module's guard rather than the area-wide one. A Buyer / Style user
        // is sent to their own dashboard instead — see the resolver on
        // /dashboard in routes/web.php. A requisition-only user is refused
        // here and lands on the requisition list instead.
        Route::get('/dashboard', [DashboardController::class, 'index'])
            ->middleware($generalStockDashboard)
            ->name('dashboard');

        // --- Module A: General Stock (non-BOM) ---
        Route::prefix('stock')->middleware($generalStock)->name('stock.')->group(function () use ($secStockReport, $secSetup, $secItems, $secReceiving, $secIssues, $secRequisition, $act) {
            // PO List: read-only view of issued purchase orders for Store (no edit / delete).
            Route::middleware($secReceiving)->group(function () {
                Route::get('/pos', [\App\Http\Controllers\Store\StockPurchaseOrderListController::class, 'index'])->name('pos.index');
                Route::get('/pos/{order}', [\App\Http\Controllers\Store\StockPurchaseOrderListController::class, 'show'])->whereNumber('order')->name('pos.show');
                Route::get('/pos/{order}/pdf', [\App\Http\Controllers\Store\StockPurchaseOrderListController::class, 'pdf'])->whereNumber('order')->name('pos.pdf');
                Route::get('/pos/{order}/excel', [\App\Http\Controllers\Store\StockPurchaseOrderListController::class, 'excel'])->whereNumber('order')->name('pos.excel');
            });

            // Consumable Stock Report. PDF/Excel take the same query string as
            // the screen, so a download always matches what was previewed.
            Route::middleware($secStockReport)->group(function () {
                Route::get('/ledger', [GeneralStockLedgerController::class, 'index'])->name('ledger');
                Route::get('/ledger/pdf', [GeneralStockLedgerController::class, 'pdf'])->name('ledger.pdf');
                Route::get('/ledger/excel', [GeneralStockLedgerController::class, 'excel'])->name('ledger.excel');

                // All three Store reports as one workbook. It sits behind this
                // section's guard like the rest of the screen, and then decides
                // per sheet: the Receiving and Issue tabs are built only for a
                // user who satisfies THEIR sections' rules, so this route can
                // never become a way around store.receiving.view or
                // store.issues.view. That check is in the controller, on the
                // data — hiding the button would not be a guard.
                Route::get('/ledger/excel-all', [GeneralStockLedgerController::class, 'excelAll'])->name('ledger.excel.all');

                // Backfilling Unit Price and the two reference dates for items
                // carried over from the Excel sheets. Guarded on the correction
                // right inside StockReferenceImportController rather than here,
                // because this section's route middleware admits read-only
                // viewers of the report too — the same reasoning the Unit Price
                // import uses. Two steps: preview reads and writes nothing,
                // apply writes a plan somebody has already seen.
                Route::get('/ledger/import/template', [StockReferenceImportController::class, 'template'])->name('ledger.import.template');
                Route::post('/ledger/import', [StockReferenceImportController::class, 'preview'])->name('ledger.import.preview');
                Route::post('/ledger/import/apply', [StockReferenceImportController::class, 'apply'])->name('ledger.import.apply');
            });

            // Master Setup — one screen for every General Stock master list.
            // Composes only: each form on it still posts to the Purchase Setup
            // or Issue Setup routes below, which are unchanged.
            Route::middleware($secSetup)->group(function () {
                Route::get('/setup', [StockSetupController::class, 'index'])->name('setup');
            });

            // Issue Setup masters: Indent Section / Indent Person / Approved By
            // / Category. {type} is whitelisted inside IssueSetupController.
            //
            // The index now lives on Master Setup; this redirect keeps old
            // bookmarks and any link still pointing here working.
            Route::middleware($secSetup)->group(function () {
            Route::get('/issue-setup', fn () => redirect()->route('store.stock.setup', ['tab' => 'sections']))
                ->name('issue-setup.index');
            // Blank sample template, one per master type.
            Route::get('/issue-setup/{type}/template', [IssueSetupController::class, 'template'])->name('issue-setup.template');
            Route::post('/issue-setup/{type}', [IssueSetupController::class, 'store'])->name('issue-setup.store');
            Route::post('/issue-setup/{type}/bulk', [IssueSetupController::class, 'bulk'])->name('issue-setup.bulk');
            Route::delete('/issue-setup/{type}/bulk-delete', [IssueSetupController::class, 'bulkDestroy'])->name('issue-setup.bulk-delete');
            Route::put('/issue-setup/{type}/{id}', [IssueSetupController::class, 'update'])->name('issue-setup.update');
            Route::delete('/issue-setup/{type}/{id}', [IssueSetupController::class, 'destroy'])->name('issue-setup.destroy');
            });

            Route::middleware($secItems)->group(function () use ($act) {
            Route::get('/items', [StockItemController::class, 'index'])->name('items.index');
            // Bulk item upload + its blank sample template.
            Route::get('/items/template', [StockItemController::class, 'template'])->name('items.template');
            // The current list, for reading and for building a price file.
            // Read-only, so the section's view guard is the right one.
            Route::get('/items/export', [StockItemController::class, 'export'])->name('items.export');
            // Unit Price only. Guarded on the correction right rather than
            // create, because it CHANGES existing items and creates none.
            Route::get('/items/prices/template', [StockItemController::class, 'priceTemplate'])->name('items.prices.template');
            Route::post('/items/prices', [StockItemController::class, 'importPrices'])->name('items.prices.import');
            Route::post('/items/import', [StockItemController::class, 'import'])->middleware($act('store.items.create'))->name('items.import');
            Route::post('/items', [StockItemController::class, 'store'])->middleware($act('store.items.create'))->name('items.store');
            Route::put('/items/{stockItem}', [StockItemController::class, 'update'])->name('items.update');
            // Approval point for new items and UOM clean-up; the controller checks admin / store.items.approve.
            Route::post('/items/{stockItem}/approve', [StockItemController::class, 'approve'])->name('items.approve');
            Route::post('/items/{stockItem}/reject', [StockItemController::class, 'reject'])->name('items.reject');
            Route::post('/items-uom/merge', [StockItemController::class, 'mergeUom'])->name('items.uom.merge');
            Route::delete('/items/{stockItem}', [StockItemController::class, 'destroy'])->name('items.destroy');
            });

            // Purchase Setup — General Stock's own supplier list, behind the
            // Record Purchase supplier dropdown.
            // As with Issue Setup, the index moved to Master Setup and this
            // redirect keeps every existing link and bookmark working.
            Route::middleware($secSetup)->group(function () {
            Route::get('/purchase-setup', fn () => redirect()->route('store.stock.setup', ['tab' => 'suppliers']))
                ->name('purchase-setup.index');
            Route::get('/purchase-setup/template', [PurchaseSetupController::class, 'template'])->name('purchase-setup.template');
            Route::post('/purchase-setup/import', [PurchaseSetupController::class, 'import'])->name('purchase-setup.import');
            Route::post('/purchase-setup', [PurchaseSetupController::class, 'store'])->name('purchase-setup.store');
            // Declared before /{supplier} so "bulk-delete" is never taken for a
            // supplier id by the DELETE route below.
            Route::delete('/purchase-setup/bulk-delete', [PurchaseSetupController::class, 'bulkDestroy'])->name('purchase-setup.bulk-delete');
            // One supplier: contact details and its purchase history. Read-only,
            // so it needs nothing beyond reaching the Setup section. Declared
            // after "template" and "import" so neither is taken for an id.
            Route::get('/purchase-setup/{supplier}', [PurchaseSetupController::class, 'show'])->name('purchase-setup.show');
            Route::put('/purchase-setup/{supplier}', [PurchaseSetupController::class, 'update'])->name('purchase-setup.update');
            Route::delete('/purchase-setup/{supplier}', [PurchaseSetupController::class, 'destroy'])->name('purchase-setup.destroy');
            });

            Route::middleware($secReceiving)->group(function () use ($act) {
            // Bulk receiving upload + its blank sample template. Declared above
            // the model-bound purchase routes so "template" and "import" are
            // never taken for a purchase id.
            Route::get('/purchases/template', [StockPurchaseController::class, 'template'])->name('purchases.template');
            Route::post('/purchases/import', [StockPurchaseController::class, 'import'])->middleware($act('store.receiving.create'))->name('purchases.import');

            // Receiving report — read-only, and declared with the other fixed
            // paths ABOVE the model-bound routes so "report" is never taken for
            // a purchase id. Access is this group's: store, admin, management.
            Route::get('/purchases/report', [ReceivingReportController::class, 'index'])->name('purchases.report');
            Route::get('/purchases/report/pdf', [ReceivingReportController::class, 'pdf'])->name('purchases.report.pdf');
            Route::get('/purchases/report/excel', [ReceivingReportController::class, 'excel'])->name('purchases.report.excel');

            // Read-only: what is already recorded under a challan number. The
            // Record Receiving form calls it as the number is typed, to warn
            // before a delivery is entered twice. Declared above /purchases so
            // the path is not read as a {stockPurchase}.
            Route::get('/purchases/challan-status', [StockPurchaseController::class, 'challanStatus'])->name('purchases.challan-status');

            // Record Receiving "Against PO": find an issued Internal PO and load its
            // lines. Read-only; behind this section's guard, so Store needs no
            // purchasing permission to receive against a PO.
            Route::get('/purchases/po-search', [ReceivingPoLookupController::class, 'search'])->name('purchases.po-search');
            Route::get('/purchases/po/{order}/lines', [ReceivingPoLookupController::class, 'lines'])->name('purchases.po-lines');

            // Half-finished Record Receiving forms. Same guard as recording
            // one, and nothing on this path writes stock.
            Route::post('/purchases/drafts', [StockPurchaseController::class, 'saveDraft'])->middleware($act('store.receiving.create'))->name('purchases.drafts.save');
            Route::post('/purchases/drafts/{storeFormDraft}/resume', [StockPurchaseController::class, 'resumeDraft'])->middleware($act('store.receiving.create'))->name('purchases.drafts.resume');
            Route::delete('/purchases/drafts/{storeFormDraft}', [StockPurchaseController::class, 'destroyDraft'])->middleware($act('store.receiving.create'))->name('purchases.drafts.destroy');

            Route::get('/purchases', [StockPurchaseController::class, 'index'])->name('purchases.index');
            Route::post('/purchases', [StockPurchaseController::class, 'store'])->middleware($act('store.receiving.create'))->name('purchases.store');
            // Correct one line of a recorded receiving. No matching GET, for the
            // reason the issues.update route gives. RV No / Challan No / Challan
            // Date are not accepted here at all — they identify the delivery.
            Route::put('/purchases/{stockPurchase}', [StockPurchaseController::class, 'update'])->name('purchases.update');
            Route::delete('/purchases/{stockPurchase}', [StockPurchaseController::class, 'destroy'])->name('purchases.destroy');
            });

            Route::middleware($secIssues)->group(function () use ($act) {
            // Read-only stock position for one item — the Issue form calls this
            // to warn about low / zero stock before the issue is confirmed.
            Route::get('/issues/item-status/{stockItem}', [StockIssueController::class, 'itemStatus'])->name('issues.item-status');

            // Issues report — read-only, declared above /issues/{stockIssue}
            // for the same reason as the receiving one.
            Route::get('/issues/report', [IssueReportController::class, 'index'])->name('issues.report');
            Route::get('/issues/report/pdf', [IssueReportController::class, 'pdf'])->name('issues.report.pdf');
            Route::get('/issues/report/excel', [IssueReportController::class, 'excel'])->name('issues.report.excel');

            Route::get('/issues', [StockIssueController::class, 'index'])->name('issues.index');
            Route::post('/issues', [StockIssueController::class, 'store'])->middleware($act('store.issues.create'))->name('issues.store');
            // Bulk consumption upload. Guarded exactly as the receiving pair
            // is: the blank template rides the section's own guard, and the
            // upload itself needs the create right, because importing issues
            // is issuing.
            // Half-finished Record Issue forms. Guarded with the create right,
            // because a draft is that same act left half-done — and nothing
            // here writes stock; see the store_form_drafts migration.
            Route::post('/issues/drafts', [StockIssueController::class, 'saveDraft'])->middleware($act('store.issues.create'))->name('issues.drafts.save');
            Route::post('/issues/drafts/{storeFormDraft}/resume', [StockIssueController::class, 'resumeDraft'])->middleware($act('store.issues.create'))->name('issues.drafts.resume');
            Route::delete('/issues/drafts/{storeFormDraft}', [StockIssueController::class, 'destroyDraft'])->middleware($act('store.issues.create'))->name('issues.drafts.destroy');

            Route::get('/issues/template', [StockIssueController::class, 'template'])->name('issues.template');
            Route::post('/issues/import', [StockIssueController::class, 'import'])->middleware($act('store.issues.create'))->name('issues.import');
            // The rows the last import could not take, to fix and upload again.
            // Guarded with create rather than view: it is held in the importing
            // user's own session and is only reachable by whoever just ran the
            // import that produced it.
            Route::get('/issues/import/skipped-rows', [StockIssueController::class, 'skippedRows'])->middleware($act('store.issues.create'))->name('issues.skipped-rows');
            // Closing the notice. POST rather than GET because it changes
            // server state — a GET here would be followed by a link prefetcher
            // and throw the rows away before the user had touched anything.
            Route::post('/issues/import/skipped-rows/dismiss', [StockIssueController::class, 'dismissSkippedRows'])->middleware($act('store.issues.create'))->name('issues.skipped-rows.dismiss');
            // Correct one recorded issue. No matching GET: the form is a modal
            // prefilled from the row already on screen, so an edit page would be
            // an endpoint nothing calls. Gated inside the controller on
            // store.issues.edit / store.edit, the same pair the Delete below
            // uses for its own action.
            Route::put('/issues/{stockIssue}', [StockIssueController::class, 'update'])->name('issues.update');
            Route::delete('/issues/{stockIssue}', [StockIssueController::class, 'destroy'])->name('issues.destroy');
            });

            Route::middleware($secRequisition)->group(function () use ($act) {
            // Purchase Requisition — replaces the hand-kept
            // "Month_Of_<Month>.xlsx" workbook. Single-item and multi-item
            // requisitions are one record type differing by `mode`, so they
            // share every route here.
            //
            // The two read-only lookups are declared BEFORE /{requisition} so
            // "item-snapshot" and "next-number" are never taken for a
            // requisition id by the model-bound routes below.
            Route::get('/requisitions/item-snapshot/{stockItem}', [PurchaseRequisitionController::class, 'itemSnapshot'])
                ->name('requisitions.item-snapshot');
            Route::get('/requisitions/item-snapshots', [PurchaseRequisitionController::class, 'itemSnapshots'])
                ->name('requisitions.item-snapshots');
            Route::get('/requisitions/next-number', [PurchaseRequisitionController::class, 'nextNumber'])
                ->name('requisitions.next-number');

            // Monthly report — every requisition of a month compiled into one
            // list plus per-category groupings, replacing the hand-built
            // "Month_Of_<Month>.xlsx" workbook. Read-only, and declared with
            // the other fixed paths ABOVE /{requisition} so "report" is never
            // taken for a requisition id.
            Route::get('/requisitions/report', [MonthlyRequisitionReportController::class, 'index'])
                ->name('requisitions.report');
            Route::get('/requisitions/report/pdf', [MonthlyRequisitionReportController::class, 'pdf'])
                ->name('requisitions.report.pdf');
            Route::get('/requisitions/report/excel', [MonthlyRequisitionReportController::class, 'excel'])
                ->name('requisitions.report.excel');

            // Category Summary — management's at-a-glance spend by item
            // category, with PDF / Excel. Fixed paths, above /{requisition}.
            Route::get('/requisitions/category-summary', [CategorySummaryController::class, 'index'])->name('requisitions.category-summary');
            Route::get('/requisitions/category-summary/pdf', [CategorySummaryController::class, 'pdf'])->name('requisitions.category-summary.pdf');
            Route::get('/requisitions/category-summary/excel', [CategorySummaryController::class, 'excel'])->name('requisitions.category-summary.excel');

            // Monthly Requisition Window — when a Monthly sheet may be
            // submitted. Admin only (checked in the controller).
            Route::get('/requisitions/monthly-window', [\App\Http\Controllers\Store\RequisitionWindowController::class, 'edit'])->name('requisitions.window.edit');
            Route::post('/requisitions/monthly-window', [\App\Http\Controllers\Store\RequisitionWindowController::class, 'update'])->name('requisitions.window.update');

            // Department Stock — a department's requested and issued, by section
            // and item. The controller limits each person to their department.
            Route::get('/department-stock', [\App\Http\Controllers\Store\DepartmentStockController::class, 'index'])
                ->name('department-stock');

            // Requirement vs Issue — requested against issued, per section
            // and item. The controller checks store.requirement_issue.view
            // (Admin passes it too).
            // Fixed paths, so declared above /{requisition}.
            Route::get('/requisitions/requirement-vs-issue', [RequirementVsIssueController::class, 'index'])
                ->name('requisitions.requirement-vs-issue');
            Route::get('/requisitions/requirement-vs-issue/excel', [RequirementVsIssueController::class, 'excel'])
                ->name('requisitions.requirement-vs-issue.excel');
            Route::get('/requisitions/requirement-vs-issue/pdf', [RequirementVsIssueController::class, 'pdf'])
                ->name('requisitions.requirement-vs-issue.pdf');

            // The Stock Summary card's exports, in the view it shows. Store Head
            // (and Admin) only, checked in the controller like the report above.
            Route::get('/requisitions/stock-summary/excel', [StockSummaryController::class, 'excel'])
                ->name('requisitions.stock-summary.excel');
            Route::get('/requisitions/stock-summary/pdf', [StockSummaryController::class, 'pdf'])
                ->name('requisitions.stock-summary.pdf');

            // The Store's review queue: requisitions the DEPARTMENTS sent in.
            // Declared above /{requisition} so "requested" is never taken for a
            // requisition id. The controller refuses anyone who is not Store,
            // Admin or Management — this is a work queue, not a listing.
            Route::get('/requisitions/requested', [PurchaseRequisitionController::class, 'requested'])
                ->name('requisitions.requested');

            // My Approvals: what waits for this user's action, and (Admin and
            // Management) a read-only list of everything pending. A fixed
            // path, so declared above /{requisition}.
            Route::get('/requisitions/my-approvals', [PurchaseRequisitionController::class, 'myApprovals'])
                ->name('requisitions.my-approvals');

            // The Department Head's queue and decision — a department's sheet
            // passes its head before it reaches the Store. Who the head is
            // comes from Admin > Settings; the controller refuses anyone else
            // per record. Declared above /{requisition} like the other fixed
            // paths.
            Route::get('/requisitions/department-review', [PurchaseRequisitionController::class, 'departmentReview'])
                ->name('requisitions.department-review');
            Route::post('/requisitions/{requisition}/department-approve', [PurchaseRequisitionController::class, 'departmentApprove'])
                ->name('requisitions.department-approve');
            Route::post('/requisitions/{requisition}/department-reject', [PurchaseRequisitionController::class, 'departmentReject'])
                ->name('requisitions.department-reject');

            // Step 4: received department sheets merged into the Store's final
            // sheet. A fixed path, so declared above /{requisition}.
            // Several individual sheets of one section, merged into the oldest
            // at the Store's Received step (My Approvals).
            Route::post('/requisitions/merge-individual', [PurchaseRequisitionController::class, 'mergeIndividual'])
                ->name('requisitions.merge-individual');
            Route::post('/requisitions/merge', [PurchaseRequisitionController::class, 'merge'])
                ->middleware($act('store.requisition.create|store.requisition.final'))->name('requisitions.merge');
            // The review before it: every merged item with its stock, for the
            // Store to keep, reduce or hide before the Final sheet is made.
            Route::get('/requisitions/merge/review', [PurchaseRequisitionController::class, 'mergeReview'])
                ->middleware($act('store.requisition.create|store.requisition.final'))->name('requisitions.merge-review');

            Route::get('/requisitions', [PurchaseRequisitionController::class, 'index'])->name('requisitions.index');
            Route::get('/requisitions/create', [PurchaseRequisitionController::class, 'create'])->middleware($act('store.requisition.create|store.requisition.final'))->name('requisitions.create');
            Route::post('/requisitions', [PurchaseRequisitionController::class, 'store'])->middleware($act('store.requisition.create|store.requisition.final'))->name('requisitions.store');
            Route::get('/requisitions/{requisition}', [PurchaseRequisitionController::class, 'show'])->name('requisitions.show');

            // One requisition as its own printable document — the same layout
            // as the monthly report, scoped to a single requisition.
            Route::get('/requisitions/{requisition}/pdf', [PurchaseRequisitionController::class, 'pdf'])
                ->name('requisitions.pdf');
            Route::get('/requisitions/{requisition}/excel', [PurchaseRequisitionController::class, 'excel'])
                ->name('requisitions.excel');

            // The two review actions. Both are guarded a second time inside the
            // controller on the permission the requisition seeder already
            // defines — store.requisition.review for Received, and
            // store.requisition.approve for Approve, which that seeder
            // deliberately withholds from the store role so that whoever raises
            // a requisition cannot also approve the spend.
            Route::post('/requisitions/{requisition}/received', [PurchaseRequisitionController::class, 'markReceived'])
                ->name('requisitions.received');
            Route::post('/requisitions/{requisition}/approve', [PurchaseRequisitionController::class, 'approve'])
                ->name('requisitions.approve');
            // A stage-engine sheet's current stage. The controller admits only
            // the person named on the sheet's plan for that stage.
            Route::post('/requisitions/{requisition}/stage-approve', [PurchaseRequisitionController::class, 'stageApprove'])
                ->name('requisitions.stage-approve');
            // Back to the previous stage (reason required), and closing a
            // sheet for good. The controller checks who may do each.
            Route::post('/requisitions/{requisition}/stage-return', [PurchaseRequisitionController::class, 'stageReturn'])
                ->name('requisitions.stage-return');
            // The same person changes quantities at their stage (Step 3d).
            Route::post('/requisitions/{requisition}/stage-quantities', [PurchaseRequisitionController::class, 'stageQuantities'])
                ->name('requisitions.stage-quantities');
            // The Section / Department Head adds items to their staff's sheet.
            Route::post('/requisitions/{requisition}/stage-add-items', [PurchaseRequisitionController::class, 'stageAddItems'])
                ->name('requisitions.stage-add-items');
            Route::post('/requisitions/{requisition}/planning-months', [PurchaseRequisitionController::class, 'planningMonths'])
                ->name('requisitions.planning-months');
            // Adj. Qty on a Final Requisition; who may is RequisitionWorkflow::mayAdjust().
            Route::post('/requisitions/{requisition}/adjustments', [PurchaseRequisitionController::class, 'adjustments'])
                ->name('requisitions.adjustments');
            Route::post('/requisitions/{requisition}/cancel', [PurchaseRequisitionController::class, 'cancel'])
                ->name('requisitions.cancel');

            Route::get('/requisitions/{requisition}/edit', [PurchaseRequisitionController::class, 'edit'])->name('requisitions.edit');
            Route::put('/requisitions/{requisition}', [PurchaseRequisitionController::class, 'update'])->name('requisitions.update');
            Route::delete('/requisitions/{requisition}', [PurchaseRequisitionController::class, 'destroy'])->name('requisitions.destroy');
            });
        });

        // --- Module B: Buyer/Style Stock (BOM/PO-linked) ---
        Route::prefix('material-stock')->middleware($materialStock)->name('material.')->group(function () {
            // This module's own dashboard. It used to share one screen with
            // General Stock, which meant its figures were shown to users who
            // cannot open any of the screens below.
            Route::get('/dashboard', [MaterialDashboardController::class, 'index'])->name('dashboard');
            Route::get('/ledger', [MaterialStockLedgerController::class, 'index'])->name('ledger');
            Route::get('/ledger/by-item', [MaterialStockLedgerController::class, 'byItem'])->name('ledger.by-item');
            Route::get('/ledger/by-item/excel', [MaterialStockLedgerController::class, 'byItemExcel'])->name('ledger.by-item.excel');
            Route::post('/ledger/{ledger}/liability-movement', [MaterialStockLedgerController::class, 'storeLiabilityMovement'])->name('ledger.liability');
            Route::post('/ledger/{ledger}/dead-movement', [MaterialStockLedgerController::class, 'storeDeadMovement'])->name('ledger.dead');

            Route::get('/receivings', [MaterialReceivingController::class, 'index'])->name('receivings.index');
            // Receiving History register downloads (whole history, screen order).
            // Read-only, so they sit under the same role gate as the listing —
            // declared before the {materialReceiving} wildcard below.
            // Receiving History rows only, for the filter bar's live reload.
            // Read-only and under the same role gate as the listing; declared
            // before the {materialReceiving} wildcard below.
            Route::get('/receivings/history-data', [MaterialReceivingController::class, 'historyData'])->name('receivings.history-data');
            Route::get('/receivings/export/excel', [MaterialReceivingController::class, 'exportExcel'])->name('receivings.export.excel');
            Route::get('/receivings/export/pdf', [MaterialReceivingController::class, 'exportPdf'])->name('receivings.export.pdf');
            // Auto-fill lookup for the Record Receiving form's PO dropdown.
            Route::get('/receivings/po-details/{bookingPo}', [MaterialReceivingController::class, 'poDetails'])->name('receivings.po-details');
            // PO lookup by PO No / PI No / Invoice No.
            Route::get('/receivings/po-search', [MaterialReceivingController::class, 'poSearch'])->name('receivings.po-search');
            // Buyer/style lookup for an Independent receiving, which has no PO.
            Route::get('/receivings/style-search', [MaterialReceivingController::class, 'styleSearch'])->name('receivings.style-search');
            // The material lines that style already carries on its BOM, used to
            // suggest values on the Independent form.
            Route::get('/receivings/style-bom', [MaterialReceivingController::class, 'styleBom'])->name('receivings.style-bom');
            // Every material line under one PO, for the item picker.
            Route::get('/receivings/po-items/{bookingPo}', [MaterialReceivingController::class, 'poItems'])->name('receivings.po-items');
            Route::post('/receivings', [MaterialReceivingController::class, 'store'])->name('receivings.store');
            // Record a receiving that matches no PO / PI / Invoice yet.
            Route::post('/receivings/independent', [MaterialReceivingController::class, 'storeIndependent'])->name('receivings.independent');
            // Attach an Independent receiving to the PO it turned out to be for.
            Route::post('/receivings/{materialReceiving}/link', [MaterialReceivingController::class, 'link'])->name('receivings.link');
            Route::delete('/receivings/{materialReceiving}', [MaterialReceivingController::class, 'destroy'])->name('receivings.destroy');

            // NOTE: bulk-issue routes live in their own group below — they are
            // shared with Admin / Management, who hold the correction rights the
            // store role does not.

            Route::get('/requisitions', [MaterialRequisitionController::class, 'index'])->name('requisitions.index');
            Route::post('/requisitions', [MaterialRequisitionController::class, 'store'])->name('requisitions.store');
            Route::patch('/requisitions/{materialRequisition}/approve', [MaterialRequisitionController::class, 'approve'])->name('requisitions.approve');
            Route::delete('/requisitions/{materialRequisition}', [MaterialRequisitionController::class, 'destroy'])->name('requisitions.destroy');
        });
    });

// Bulk Issuing — same URLs and route names as before, lifted out of the
// store-only group because Admin / Management need access too: a Store user
// records an issue but may not edit or delete it afterwards (every change
// recomputes closing stock), so corrections belong to Admin / Management.
// Access here is role-based; the edit/delete actions themselves are gated on
// the store.edit / store.delete permissions inside the controller and views.
Route::prefix('store/material-stock')
    ->middleware(['auth', 'role_or_perm:store|admin|management|material.bulk_issue.view'])
    ->name('store.material.')
    ->group(function () {
        Route::get('/bulk-issues', [MaterialBulkIssueController::class, 'index'])->name('bulk-issues.index');
        // Full-page create / edit. Declared before the {materialBulkIssue}
        // wildcard below, which would otherwise swallow "create" and fail to
        // bind it to a record.
        //
        // The slide-in panel on the index page still works and is being kept
        // until this page has been signed off; both render the same form
        // partial, so there is one form to maintain, not two.
        Route::get('/bulk-issues/create', [MaterialBulkIssueController::class, 'create'])->name('bulk-issues.create');
        Route::get('/bulk-issues/{materialBulkIssue}/edit', [MaterialBulkIssueController::class, 'edit'])->name('bulk-issues.edit');
        // Auto-fill lookup for the Record Bulk Issue form's PO/Material summary.
        Route::get('/bulk-issues/po-details/{bookingPo}', [MaterialBulkIssueController::class, 'poDetails'])->name('bulk-issues.po-details');
        // Item picker cascade: PO/PI/Invoice lookup, then the lines under one PO.
        // Bulk Issuing keeps its own pair rather than borrowing Receiving's,
        // which is store-only and would 403 for Admin / Management here.
        Route::get('/bulk-issues/po-search', [MaterialBulkIssueController::class, 'poSearch'])->name('bulk-issues.po-search');
        Route::get('/bulk-issues/po-items/{bookingPo}', [MaterialBulkIssueController::class, 'poItems'])->name('bulk-issues.po-items');
        // Buyer-first entry: every item under all of one buyer's POs at once.
        // Read-only, and only reached when stock.bulk_issue_multi_po is on.
        Route::get('/bulk-issues/buyer-items', [MaterialBulkIssueController::class, 'buyerItems'])->name('bulk-issues.buyer-items');
        Route::post('/bulk-issues', [MaterialBulkIssueController::class, 'store'])->name('bulk-issues.store');
        // Selection actions — static paths, declared before the {id} wildcard.
        Route::post('/bulk-issues/bulk-destroy', [MaterialBulkIssueController::class, 'bulkDestroy'])->name('bulk-issues.bulk-destroy');
        Route::post('/bulk-issues/export/excel', [MaterialBulkIssueController::class, 'exportExcel'])->name('bulk-issues.export.excel');
        Route::post('/bulk-issues/export/pdf', [MaterialBulkIssueController::class, 'exportPdf'])->name('bulk-issues.export.pdf');
        // Single-record read (edit prefill) + update.
        Route::get('/bulk-issues/{materialBulkIssue}', [MaterialBulkIssueController::class, 'show'])->name('bulk-issues.show');
        Route::put('/bulk-issues/{materialBulkIssue}', [MaterialBulkIssueController::class, 'update'])->name('bulk-issues.update');
        Route::delete('/bulk-issues/{materialBulkIssue}', [MaterialBulkIssueController::class, 'destroy'])->name('bulk-issues.destroy');
    });

/*
 * Requisition to PO Report — the Store's read-only report. Who may open it is
 * PurchaseProgress::canOpen(), checked in the controller and by the menus.
 */
Route::prefix('store/purchase-progress')
    ->middleware(['auth'])
    ->name('store.purchase-progress.')
    ->controller(\App\Http\Controllers\Store\PurchaseProgressController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/pdf', 'pdf')->name('pdf');
        Route::get('/excel', 'excel')->name('excel');
        Route::get('/{requisition}', 'show')->whereNumber('requisition')->name('show');
        Route::get('/{requisition}/pdf', 'showPdf')->whereNumber('requisition')->name('show.pdf');
        Route::get('/{requisition}/excel', 'showExcel')->whereNumber('requisition')->name('show.excel');
    });

/*
 * General Stock purchasing — To Purchase queue, Comparative Statement (CS) and
 * Internal PO. For the Supply Chain General desk.
 *
 * Permission-only guards (plus admin / management for oversight): the `store`
 * role is deliberately NOT admitted here, because Store receives goods and does
 * not choose suppliers. What a person may DO on a sheet (create, check, approve,
 * authorise) is decided per record by the services' allowed() answers, which the
 * buttons on the pages use too.
 */
Route::prefix('store/purchasing')
    ->middleware(['auth'])
    ->name('store.purchasing.')
    ->group(function () {
        Route::middleware('role_or_perm:admin|management|store.purchase_cs.view')->group(function () {
            Route::get('/queue', [PurchaseQueueController::class, 'index'])->name('queue');

            Route::get('/cs', [ComparativeStatementController::class, 'index'])->name('cs.index');
            Route::post('/cs/start', [ComparativeStatementController::class, 'start'])->name('cs.start');
            Route::get('/cs/create', [ComparativeStatementController::class, 'create'])->name('cs.create');
            Route::get('/cs/review', [ComparativeStatementController::class, 'review'])->name('cs.review');
            Route::post('/cs/review/remove', [ComparativeStatementController::class, 'reviewRemove'])->name('cs.review.remove');
            Route::post('/cs', [ComparativeStatementController::class, 'store'])->name('cs.store');
            Route::get('/cs/{cs}', [ComparativeStatementController::class, 'show'])->name('cs.show');
            Route::post('/cs/{cs}/reopen', [ComparativeStatementController::class, 'reopen'])->name('cs.reopen');
            Route::get('/cs/{cs}/edit', [ComparativeStatementController::class, 'edit'])->name('cs.edit');
            Route::put('/cs/{cs}', [ComparativeStatementController::class, 'update'])->name('cs.update');
            Route::post('/cs/{cs}/submit', [ComparativeStatementController::class, 'submit'])->name('cs.submit');
            Route::post('/cs/{cs}/check', [ComparativeStatementController::class, 'check'])->name('cs.check');
            Route::post('/cs/{cs}/approve', [ComparativeStatementController::class, 'approve'])->name('cs.approve');
            Route::post('/cs/{cs}/send-back', [ComparativeStatementController::class, 'sendBack'])->name('cs.send-back');
            Route::post('/cs/{cs}/cancel', [ComparativeStatementController::class, 'cancel'])->name('cs.cancel');
            Route::delete('/cs/{cs}', [ComparativeStatementController::class, 'destroy'])->name('cs.destroy');
            Route::get('/cs/{cs}/pdf', [ComparativeStatementController::class, 'pdf'])->name('cs.pdf');
            Route::get('/cs/{cs}/excel', [ComparativeStatementController::class, 'excel'])->name('cs.excel');
        });

        // Suppliers: the General Stock supplier list, kept by the purchasing desk.
        Route::middleware('role_or_perm:admin|management|store.purchase_cs.view')->group(function () {
            Route::get('/suppliers', [\App\Http\Controllers\Store\PurchasingSupplierController::class, 'index'])->name('suppliers.index');
            Route::get('/suppliers/{supplier}', [\App\Http\Controllers\Store\PurchasingSupplierController::class, 'show'])->whereNumber('supplier')->name('suppliers.show');
            Route::post('/suppliers', [\App\Http\Controllers\Store\PurchasingSupplierController::class, 'store'])->name('suppliers.store');
            Route::put('/suppliers/{supplier}', [\App\Http\Controllers\Store\PurchasingSupplierController::class, 'update'])->name('suppliers.update');
        });

        // Bill Tracker: supplier bills from Receiving to the cheque. Supply Chain General
        // (and Admin); what a person may change is store.bill_tracker.edit.
        Route::middleware('role_or_perm:admin|store.bill_tracker.view')->group(function () {
            Route::get('/bills', [BillTrackerController::class, 'index'])->name('bills.index');
            Route::get('/bills/export', [BillTrackerController::class, 'export'])->name('bills.export');
            Route::get('/bills/check-challan', [BillTrackerController::class, 'checkChallan'])->name('bills.check-challan');
        });
        Route::middleware('role_or_perm:admin|store.bill_tracker.edit')->group(function () {
            Route::post('/bills', [BillTrackerController::class, 'store'])->name('bills.store');
            Route::post('/bills/settings', [BillTrackerController::class, 'settings'])->name('bills.settings');
            Route::put('/bills/{bill}', [BillTrackerController::class, 'update'])->name('bills.update');
            Route::post('/bills/{bill}/advance', [BillTrackerController::class, 'advance'])->name('bills.advance');
            Route::delete('/bills/{bill}', [BillTrackerController::class, 'destroy'])->name('bills.destroy');
        });

        // Requisition Tracker: every requisition line from request to payment (Supply Chain General).
        Route::middleware('role_or_perm:admin|management|store.req_tracker.view')->prefix('tracker')->name('tracker.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Store\RequisitionTrackerController::class, 'index'])->name('index');
            Route::get('/export', [\App\Http\Controllers\Store\RequisitionTrackerController::class, 'export'])->name('export');
            Route::get('/dashboard', [\App\Http\Controllers\Store\RequisitionTrackerController::class, 'dashboard'])->name('dashboard');
            Route::get('/{key}/payments', [\App\Http\Controllers\Store\RequisitionTrackerController::class, 'payments'])->where('key', '[sl][0-9]+')->name('payments');
        });
        Route::middleware('role_or_perm:admin|store.req_tracker.edit')->prefix('tracker')->name('tracker.')->group(function () {
            Route::post('/import', [\App\Http\Controllers\Store\RequisitionTrackerController::class, 'import'])->name('import');
            Route::post('/{key}/payments', [\App\Http\Controllers\Store\RequisitionTrackerController::class, 'storePayment'])->where('key', '[sl][0-9]+')->name('payments.store');
            Route::delete('/payments/{payment}', [\App\Http\Controllers\Store\RequisitionTrackerController::class, 'destroyPayment'])->name('payments.destroy');
            Route::post('/{key}/hold', [\App\Http\Controllers\Store\RequisitionTrackerController::class, 'hold'])->where('key', '[sl][0-9]+')->name('hold');
        });

        Route::middleware('role_or_perm:admin|management|store.purchase_po.view')->group(function () {
            Route::get('/po', [InternalPurchaseOrderController::class, 'index'])->name('po.index');
            // PO format defaults and who gives each purchase approval (Admin and department heads; checked in the controller).
            Route::get('/po-setup', [\App\Http\Controllers\Store\PurchaseSettingsController::class, 'index'])->name('po.settings');
            Route::post('/po-setup/format', [\App\Http\Controllers\Store\PurchaseSettingsController::class, 'saveFormat'])->name('po.settings.format');
            Route::post('/po-setup/approvers', [\App\Http\Controllers\Store\PurchaseSettingsController::class, 'saveApprovers'])->name('po.settings.approvers');
            Route::post('/cs/{cs}/po', [InternalPurchaseOrderController::class, 'storeFromStatement'])->name('po.store');
            Route::post('/po/{order}/replace', [InternalPurchaseOrderController::class, 'replaceNotLowest'])->name('po.replace');
            Route::post('/cs/{cs}/po/preview', [InternalPurchaseOrderController::class, 'previewFromStatement'])->name('po.preview');
            // Saved wordings for the PO edit screen (dropdown + default).
            Route::post('/po-presets', [\App\Http\Controllers\Store\PoTermPresetController::class, 'store'])->name('po.presets.store');
            Route::post('/po-presets/{preset}/default', [\App\Http\Controllers\Store\PoTermPresetController::class, 'makeDefault'])->name('po.presets.default');
            Route::delete('/po-presets/{preset}', [\App\Http\Controllers\Store\PoTermPresetController::class, 'destroy'])->name('po.presets.destroy');
            // A PO made straight from To Purchase items, with no Comparative Statement.
            Route::post('/po/direct/start', [InternalPurchaseOrderController::class, 'directStart'])->name('po.direct.start');
            Route::get('/po/direct', [InternalPurchaseOrderController::class, 'directCreate'])->name('po.direct');
            Route::post('/po/direct', [InternalPurchaseOrderController::class, 'directStore'])->name('po.direct.store');
            Route::get('/po/{order}', [InternalPurchaseOrderController::class, 'show'])->name('po.show');
            Route::get('/po/{order}/edit', [InternalPurchaseOrderController::class, 'edit'])->name('po.edit');
            Route::put('/po/{order}', [InternalPurchaseOrderController::class, 'update'])->name('po.update');
            Route::post('/po/{order}/reference', [InternalPurchaseOrderController::class, 'updateReference'])->name('po.reference');
            Route::post('/po/{order}/check', [InternalPurchaseOrderController::class, 'check'])->name('po.check');
            Route::post('/po/{order}/send-back', [InternalPurchaseOrderController::class, 'sendBack'])->name('po.send-back');
            Route::post('/po/{order}/authorise', [InternalPurchaseOrderController::class, 'authorise'])->name('po.authorise');
            Route::post('/po/{order}/unauthorise', [InternalPurchaseOrderController::class, 'unauthorise'])->name('po.unauthorise');
            Route::post('/po/{order}/cancel', [InternalPurchaseOrderController::class, 'cancel'])->name('po.cancel');
            Route::get('/po/{order}/excel', [InternalPurchaseOrderController::class, 'excel'])->name('po.excel');
            Route::delete('/po/{order}', [InternalPurchaseOrderController::class, 'destroy'])->name('po.destroy');
            Route::get('/po/{order}/pdf', [InternalPurchaseOrderController::class, 'pdf'])->name('po.pdf');
        });
    });
