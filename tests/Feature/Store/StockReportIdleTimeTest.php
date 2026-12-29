<?php

use App\Models\StockIssue;
use App\Models\StockItem;
use App\Models\StockPurchase;
use App\Models\User;
use App\Services\GeneralStockReportService;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Stock Report: Idle Time on every item with stock, and the short Order? badges. */
beforeEach(fn () => Carbon::setTestNow('2026-12-29 10:00:00'));
afterEach(fn () => Carbon::setTestNow());

function idleItem(string $name, array $attributes = []): StockItem
{
    return StockItem::create(array_merge([
        'name' => $name, 'uom' => 'Pcs', 'is_active' => true, 'opening_qty' => 10, 'opening_as_on' => '2026-08-01',
    ], $attributes));
}

function idleRows(array $filters = []): \Illuminate\Support\Collection
{
    return app(GeneralStockReportService::class)
        ->rows(Carbon::parse('2026-12-01'), $filters)
        ->keyBy(fn ($r) => $r['item']->name);
}

it('shows an idle time on every item with stock, counted from its last movement', function () {
    $received = idleItem('Received last');
    StockIssue::create(['stock_item_id' => $received->id, 'issue_date' => '2026-11-11', 'qty' => 1]);
    StockPurchase::create(['stock_item_id' => $received->id, 'purchase_date' => '2026-11-30', 'qty' => 5]);

    $issued = idleItem('Issued last');
    StockPurchase::create(['stock_item_id' => $issued->id, 'purchase_date' => '2026-11-30', 'qty' => 5]);
    StockIssue::create(['stock_item_id' => $issued->id, 'issue_date' => '2026-12-12', 'qty' => 1]);

    idleItem('Never moved');
    idleItem('No dates at all', ['opening_as_on' => null]);

    $empty = idleItem('Empty');
    StockIssue::create(['stock_item_id' => $empty->id, 'issue_date' => '2026-12-01', 'qty' => 10]);

    idleItem('Not counted', ['opening_as_on' => '2027-01-01']);

    $rows = idleRows();

    expect($rows['Received last']['idle_days'])->toBe(29)
        ->and($rows['Issued last']['idle_days'])->toBe(17)
        ->and($rows['Issued last']['idle_reason'])->toBe('Last issued 12-Dec-2026')
        ->and($rows['Never moved']['idle_text'])->toBe('4 m 28 d')
        ->and($rows['No dates at all']['idle_days'])->toBe(0)
        ->and($rows['Empty']['idle_days'])->toBeNull()
        ->and($rows['Not counted']['idle_days'])->toBeNull();

    expect(idleRows(['idle' => '30'])->keys()->all())->toBe(['Never moved'])
        ->and(idleRows(['idle' => 'any']))->toHaveCount(4);
});

it('prints a short status word with the full name as its tooltip', function () {
    Role::findOrCreate('store', 'web');
    Permission::findOrCreate('store.items.view', 'web');
    $user = User::factory()->create()->assignRole('store');
    $user->givePermissionTo('store.items.view');

    idleItem('Empty', ['opening_qty' => 0]);

    $this->actingAs($user->fresh())
        ->get(route('store.stock.ledger', ['month' => '2026-12', 'partial' => 1]))
        ->assertOk()
        ->assertSee('title="Out of Stock"', false)
        ->assertSee('</i>Out</span>', false);
});
