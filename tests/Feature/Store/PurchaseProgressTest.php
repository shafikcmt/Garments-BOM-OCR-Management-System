<?php

use App\Models\GsComparativeStatement;
use App\Models\GsPurchaseOrder;
use App\Models\PurchaseRequisition;
use App\Models\StockItem;
use App\Models\StockPurchase;
use App\Models\User;
use App\Services\PurchaseProgress;
use Illuminate\Support\Carbon;

/** Requisition to PO Report: requested, CS approved, ordered, received and pending, per requisition line. */
beforeEach(function () {
    $this->seed(\Database\Seeders\RoleSeeder::class);
    collect(['store.purchase_cs.view'])->each(fn ($p) => \Spatie\Permission\Models\Permission::findOrCreate($p, 'web'));
    Carbon::setTestNow('2026-12-31 05:00:00');
    $this->store = User::factory()->create(['name' => 'Store User'])->assignRole('store');
    $this->req = PurchaseRequisition::create([
        'requisition_no' => 'PR-DEC-26-001', 'requisition_date' => '2026-12-06', 'level' => 'final', 'requisition_type' => 'monthly',
        'status' => 'approved', 'mode' => 'multi', 'created_by' => $this->store->id,
    ]);
    $this->line = fn (string $name, float $qty, ?PurchaseRequisition $r = null, string $dept = 'Maintenance') => ($r ?? $this->req)->items()->create([
        'custom_item_name' => $name, 'qty_requested' => $qty + 2, 'to_be_procured_qty' => $qty, 'user_dept' => $dept, 'uom_snapshot' => 'PIECE',
    ]);
    $this->cs = fn (string $no, string $status, array $lines) => tap(GsComparativeStatement::create([
        'cs_no' => $no, 'cs_date' => '2026-12-10', 'status' => $status, 'created_by' => $this->store->id, 'approved_by' => $this->store->id,
        'approved_at' => $status === 'approved' ? now() : null,
    ]), fn ($cs) => collect($lines)->each(fn ($l) => $cs->items()->create(['purchase_requisition_item_id' => $l[0]->id, 'item_name' => $l[0]->custom_item_name, 'qty' => $l[1]])));
    $this->po = fn (string $no, string $status, array $lines, ?GsComparativeStatement $cs = null) => tap(GsPurchaseOrder::create([
        'po_no' => $no, 'po_date' => '2026-12-12', 'status' => $status, 'supplier_name' => 'Pioneer Sewing', 'gs_comparative_statement_id' => $cs?->id, 'created_by' => $this->store->id,
    ]), fn ($po) => collect($lines)->each(fn ($l) => $po->items()->create([
        'purchase_requisition_item_id' => $l[0]->id, 'gs_cs_item_id' => $cs?->items()->where('purchase_requisition_item_id', $l[0]->id)->value('id'),
        'item_name' => $l[0]->custom_item_name, 'qty' => $l[1], 'rate' => 987.65, 'amount' => $l[1] * 987.65,
    ])));
    $this->receive = fn (GsPurchaseOrder $po, int $i, float $qty) => StockPurchase::create([
        'stock_item_id' => StockItem::create(['name' => 'Item '.uniqid(), 'uom' => 'PIECE', 'is_active' => true])->id, 'qty' => $qty, 'unit_price' => 1, 'purchase_date' => '2026-12-20',
        'rv_no' => 'GRN-77', 'challan_no' => 'CH-9', 'gs_purchase_order_id' => $po->id, 'gs_purchase_order_item_id' => $po->items[$i]->id, 'created_by' => $this->store->id,
    ]);
    $this->rows = fn (array $scope = []) => app(PurchaseProgress::class)->lines($scope)->keyBy('item');
});
afterEach(fn () => Carbon::setTestNow());

it('shows an item left out of a PO, or put on it in part, as pending', function () {
    [$hose, $shoe, $knife, $tape] = [($this->line)('Hose', 16), ($this->line)('Shoe', 47), ($this->line)('Knife', 20), ($this->line)('Tape', 5)];
    $cs = ($this->cs)('CS-1', 'approved', [[$hose, 16], [$shoe, 47], [$knife, 20]]);
    ($this->po)('PO-CANCELLED', 'cancelled', [[$shoe, 47]], $cs);
    $po = ($this->po)('PO-1', 'partially_received', [[$hose, 16], [$knife, 8]], $cs);
    ($this->receive)($po, 0, 10);

    $rows = ($this->rows)();
    expect($rows['Hose'])->toMatchArray(['requested' => 18.0, 'to_buy' => 16.0, 'cs_approved' => 16.0, 'ordered' => 16.0, 'pending_po' => 0.0, 'received' => 10.0, 'pending_goods' => 6.0, 'stage' => 'part_received'])
        ->and($rows['Shoe'])->toMatchArray(['ordered' => 0.0, 'pending_po' => 47.0, 'stage' => 'cs_approved'])
        ->and($rows['Knife'])->toMatchArray(['ordered' => 8.0, 'pending_po' => 12.0, 'pending_goods' => 8.0, 'stage' => 'part_po'])
        ->and($rows['Tape'])->toMatchArray(['pending_po' => 5.0, 'stage' => 'queue']);

    expect(app(PurchaseProgress::class)->counts($rows->values()))->toMatchArray([
        'requisitions' => 1, 'to_buy' => 4, 'cs_approved' => 3, 'po_made' => 2, 'pending_po' => 3, 'pending_goods' => 2, 'part_ordered' => 1, 'received' => 0, 'cs' => 1, 'po' => 1,
    ]);
});

it('follows a line from CS to received', function () {
    $a = ($this->line)('A', 3);
    $stage = fn () => ($this->rows)()['A']['stage'];
    $cs = ($this->cs)('CS-1', 'submitted', [[$a, 3]]);
    expect($stage())->toBe('cs');
    $cs->update(['status' => 'approved']);
    expect($stage())->toBe('cs_approved');
    $po = ($this->po)('PO-1', 'draft', [[$a, 3]], $cs);
    expect($stage())->toBe('po');
    $po->update(['status' => 'issued']);
    expect($stage())->toBe('issued');
    ($this->receive)($po, 0, 3);
    expect($stage())->toBe('received');
});

it('keeps a requisition still in approval out of the pending figures, and skips drafts, merged and monthly department sheets', function () {
    $new = fn (string $no, array $extra) => PurchaseRequisition::create($extra + ['requisition_no' => $no, 'requisition_date' => '2026-12-07', 'level' => 'department', 'requisition_type' => 'individual', 'status' => 'submitted', 'mode' => 'multi', 'created_by' => $this->store->id]);
    ($this->line)('Waiting', 5, $new('IND-1', []));
    ($this->line)('Draft', 5, $new('IND-2', ['status' => 'draft']));
    ($this->line)('Monthly', 5, $new('DEP-1', ['requisition_type' => 'monthly', 'status' => 'store_reviewed']));
    ($this->line)('Merged', 5, tap($new('IND-3', ['status' => 'approved']), fn ($r) => $r->forceFill(['merged_into_id' => $this->req->id])->save()));

    $rows = ($this->rows)();
    expect($rows->keys()->all())->toBe(['Waiting'])
        ->and($rows['Waiting'])->toMatchArray(['stage' => 'approval', 'to_buy' => 0.0, 'pending_po' => 0.0]);
});

it('opens for the Store side with every download, without prices, and refuses others', function () {
    $hose = ($this->line)('Hose', 16);
    ($this->line)('Shoe', 47, null, 'Cutting');
    $cs = ($this->cs)('CS-1', 'approved', [[$hose, 16]]);
    $po = ($this->po)('PO-1', 'issued', [[$hose, 16]], $cs);
    ($this->receive)($po, 0, 16);
    $buyer = User::factory()->create()->givePermissionTo('store.purchase_cs.view');
    $index = fn (array $q = []) => route('store.purchase-progress.index', $q);

    foreach ([$this->store, User::factory()->create()->assignRole('admin'), User::factory()->create()->assignRole('management')] as $user) {
        $this->actingAs($user)->get($index())->assertOk()->assertSee('PR-DEC-26-001')->assertSee('Requisition to PO Report')->assertDontSee('987.65');
    }
    foreach (['pdf', 'excel'] as $file) {
        $this->actingAs($this->store)->get(route('store.purchase-progress.'.$file))->assertOk();
        $this->get(route('store.purchase-progress.show.'.$file, $this->req))->assertOk();
    }
    $this->get($index(['view' => 'items', 'show' => 'pending_po']))->assertOk()->assertSee('Shoe')->assertDontSee('Hose');
    $this->get($index(['view' => 'items', 'department' => 'Maintenance']))->assertSee('Hose')->assertDontSee('Shoe');
    $this->get($index(['q' => 'po-1']))->assertSee('PR-DEC-26-001');
    $this->get($index(['month' => '2026-11']))->assertOk()->assertDontSee('PR-DEC-26-001');
    // Store has no access to a CS, and opens an issued PO on its own PO List.
    $this->get(route('store.purchase-progress.show', $this->req))->assertOk()
        ->assertSeeInOrder(['CS made', 'CS approved', 'PO made', 'Goods received', 'GRN-77'])
        ->assertSee(route('store.stock.pos.show', $po))->assertDontSee(route('store.purchasing.cs.show', $cs));
    // The purchasing desk follows the same lines on its Requisition Tracker, not on this report.
    $this->actingAs($buyer)->get($index())->assertForbidden();

    foreach ([$index(), route('store.purchase-progress.show', $this->req), route('store.purchase-progress.excel')] as $url) {
        $this->actingAs(User::factory()->create()->assignRole('merchant'))->get($url)->assertForbidden();
    }
});

it('shows the PO and pending quantity on the Requisition Tracker, and never Received while some is still to order', function () {
    $a = ($this->line)('Knife', 20);
    $po = ($this->po)('PO-1', 'issued', [[$a, 8]]);
    $row = fn () => app(\App\Services\RequisitionTracker::class)->rows()->firstWhere('item', 'Knife');
    expect($row())->toMatchArray(['po_qty' => 8.0, 'po_pending' => 12.0, 'status' => 'Part Ordered', 'group' => 'Pending']);
    ($this->receive)($po, 0, 8);
    expect($row()['status'])->toBe('Partly Received');
    ($this->receive)(($this->po)('PO-2', 'issued', [[$a, 12]]), 0, 12);
    expect($row())->toMatchArray(['po_pending' => null, 'status' => 'Received', 'group' => 'Done']);
    $admin = User::factory()->create()->assignRole('admin');
    $this->actingAs($admin)->get(route('store.purchasing.tracker.index'))->assertOk()->assertSee('PO Pending Qty');
    $this->get(route('store.purchasing.tracker.export'))->assertOk();
});
