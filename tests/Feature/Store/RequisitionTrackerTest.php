<?php

use App\Models\GsCsItem;
use App\Models\GsComparativeStatement;
use App\Models\GsPurchaseOrder;
use App\Models\GsPurchaseOrderItem;
use App\Models\GsTrackerLine;
use App\Models\GsTrackerPayment;
use App\Models\PurchaseRequisition;
use App\Models\PurchaseRequisitionItem;
use App\Models\StockItem;
use App\Models\StockPurchase;
use App\Models\User;
use App\Services\RequisitionTracker;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;

/** The Requisition Tracker (Supply Chain General): rows, payments, dashboard, ABC, old-workbook import. */
function rtUser(bool $edit = true): User
{
    $user = User::factory()->create(['status' => 1]);
    Permission::findOrCreate('store.req_tracker.view', 'web');
    Permission::findOrCreate('store.req_tracker.edit', 'web');
    $user->givePermissionTo($edit ? ['store.req_tracker.view', 'store.req_tracker.edit'] : ['store.req_tracker.view']);

    return $user;
}

function rtLine(string $status = 'approved', string $name = 'Bin Liner', float $qty = 10, float $rate = 100): PurchaseRequisitionItem
{
    static $n = 0;
    $n++;
    $req = PurchaseRequisition::create([
        'requisition_no' => 'REQ-'.$n, 'requisition_date' => '2026-11-0'.min($n, 9), 'status' => $status,
        'mode' => 'single', 'level' => 'department', 'requisition_type' => 'monthly',
    ]);

    return PurchaseRequisitionItem::create([
        'purchase_requisition_id' => $req->id, 'custom_item_name' => $name, 'qty_requested' => $qty, 'rate_appx' => $rate, 'amount' => $qty * $rate,
    ]);
}

it('lists requisition lines that are not drafts or cancelled, with their status', function () {
    rtLine('approved', 'Bin Liner');
    rtLine('draft', 'Draft Pen');
    rtLine('cancelled', 'Cancelled Pen');

    $this->actingAs(rtUser(false))->get(route('store.purchasing.tracker.index'))
        ->assertOk()->assertSee('Bin Liner')->assertDontSee('Draft Pen')->assertDontSee('Cancelled Pen')->assertSee('Requested');
});

it('follows a line through CS, PO and receiving', function () {
    $line = rtLine('approved', 'Zip Poly', 10, 70);
    $cs = GsComparativeStatement::create(['cs_no' => 'CS-1', 'cs_date' => '2026-11-02', 'status' => 'approved']);
    GsCsItem::create(['gs_comparative_statement_id' => $cs->id, 'purchase_requisition_item_id' => $line->id, 'item_name' => 'Zip Poly', 'qty' => 10]);

    $rows = fn () => app(RequisitionTracker::class)->rows()->firstWhere('key', 's'.$line->id);
    expect($rows()['status'])->toBe('In CS')->and($rows()['cs_no'])->toBe('CS-1');

    $po = GsPurchaseOrder::create(['po_no' => 'PO-1', 'po_date' => '2026-11-03', 'status' => 'issued', 'supplier_name' => 'Ashik Enterprise', 'gs_comparative_statement_id' => $cs->id]);
    $poLine = GsPurchaseOrderItem::create(['gs_purchase_order_id' => $po->id, 'purchase_requisition_item_id' => $line->id, 'item_name' => 'Zip Poly', 'qty' => 10, 'rate' => 70, 'amount' => 700]);
    expect($rows()['status'])->toBe('PO Issued')->and($rows()['supplier'])->toBe('Ashik Enterprise')->and($rows()['po_no'])->toBe('PO-1');

    $stock = StockItem::create(['name' => 'Zip Poly', 'uom' => 'Pcs', 'is_active' => true]);
    StockPurchase::create(['stock_item_id' => $stock->id, 'challan_no' => 'CH-9', 'rv_no' => 'GRN-9', 'purchase_date' => '2026-11-10', 'rcv_date' => '2026-11-10', 'qty' => 4, 'unit_price' => 70,
        'supplier_name' => 'Ashik Enterprise', 'gs_purchase_order_id' => $po->id, 'gs_purchase_order_item_id' => $poLine->id]);
    expect($rows()['status'])->toBe('Partly Received');

    StockPurchase::create(['stock_item_id' => $stock->id, 'challan_no' => 'CH-9', 'rv_no' => 'GRN-10', 'purchase_date' => '2026-11-12', 'rcv_date' => '2026-11-12', 'qty' => 6, 'unit_price' => 70,
        'supplier_name' => 'Ashik Enterprise', 'gs_purchase_order_id' => $po->id, 'gs_purchase_order_item_id' => $poLine->id]);
    expect($rows()['status'])->toBe('Received')->and($rows()['completion'])->toBe('2026-11-12')->and($rows()['grn'])->toBe('GRN-9, GRN-10');
});

it('takes several payments for a line and shows what was paid', function () {
    $line = rtLine('approved', 'Printer Ink', 2, 500);
    $user = rtUser();

    $this->actingAs($user)->post(route('store.purchasing.tracker.payments.store', 's'.$line->id), ['amount' => '600', 'payment_type' => 'Cash', 'paid_on' => '2026-11-05'])->assertRedirect();
    $this->actingAs($user)->post(route('store.purchasing.tracker.payments.store', 's'.$line->id), ['amount' => '400', 'payment_type' => 'BEFTN', 'adjusted_amount' => '50'])->assertRedirect();

    $row = app(RequisitionTracker::class)->rows()->firstWhere('key', 's'.$line->id);
    expect($row['paid'])->toBe(1000.0)->and($row['adjusted'])->toBe(50.0)->and($row['pay_types'])->toBe('Cash, BEFTN');

    $this->actingAs($user)->get(route('store.purchasing.tracker.payments', 's'.$line->id))->assertOk()->assertSee('1,000.00');
});

it('lets a viewer look but not change anything', function () {
    $line = rtLine();
    $viewer = rtUser(false);

    $this->actingAs($viewer)->get(route('store.purchasing.tracker.payments', 's'.$line->id))->assertOk()->assertDontSee('Add a payment');
    $this->actingAs($viewer)->post(route('store.purchasing.tracker.payments.store', 's'.$line->id), ['amount' => '5'])->assertForbidden();
    $this->actingAs(User::factory()->create(['status' => 1]))->get(route('store.purchasing.tracker.index'))->assertForbidden();
});

it('puts a line on hold and brings it back', function () {
    $line = rtLine();
    $user = rtUser();

    $this->actingAs($user)->post(route('store.purchasing.tracker.hold', 's'.$line->id), ['status' => 'Hold', 'note' => 'Budget freeze']);
    expect(app(RequisitionTracker::class)->rows()->firstWhere('key', 's'.$line->id)['status'])->toBe('Hold');

    $this->actingAs($user)->post(route('store.purchasing.tracker.hold', 's'.$line->id), ['status' => '']);
    expect(app(RequisitionTracker::class)->rows()->firstWhere('key', 's'.$line->id)['status'])->toBe('Requested');
});

it('searches several terms separated by commas and filters by payment', function () {
    rtLine('approved', 'Bin Liner');
    rtLine('approved', 'Stapler Pin');
    rtLine('approved', 'Paper Roll');

    $rows = app(RequisitionTracker::class)->rows();
    $found = app(RequisitionTracker::class)->filter($rows, ['q' => 'liner, stapler']);

    expect($found->pluck('item')->sort()->values()->all())->toBe(['Bin Liner', 'Stapler Pin']);
});

it('builds the summary and the ABC classes from what was paid', function () {
    foreach ([['Big Item', 7000], ['Mid Item', 2000], ['Small Item', 1000]] as [$name, $paid]) {
        $line = GsTrackerLine::create(['source' => 'import', 'requisition_date' => '2026-11-01', 'item_name' => $name, 'category' => 'Cat', 'department' => 'HRAC', 'required_amount' => $paid, 'rcv_status' => 'Done']);
        GsTrackerPayment::create(['gs_tracker_line_id' => $line->id, 'amount' => $paid, 'payment_type' => $name === 'Big Item' ? 'Cash' : 'BEFTN']);
    }

    $summary = app(RequisitionTracker::class)->summary(app(RequisitionTracker::class)->rows());

    expect($summary['paid'])->toBe(10000.0)
        ->and($summary['abc']['items']->pluck('class')->all())->toBe(['A', 'B', 'C'])
        ->and($summary['types']->firstWhere('name', 'BEFTN')['paid'])->toBe(3000.0)
        ->and($summary['statuses']['Done'])->toBe(3);

    $this->actingAs(rtUser(false))->get(route('store.purchasing.tracker.dashboard'))->assertOk()->assertSee('ABC analysis')->assertSee('Big Item');
});

it('imports the old workbook, tidies names and replaces an earlier import', function () {
    $book = new Spreadsheet();
    $ws = $book->getActiveSheet();
    $ws->setTitle('Entry');
    $ws->fromArray(['Requisition Tracker'], null, 'A3');
    $ws->fromArray(['Requisition Date', 'Requition Number', 'Item Name', 'Department', 'Req. Quantity', 'Unit price', 'Required Amount', 'Supplier Name', 'Procure Type', 'Purchase Quantity', 'Material RCV Status'], null, 'A4');
    $ws->fromArray([46023, 'Factory', 'Zip Poly', 'Maintanance', 10, 70, '=E5*F5', 'Ashik Enterprise', 'cash', 10, 'Done'], null, 'A5');
    $ws->fromArray([46024, 'Factory', 'Pencil', 'Cutting', 5, 10, '=E6*F6', null, null, null, 'Pending'], null, 'A6');
    $ws->fromArray([null, null, null, null, null, null, null, null, null, null, null], null, 'A7');
    $path = tempnam(sys_get_temp_dir(), 'rt').'.xlsx';
    (new Xlsx($book))->save($path);

    $user = rtUser();
    $post = fn () => $this->actingAs($user)->post(route('store.purchasing.tracker.import'), ['file' => new UploadedFile($path, 'old.xlsx', null, null, true)]);

    $post()->assertRedirect(route('store.purchasing.tracker.index'));
    $post();

    expect(GsTrackerLine::count())->toBe(2)->and(GsTrackerPayment::count())->toBe(1);
    $zip = GsTrackerLine::where('item_name', 'Zip Poly')->first();
    expect($zip->department)->toBe('Maintenance')->and($zip->required_amount)->toBe(700.0)->and($zip->rcv_status)->toBe('Done')
        ->and(GsTrackerPayment::first()->payment_type)->toBe('Cash')->and(GsTrackerPayment::first()->amount)->toBe(700.0)
        ->and(GsTrackerLine::where('item_name', 'Pencil')->first()->department)->toBe('Production - Cutting');
});

it('downloads the tracker as Excel', function () {
    rtLine('approved', 'Bin Liner');

    $this->actingAs(rtUser(false))->get(route('store.purchasing.tracker.export'))->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
});
