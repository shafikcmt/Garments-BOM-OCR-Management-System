<?php

use App\Imports\ReceivingImport;
use App\Models\GeneralStockSupplier;
use App\Models\GsPurchaseOrder;
use App\Models\StockItem;
use App\Models\StockPurchase;
use App\Models\User;
use App\Services\GeneralStockReportService;
use App\Services\ReceivingReportService;
use App\Support\ReceivingPoSettings;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Receiving works PO-wise (owner, 2026-12-30): a PO is required, an item with
 * no PO needs a reason, the PO can be corrected on Edit, both POs' balances
 * follow, and Admin sets who may do what. In-memory sqlite.
 */
function prUser(string $role = 'store'): User
{
    Permission::findOrCreate('store.receiving.edit', 'web');

    return User::factory()->create(['status' => 1])->assignRole(Role::findOrCreate($role, 'web'))->givePermissionTo('store.receiving.edit');
}

function prSupplier(string $name = 'Nusrat Sewing Center'): GeneralStockSupplier
{
    return GeneralStockSupplier::firstOrCreate(['name' => $name], ['is_active' => true]);
}

function prItem(string $name = 'Tailoring Chalk'): StockItem
{
    return StockItem::firstOrCreate(['name' => $name], ['uom' => 'Box', 'is_active' => true, 'opening_qty' => 0]);
}

/** @param array<string, float> $lines item name => ordered qty */
function prPo(string $no, array $lines, string $supplier = 'Nusrat Sewing Center', string $status = 'issued'): GsPurchaseOrder
{
    $po = GsPurchaseOrder::create(['po_no' => $no, 'po_date' => '2026-12-01', 'status' => $status,
        'supplier_name' => $supplier, 'general_stock_supplier_id' => prSupplier($supplier)->id]);
    foreach ($lines as $name => $qty) {
        $po->items()->create(['stock_item_id' => prItem($name)->id, 'item_name' => $name, 'uom' => 'Box', 'qty' => $qty, 'rate' => 10, 'amount' => $qty * 10]);
    }

    return $po->load('items');
}

/** @param array<string, float> $lines item name => qty */
function prReceive(User $user, string|int $po, array $lines, array $over = [])
{
    return test()->actingAs($user)->post(route('store.stock.purchases.store'), $over + [
        'purchase_date' => now()->startOfMonth()->toDateString(), 'rcv_date' => now()->startOfMonth()->toDateString(),
        'challan_no' => 'CH-1', 'general_stock_supplier_id' => prSupplier()->id, 'gs_purchase_order_id' => $po,
        'items' => collect($lines)->map(fn ($qty, $name) => ['stock_item_id' => prItem($name)->id, 'qty' => $qty, 'unit_price' => 10])->values()->all(),
    ]);
}

function prEdit(User $user, StockPurchase $line, array $over = [])
{
    return test()->actingAs($user)->put(route('store.stock.purchases.update', $line), $over + [
        'rcv_date' => $line->rcv_date->toDateString(), 'qty' => (float) $line->qty, 'unit_price' => 10,
        'general_stock_supplier_id' => $line->general_stock_supplier_id, 'challan_no' => $line->challan_no,
    ]);
}

function prRules(array $over): void
{
    ReceivingPoSettings::save($over + ReceivingPoSettings::all());
}

function prStock(string $item): float
{
    return (float) app(GeneralStockReportService::class)
        ->rows(now()->startOfMonth(), ['item_ids' => [prItem($item)->id], 'only_active' => false])->first()['stock_as_on'];
}

// --- Recording ---------------------------------------------------------------

it('refuses a receiving with no PO chosen, and Independent without a reason', function () {
    $store = prUser();

    prReceive($store, '', ['Chalk' => 5])->assertSessionHasErrors('gs_purchase_order_id');
    prReceive($store, 'none', ['Chalk' => 5])->assertSessionHasErrors('no_po_reason');
    prReceive($store, 'none', ['Chalk' => 5], ['no_po_reason' => 'Urgent'])->assertSessionHasNoErrors();

    expect(StockPurchase::sole()->only(['gs_purchase_order_id', 'no_po_reason']))->toBe(['gs_purchase_order_id' => null, 'no_po_reason' => 'Urgent']);
});

it('links an item to its PO line, and takes other items of the challan as Independent with a reason', function () {
    $store = prUser();
    $po = prPo('PO-A', ['Chalk' => 20]);

    prReceive($store, $po->id, ['Chalk' => 5, 'Loose Pin' => 2])->assertSessionHasErrors('no_po_reason');
    prReceive($store, $po->id, ['Chalk' => 5, 'Loose Pin' => 2], ['no_po_reason' => 'Bought with it'])->assertSessionHasNoErrors();

    [$chalk, $pin] = StockPurchase::orderBy('id')->get();
    expect($chalk->gs_purchase_order_item_id)->toBe($po->items[0]->id)->and($chalk->no_po_reason)->toBeNull()
        ->and($pin->gs_purchase_order_id)->toBeNull()->and($pin->no_po_reason)->toBe('Bought with it')
        ->and($po->fresh()->status)->toBe('partially_received');

    // The PO's own item cannot slip past its balance without the link.
    prReceive($store, $po->id, ['Chalk' => 16], ['challan_no' => 'CH-2', 'no_po_reason' => 'x'])->assertSessionHasErrors('items.0.qty');
});

// --- Edit --------------------------------------------------------------------

it('moves a line to another PO, updates both POs and leaves the stock alone', function () {
    $store = prUser();
    $a = prPo('PO-A', ['Chalk' => 10]);
    $b = prPo('PO-B', ['Chalk' => 10]);
    prReceive($store, $a->id, ['Chalk' => 10])->assertSessionHasNoErrors();
    expect($a->fresh()->status)->toBe('received')->and(prStock('Chalk'))->toBe(10.0);

    prEdit($store, StockPurchase::sole(), ['gs_purchase_order_id' => $b->id])->assertSessionHasNoErrors();

    expect(StockPurchase::sole()->gs_purchase_order_item_id)->toBe($b->items[0]->id)
        ->and($a->fresh()->status)->toBe('issued')->and($b->fresh()->status)->toBe('received')
        ->and(prStock('Chalk'))->toBe(10.0);
});

it('refuses an edit above the PO, a PO without the item, and a supplier the PO is not from', function () {
    $store = prUser();
    $a = prPo('PO-A', ['Chalk' => 10]);
    $needle = prPo('PO-N', ['Needle' => 10]);
    $other = prPo('PO-O', ['Chalk' => 10], 'Bok International');
    prReceive($store, $a->id, ['Chalk' => 4])->assertSessionHasNoErrors();
    $line = StockPurchase::sole();

    prEdit($store, $line, ['qty' => 11, 'gs_purchase_order_id' => $a->id])->assertSessionHasErrors('qty');
    // The same check when the form carries no PO field.
    prEdit($store, $line, ['qty' => 11])->assertSessionHasErrors('qty');
    prEdit($store, $line, ['gs_purchase_order_id' => $needle->id])->assertSessionHasErrors('gs_purchase_order_id');
    prEdit($store, $line, ['gs_purchase_order_id' => $other->id])->assertSessionHasErrors('general_stock_supplier_id');
    prEdit($store, $line, ['general_stock_supplier_id' => $other->general_stock_supplier_id])->assertSessionHasErrors('general_stock_supplier_id');
    expect($line->fresh()->gs_purchase_order_id)->toBe($a->id);

    prEdit($store, $line, ['qty' => 10, 'gs_purchase_order_id' => $a->id])->assertSessionHasNoErrors();
    expect($a->fresh()->status)->toBe('received');

    // Supplier and PO together is a valid correction.
    prEdit($store, $line->fresh(), ['general_stock_supplier_id' => $other->general_stock_supplier_id, 'gs_purchase_order_id' => $other->id])->assertSessionHasNoErrors();
    expect($other->fresh()->status)->toBe('received')->and($a->fresh()->status)->toBe('issued');
});

it('refuses a new supplier while another item of the GRN is on a PO of the old one', function () {
    $store = prUser();
    $po = prPo('PO-A', ['Chalk' => 10]);
    prReceive($store, $po->id, ['Chalk' => 4, 'Pin' => 1], ['no_po_reason' => 'Extra'])->assertSessionHasNoErrors();

    prEdit($store, StockPurchase::latest('id')->first(), ['general_stock_supplier_id' => prSupplier('Bok International')->id])
        ->assertSessionHasErrors('general_stock_supplier_id');
});

it('takes a PO off with a reason, and lets an old receiving stay or be linked', function () {
    $store = prUser();
    $po = prPo('PO-A', ['Chalk' => 10]);
    prReceive($store, $po->id, ['Chalk' => 10])->assertSessionHasNoErrors();
    $line = StockPurchase::sole();

    prEdit($store, $line, ['gs_purchase_order_id' => 'none'])->assertSessionHasErrors('no_po_reason');
    prEdit($store, $line, ['gs_purchase_order_id' => 'none', 'no_po_reason' => 'Wrong PO'])->assertSessionHasNoErrors();
    expect($po->fresh()->status)->toBe('issued');

    // Recorded before the rule: neither a PO nor a reason.
    $line->fresh()->update(['no_po_reason' => null]);
    prEdit($store, $line->fresh(), ['qty' => 9, 'gs_purchase_order_id' => ''])->assertSessionHasNoErrors();
    expect((float) $line->fresh()->qty)->toBe(9.0);
    prEdit($store, $line->fresh(), ['gs_purchase_order_id' => $po->id])->assertSessionHasNoErrors();
    expect($po->fresh()->status)->toBe('partially_received');
});

// --- Admin's rules -------------------------------------------------------------

it('follows the rules Admin saves', function () {
    $store = prUser();
    $chosen = prUser();
    $po = prPo('PO-A', ['Chalk' => 10]);

    $this->actingAs($store)->get(route('admin.receiving-po-rules.edit'))->assertForbidden();
    $admin = prUser('admin');
    $this->actingAs($admin)->get(route('admin.receiving-po-rules.edit'))->assertOk()->assertSee('Who can receive as Independent');
    $this->actingAs($admin)->post(route('admin.receiving-po-rules.update'), [
        'required' => 1, 'no_po_who' => 'selected', 'no_po_users' => [$chosen->id], 'change_po_who' => 'selected', 'change_po_users' => [$chosen->id],
    ])->assertSessionHasNoErrors();

    prReceive($store, 'none', ['Pin' => 1], ['no_po_reason' => 'x'])->assertSessionHasErrors('gs_purchase_order_id');
    prReceive($store, $po->id, ['Chalk' => 1, 'Pin' => 1], ['no_po_reason' => 'x'])->assertSessionHasErrors('items.1.stock_item_id');
    prReceive($chosen, 'none', ['Pin' => 1], ['no_po_reason' => 'x'])->assertSessionHasNoErrors();
    prReceive($store, $po->id, ['Chalk' => 1])->assertSessionHasNoErrors();

    // Not allowed to change the PO: what is posted is ignored, the rest saves.
    $line = StockPurchase::latest('id')->first();
    prEdit($store, $line, ['qty' => 2, 'gs_purchase_order_id' => 'none', 'no_po_reason' => 'x'])->assertSessionHasNoErrors();
    expect($line->fresh()->gs_purchase_order_id)->toBe($po->id)->and((float) $line->fresh()->qty)->toBe(2.0);
    $this->actingAs($store)->get(route('store.stock.purchases.index'))->assertOk()->assertDontSee('data-po-edit ', false)->assertDontSee('<option value="none"', false);

    prRules(['required' => false]);
    prReceive($store, '', ['Pin' => 1], ['challan_no' => 'CH-9'])->assertSessionHasNoErrors();
});

// --- Seeing it -------------------------------------------------------------------

it('shows, searches and filters by PO in Purchase History and the report', function () {
    $store = prUser();
    $po = prPo('PO-A77', ['Chalk' => 10]);
    prPo('PO-WAIT', ['Chalk' => 10], status: 'draft');
    prReceive($store, $po->id, ['Chalk' => 4])->assertSessionHasNoErrors();
    prReceive($store, 'none', ['Loose Pin' => 1], ['challan_no' => 'CH-2', 'no_po_reason' => 'Cash buy'])->assertSessionHasNoErrors();

    $list = fn (array $q) => $this->actingAs($store)->get(route('store.stock.purchases.index', $q + ['partial' => 1]))->assertOk();
    $list(['search' => 'po-a77'])->assertSee('CH-1')->assertDontSee('CH-2');
    $list(['po' => 'without'])->assertSee('Cash buy')->assertDontSee('CH-1');
    $list(['po' => 'with'])->assertSee('PO-A77')->assertDontSee('CH-2');

    $this->actingAs($store)->get(route('store.stock.purchases.index'))->assertOk()->assertSee('Waiting for check', false);
    $this->actingAs($store)->get(route('store.stock.purchases.report', ['po' => 'with']))->assertOk()->assertSee('PO-A77')->assertDontSee('CH-2');
    $this->actingAs($store)->get(route('store.stock.purchases.report.excel'))->assertOk();
    $html = view('store.stock.receiving-report-pdf', app(ReceivingReportService::class)->reportPayload(['po' => 'without']))->render();
    expect($html)->toContain('PO: Independent')->not->toContain('PO-A77');
});

// --- Excel import ------------------------------------------------------------------

it('applies the PO rules to an Excel import', function () {
    $store = prUser();
    $po = prPo('PO-A', ['Chalk' => 10]);
    prItem('Pin');

    $row = function (array $v) {
        $cells = array_fill(0, count(ReceivingImport::COLUMNS), '');
        foreach ($v + ['Challan Date*' => now()->startOfMonth()->toDateString(), 'Supplier Name' => 'Nusrat Sewing Center', 'Unit Price' => 10] as $h => $x) {
            $cells[array_search($h, ReceivingImport::COLUMNS, true)] = $x;
        }

        return $cells;
    };
    $csv = collect([
        ReceivingImport::COLUMNS,
        $row(['Challan No/Invoice No' => 'I-1', 'Item Name*' => 'Chalk', 'Purchased Qty*' => 6, 'PO No' => 'po-a']),
        $row(['Challan No/Invoice No' => 'I-1', 'Item Name*' => 'Pin', 'Purchased Qty*' => 1, 'PO No' => 'Independent', 'Independent Reason' => 'Cash']),
        $row(['Challan No/Invoice No' => 'I-2', 'Item Name*' => 'Chalk', 'Purchased Qty*' => 5, 'PO No' => 'PO-A']),
        $row(['Challan No/Invoice No' => 'I-3', 'Item Name*' => 'Pin', 'Purchased Qty*' => 1]),
        $row(['Challan No/Invoice No' => 'I-4', 'Item Name*' => 'Pin', 'Purchased Qty*' => 1, 'PO No' => 'NOPE']),
        $row(['Challan No/Invoice No' => 'I-5', 'Item Name*' => 'Chalk', 'Purchased Qty*' => 4, 'PO No' => 'PO-A']),
    ])->map(fn ($r) => implode(',', array_map(fn ($c) => '"'.$c.'"', $r)))->implode("\n");

    $this->actingAs($store)->post(route('store.stock.purchases.import'), ['file' => UploadedFile::fake()->createWithContent('r.csv', $csv)])->assertSessionHas('success');

    $errors = implode(' ', session('import_errors'));
    expect($errors)->toContain('still expects only 4 of Chalk')->toContain('enter the PO No, or an Independent Reason')->toContain('PO No "NOPE" was not found')
        ->and(StockPurchase::orderBy('id')->pluck('challan_no')->all())->toBe(['I-1', 'I-1', 'I-5'])
        ->and(StockPurchase::where('challan_no', 'I-1')->pluck('no_po_reason')->all())->toBe([null, 'Cash'])
        ->and($po->fresh()->status)->toBe('received');
});

it('still reads a file with the first template\'s No PO Reason heading', function () {
    prItem('Pin');
    $result = ReceivingImport::parse([
        ['Challan Date*', 'Item Name*', 'Purchased Qty*', 'PO No', 'No PO Reason'],
        ['2026-12-01', 'Pin', 1, 'No PO', 'Cash'],
    ]);

    expect($result['challans'][0]['lines'][0])->toMatchArray(['po_no' => null, 'no_po_reason' => 'Cash']);
});
