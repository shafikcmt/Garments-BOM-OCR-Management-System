<?php

use App\Models\AppNotification;
use App\Models\GeneralStockSupplier;
use App\Models\GsBillTracking;
use App\Models\StockItem;
use App\Models\StockPurchase;
use App\Models\User;
use App\Services\BillTracker;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * The Bill Tracker: a row per supplier bill (supplier + challan no), made from
 * Receiving, dated step by step by Supply Chain General.
 *
 * In-memory sqlite.
 */
function btScm(): User
{
    return User::factory()->create(['status' => 1])->assignRole(Role::findByName('supply_chain_general', 'web'));
}

function btReceive(GeneralStockSupplier $supplier, string $challan, float $qty, float $price, string $date = '2026-11-10', ?string $rv = null, string $item = 'Bin Liner'): StockPurchase
{
    $stock = StockItem::firstOrCreate(['name' => $item], ['uom' => 'Pkt', 'is_active' => true]);

    return StockPurchase::create([
        'stock_item_id' => $stock->id, 'challan_no' => $challan, 'rv_no' => $rv ?? 'GRN-'.uniqid(),
        'purchase_date' => $date, 'rcv_date' => $date, 'qty' => $qty, 'unit_price' => $price,
        'supplier_name' => $supplier->name, 'general_stock_supplier_id' => $supplier->id,
    ]);
}

beforeEach(function () {
    $this->supplier = GeneralStockSupplier::create(['name' => 'KT Corporation']);
    Carbon::setTestNow('2026-12-01');
});

afterEach(fn () => Carbon::setTestNow());

it('makes a bill row from a receiving, one per supplier and challan, summing deliveries', function () {
    btReceive($this->supplier, '3832', 10, 100, '2026-11-10', 'NOV26-0001', 'Bin Liner');
    btReceive($this->supplier, ' 3832 ', 5, 50, '2026-11-12', 'NOV26-0002', 'Gel Pen');
    btReceive($this->supplier, '9000', 1, 70, '2026-11-11', 'NOV26-0003');

    $bills = GsBillTracking::orderBy('id')->get();
    expect($bills)->toHaveCount(2);

    $one = $bills->firstWhere('challan_no', '3832');
    expect((float) $one->auto_amount)->toBe(1250.0)
        ->and($one->challan_date->toDateString())->toBe('2026-11-10')
        ->and($one->grn_nos)->toBe('NOV26-0001, NOV26-0002')
        ->and($one->supplier_name)->toBe('KT Corporation')
        ->and($one->source)->toBe('receiving')
        ->and($one->currentStage())->toBe('store_to_scm_date');
});

it('refreshes the amount when a receiving is changed or removed, and keeps dates entered on a bill', function () {
    $a = btReceive($this->supplier, '3832', 10, 100, '2026-11-10', 'NOV26-0001');
    $b = btReceive($this->supplier, '3832', 5, 50, '2026-11-10', 'NOV26-0002', 'Gel Pen');
    $bill = GsBillTracking::firstOrFail();
    $bill->forceFill(['store_to_scm_date' => '2026-11-12'])->save();

    $b->delete();
    expect((float) $bill->fresh()->auto_amount)->toBe(1000.0);

    // The only receiving gone: a bill SCM has dated stays (at 0), an untouched one goes.
    $a->delete();
    expect($bill->fresh()->store_to_scm_date->toDateString())->toBe('2026-11-12')->and((float) $bill->fresh()->auto_amount)->toBe(0.0);

    btReceive($this->supplier, '7777', 1, 10)->delete();
    expect(GsBillTracking::where('challan_no', '7777')->exists())->toBeFalse();
});

it('moves the bill, with its dates, when Admin corrects the challan no of a receiving', function () {
    $line = btReceive($this->supplier, '3832', 10, 100, '2026-11-10', 'NOV26-0001');
    GsBillTracking::firstOrFail()->forceFill(['store_to_scm_date' => '2026-11-12'])->save();

    Role::findOrCreate('admin', 'web');
    $admin = User::factory()->create(['status' => 1])->assignRole('admin');

    $this->actingAs($admin)->put(route('store.stock.purchases.update', $line), [
        'rcv_date' => '2026-11-10', 'qty' => 10, 'unit_price' => 100, 'general_stock_supplier_id' => $this->supplier->id,
        'challan_no' => '3833',
    ])->assertSessionHasNoErrors();

    $bills = GsBillTracking::all();
    expect($bills)->toHaveCount(1)
        ->and($bills->first()->challan_no)->toBe('3833')
        ->and($bills->first()->store_to_scm_date->toDateString())->toBe('2026-11-12');
});

it('opens for Supply Chain General and Admin, and not for Store', function () {
    btReceive($this->supplier, '3832', 10, 100);
    $store = User::factory()->create()->assignRole(Role::findOrCreate('store', 'web'));
    Role::findOrCreate('admin', 'web');
    $admin = User::factory()->create()->assignRole('admin');

    $this->actingAs(btScm())->get(route('store.purchasing.bills.index'))->assertOk()->assertSee('3832')->assertSee('KT Corporation')->assertSee('Bill Tracker');
    $this->actingAs($admin)->get(route('store.purchasing.bills.index'))->assertOk();
    $this->actingAs($store)->get(route('store.purchasing.bills.index'))->assertForbidden();
    $this->actingAs($store)->put(route('store.purchasing.bills.update', GsBillTracking::first()), [])->assertForbidden();

    // View without edit: no Update button, and the edit routes refuse.
    $viewer = User::factory()->create(['status' => 1]);
    $viewer->givePermissionTo(Permission::findOrCreate('store.bill_tracker.view', 'web'));
    $this->actingAs($viewer)->get(route('store.purchasing.bills.index'))->assertOk()->assertDontSee('Update</button>', false);
    $this->actingAs($viewer)->post(route('store.purchasing.bills.advance', GsBillTracking::first()))->assertForbidden();
});

it('dates the next step with Done today, and saves dates in order only', function () {
    btReceive($this->supplier, '3832', 10, 100, '2026-11-10');
    $bill = GsBillTracking::firstOrFail();
    $scm = btScm();

    $this->actingAs($scm)->post(route('store.purchasing.bills.advance', $bill))->assertSessionHasNoErrors();
    expect($bill->fresh()->store_to_scm_date->toDateString())->toBe('2026-12-01')
        ->and($bill->fresh()->currentStage())->toBe('bill_process_date');

    // A step cannot be dated before the one before it, or while an earlier one is empty.
    $payload = fn (array $d) => ['store_to_scm_date' => '2026-11-12'] + $d;
    $this->actingAs($scm)->put(route('store.purchasing.bills.update', $bill), $payload(['bill_process_date' => '2026-11-11']))
        ->assertSessionHasErrors('bill_process_date');
    $this->actingAs($scm)->put(route('store.purchasing.bills.update', $bill), $payload(['bill_check_date' => '2026-11-20']))
        ->assertSessionHasErrors('bill_check_date');
    $this->actingAs($scm)->put(route('store.purchasing.bills.update', $bill), $payload(['bill_process_date' => '2026-12-09']))
        ->assertSessionHasErrors('bill_process_date');

    $this->actingAs($scm)->put(route('store.purchasing.bills.update', $bill), $payload([
        'bill_process_date' => '2026-11-15', 'bill_check_date' => '2026-11-20', 'bill_amount' => '1100', 'remarks' => 'Called supplier',
    ]))->assertSessionHasNoErrors();

    $fresh = $bill->fresh();
    expect($fresh->currentStage())->toBe('bill_release_date')
        ->and($fresh->daysAt('store_to_scm_date'))->toBe(2)
        ->and($fresh->daysAt('bill_process_date'))->toBe(3)
        ->and($fresh->waitingDays())->toBe(11)
        ->and($fresh->amount())->toBe(1100.0)
        ->and($fresh->remarks)->toBe('Called supplier');
});

it('works out days given, closes a bill at the cheque, and counts waiting from the last date', function () {
    btReceive($this->supplier, '3832', 10, 100, '2026-11-01');
    $bill = GsBillTracking::firstOrFail();

    expect($bill->daysGiven())->toBe(30)->and($bill->waitingDays())->toBe(30);

    $bill->forceFill([
        'store_to_scm_date' => '2026-11-03', 'bill_process_date' => '2026-11-04', 'bill_check_date' => '2026-11-06',
        'bill_release_date' => '2026-11-08', 'audit_submission_date' => '2026-11-09', 'audit_release_date' => '2026-11-12',
        'account_submission_date' => '2026-11-13', 'cheque_received_date' => '2026-11-20',
    ])->save();

    expect($bill->isOpen())->toBeFalse()->and($bill->currentStage())->toBeNull()
        ->and($bill->daysGiven())->toBe(19)->and($bill->waitingDays())->toBeNull()
        ->and($bill->daysAt('cheque_received_date'))->toBe(7);
});

it('filters by step, by delay and by supplier, and shows closed bills only when asked', function () {
    $other = GeneralStockSupplier::create(['name' => 'Azim Fabrics']);
    btReceive($this->supplier, 'OLD-1', 1, 100, '2026-11-01');   // waited 30 days at step 1
    btReceive($this->supplier, 'NEW-1', 1, 100, '2026-11-29');   // waited 2 days
    btReceive($other, 'AZ-1', 1, 100, '2026-11-26');             // waited 5 days (amber)
    $done = GsBillTracking::where('challan_no', 'NEW-1')->first();
    $done->forceFill(['store_to_scm_date' => '2026-11-30', 'bill_process_date' => '2026-12-01'])->save();
    GsBillTracking::where('challan_no', 'AZ-1')->first()->forceFill(['cheque_received_date' => '2026-11-27', 'store_to_scm_date' => '2026-11-26', 'bill_process_date' => '2026-11-26', 'bill_check_date' => '2026-11-26', 'bill_release_date' => '2026-11-26', 'audit_submission_date' => '2026-11-26', 'audit_release_date' => '2026-11-26', 'account_submission_date' => '2026-11-26'])->save();
    $scm = btScm();

    $html = fn (array $q) => $this->actingAs($scm)->get(route('store.purchasing.bills.index', $q))->assertOk()->getContent();

    $open = $html([]);
    expect($open)->toContain('OLD-1')->toContain('NEW-1')->not->toContain('AZ-1');
    expect($html(['delay' => 'late']))->toContain('OLD-1')->not->toContain('NEW-1');
    expect($html(['stage' => 'bill_check_date']))->toContain('NEW-1')->not->toContain('OLD-1');
    expect($html(['status' => 'closed']))->toContain('AZ-1')->not->toContain('OLD-1');
    expect($html(['status' => 'all', 'supplier' => $other->id]))->toContain('AZ-1')->not->toContain('OLD-1');
    expect($html(['q' => 'old-1']))->toContain('OLD-1')->not->toContain('NEW-1');
});

it('adds a manual bill, and deletes only a manual one', function () {
    $scm = btScm();

    $this->actingAs($scm)->post(route('store.purchasing.bills.store'), [
        'challan_date' => '2026-11-20', 'challan_no' => 'SRV-9', 'supplier_name' => 'AC Service Co', 'bill_amount' => 4500,
    ])->assertSessionHasNoErrors();
    $manual = GsBillTracking::where('challan_no', 'SRV-9')->firstOrFail();
    expect($manual->source)->toBe('manual')->and($manual->amount())->toBe(4500.0)->and($manual->supplier_name)->toBe('AC Service Co');

    $this->actingAs($scm)->post(route('store.purchasing.bills.store'), ['challan_date' => '2026-11-20', 'bill_amount' => 10])
        ->assertSessionHasErrors('supplier_name');

    btReceive($this->supplier, '3832', 1, 10);
    $received = GsBillTracking::where('challan_no', '3832')->firstOrFail();
    $this->actingAs($scm)->delete(route('store.purchasing.bills.destroy', $received))->assertStatus(422);
    $this->actingAs($scm)->delete(route('store.purchasing.bills.destroy', $manual))->assertSessionHasNoErrors();
    expect(GsBillTracking::where('challan_no', 'SRV-9')->exists())->toBeFalse()->and($received->fresh())->not->toBeNull();
});

it('warns while a Challan / Invoice No is typed when it is already in the tracker', function () {
    $scm = btScm();
    $other = GeneralStockSupplier::create(['name' => 'Other Traders']);
    btReceive($this->supplier, 'INV-500', 3, 100);

    $ask = fn (array $q) => $this->actingAs($scm)->getJson(route('store.purchasing.bills.check-challan', $q))->assertOk()->json();

    // The same supplier's number: a double entry.
    $same = $ask(['challan_no' => ' inv-500 ', 'supplier_id' => $this->supplier->id]);
    expect($same['same'])->toHaveCount(1)->and($same['other'])->toBeEmpty()->and($same['same'][0]['supplier'])->toBe('KT Corporation');

    // Another supplier using the number: only a heads-up.
    $diff = $ask(['challan_no' => 'INV-500', 'supplier_id' => $other->id]);
    expect($diff['same'])->toBeEmpty()->and($diff['other'])->toHaveCount(1);

    // A supplier typed by name is matched too; an unused number, or none, finds nothing.
    expect($ask(['challan_no' => 'INV-500', 'supplier_name' => 'kt corporation'])['same'])->toHaveCount(1)
        ->and($ask(['challan_no' => 'NEW-1', 'supplier_id' => $this->supplier->id]))->toBe(['same' => [], 'other' => []])
        ->and($ask([]))->toBe(['same' => [], 'other' => []]);

    // Editing a bill does not warn about itself.
    $bill = GsBillTracking::where('challan_no', 'INV-500')->firstOrFail();
    expect($ask(['challan_no' => 'INV-500', 'supplier_id' => $this->supplier->id, 'except' => $bill->id])['same'])->toBeEmpty();

    // The Add a Bill and Update dialogs carry the check.
    $this->actingAs($scm)->get(route('store.purchasing.bills.index'))->assertOk()->assertSee('data-challan-check', false)->assertSee('check-challan', false);
});

it('saves the alert days, and refuses red before amber', function () {
    $scm = btScm();

    $this->actingAs($scm)->post(route('store.purchasing.bills.settings'), ['warn_days' => 4, 'late_days' => 6])->assertSessionHasNoErrors();
    expect(BillTracker::warnDays())->toBe(4)->and(BillTracker::lateDays())->toBe(6);

    $this->actingAs($scm)->post(route('store.purchasing.bills.settings'), ['warn_days' => 8, 'late_days' => 6])->assertSessionHasErrors('late_days');
});

it('downloads the tracker as Excel', function () {
    btReceive($this->supplier, '3832', 10, 100);

    $this->actingAs(btScm())->get(route('store.purchasing.bills.export'))->assertOk()
        ->assertHeader('content-disposition');
});

it('reminds the people who update the tracker once, about bills waiting too long', function () {
    $scm = btScm();
    btReceive($this->supplier, 'OLD-1', 1, 100, '2026-11-01');
    btReceive($this->supplier, 'NEW-1', 1, 100, '2026-11-30');

    expect(app(BillTracker::class)->remindLate())->toBe(1);
    expect(app(BillTracker::class)->remindLate())->toBe(1);

    $notes = AppNotification::where('user_id', $scm->id)->where('type', 'bill_tracker_late')->get();
    expect($notes)->toHaveCount(1)->and($notes->first()->message)->toContain('1 bill has waited 7 days');

    // Nothing late: nobody is told.
    GsBillTracking::where('challan_no', 'OLD-1')->update(['store_to_scm_date' => '2026-12-01']);
    expect(app(BillTracker::class)->remindLate())->toBe(0);
});

it('builds a row for every bill already received', function () {
    btReceive($this->supplier, '3832', 10, 100);
    btReceive($this->supplier, '3833', 10, 100);
    GsBillTracking::query()->delete();

    expect(app(BillTracker::class)->rebuildAll())->toBe(2)->and(GsBillTracking::count())->toBe(2);
    app(BillTracker::class)->rebuildAll();
    expect(GsBillTracking::count())->toBe(2);
});

it('edits the challan no of a bill from the Update dialog, receiving lines included', function () {
    $line = btReceive($this->supplier, '3832', 10, 100, '2026-11-10', 'NOV26-0001');
    btReceive($this->supplier, '9000', 1, 10, '2026-11-10', 'NOV26-0002');
    $bill = GsBillTracking::where('challan_no', '3832')->firstOrFail();
    $bill->forceFill(['store_to_scm_date' => '2026-11-12'])->save();
    $scm = btScm();
    $url = route('store.purchasing.bills.update', $bill);

    // A number the supplier already has is refused; a blank one on a received bill too.
    $this->actingAs($scm)->put($url, ['challan_no' => '9000'])->assertSessionHasErrors('challan_no');
    $this->actingAs($scm)->put($url, ['challan_no' => ''])->assertSessionHasErrors('challan_no');

    $this->actingAs($scm)->put($url, ['challan_no' => ' INV-77 ', 'store_to_scm_date' => '2026-11-12'])->assertSessionHasNoErrors();

    expect($bill->fresh()->challan_no)->toBe('INV-77')
        ->and($bill->fresh()->store_to_scm_date->toDateString())->toBe('2026-11-12')
        ->and($line->fresh()->challan_no)->toBe('INV-77')
        ->and(GsBillTracking::count())->toBe(2);

    // A manual bill just takes the new number.
    $this->actingAs($scm)->post(route('store.purchasing.bills.store'), ['challan_date' => '2026-11-20', 'challan_no' => 'SRV-9', 'supplier_name' => 'AC Service Co', 'bill_amount' => 10]);
    $manual = GsBillTracking::where('challan_no', 'SRV-9')->firstOrFail();
    $this->actingAs($scm)->put(route('store.purchasing.bills.update', $manual), ['challan_no' => 'SRV-10'])->assertSessionHasNoErrors();
    expect($manual->fresh()->challan_no)->toBe('SRV-10');
});

it('never makes a second row for the same supplier and challan no', function () {
    $scm = btScm();

    // A bill SCM added by hand, with its steps started, becomes the receiving's bill when Store records it.
    $this->actingAs($scm)->post(route('store.purchasing.bills.store'), [
        'challan_date' => '2026-11-10', 'challan_no' => '2585', 'general_stock_supplier_id' => $this->supplier->id, 'bill_amount' => 7000,
    ])->assertSessionHasNoErrors();
    $manual = GsBillTracking::where('challan_no', '2585')->firstOrFail();
    $manual->forceFill(['store_to_scm_date' => '2026-11-12'])->save();

    btReceive($this->supplier, ' 2585 ', 10, 700, '2026-11-10', 'NOV26-0009');

    expect(GsBillTracking::count())->toBe(1);
    $bill = GsBillTracking::firstOrFail();
    expect($bill->id)->toBe($manual->id)->and($bill->source)->toBe('receiving')
        ->and($bill->store_to_scm_date->toDateString())->toBe('2026-11-12')
        ->and((float) $bill->bill_amount)->toBe(7000.0)
        ->and((float) $bill->auto_amount)->toBe(7000.0)
        ->and($bill->grn_nos)->toBe('NOV26-0009');

    // Adding it again by hand is refused, in any letter case, and so is renaming another bill to it.
    $this->actingAs($scm)->post(route('store.purchasing.bills.store'), [
        'challan_date' => '2026-11-10', 'challan_no' => '2585', 'supplier_name' => 'kt corporation', 'bill_amount' => 1,
    ])->assertSessionHasErrors('challan_no');
    expect(GsBillTracking::count())->toBe(1);

    $other = GsBillTracking::create(['link_key' => 'm|x', 'source' => 'manual', 'supplier_name' => 'KT Corporation', 'challan_no' => '9', 'challan_date' => '2026-11-10', 'bill_amount' => 5]);
    $this->actingAs($scm)->put(route('store.purchasing.bills.update', $other), ['challan_no' => '2585'])->assertSessionHasErrors('challan_no');

    // Rows that are already duplicates are folded together by the command.
    GsBillTracking::create(['link_key' => 'm|y', 'source' => 'manual', 'general_stock_supplier_id' => $this->supplier->id, 'supplier_name' => 'KT Corporation', 'challan_no' => '2585', 'challan_date' => '2026-11-10', 'bill_amount' => 7000, 'remarks' => 'from the duplicate']);
    $this->artisan('bills:merge-duplicates')->assertSuccessful();
    expect(GsBillTracking::where('challan_no', '2585')->count())->toBe(2);
    $this->artisan('bills:merge-duplicates --apply')->assertSuccessful();
    expect(GsBillTracking::where('challan_no', '2585')->count())->toBe(1)
        ->and(GsBillTracking::where('challan_no', '2585')->first()->remarks)->toBe('from the duplicate');
});
