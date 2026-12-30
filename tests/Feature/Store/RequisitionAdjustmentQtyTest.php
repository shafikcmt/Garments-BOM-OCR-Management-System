<?php

use App\Models\ItemCategory;
use App\Models\PurchaseRequisition;
use App\Models\PurchaseRequisitionAction;
use App\Models\PurchaseRequisitionItem;
use App\Models\StockItem;
use App\Models\User;
use App\Services\MonthlyRequisitionReportService;
use App\Services\PurchaseRequisitionService;
use App\Services\RequisitionWorkflow;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Adj. Qty (owner, 2026-12-30): on a Final Requisition the Store may raise or
 * lower To Be Procured and the Amount follows; the extra months of that item
 * become Adj. Qty x months. Final Requisitions made before it are left as they were.
 */
beforeEach(function () {
    Carbon::setTestNow('2026-12-30 10:00:00');
    $this->withoutVite();
    $this->approvers = requisitionApprovers();
});

afterEach(fn () => Carbon::setTestNow());

function adjUser(string $role = 'store', array $permissions = ['store.requisition.create']): User
{
    $user = User::factory()->create()->assignRole(Role::findOrCreate($role, 'web'));
    foreach (['store.requisition.view', ...$permissions] as $p) {
        $user->givePermissionTo(Permission::findOrCreate($p, 'web'));
    }

    return $user;
}

/** A received department sheet: Oil 10 at 100, Needle 40 at 5. */
function adjReceived(User $store): PurchaseRequisition
{
    static $n = 0;
    $sheet = new PurchaseRequisition;
    $sheet->forceFill([
        'requisition_no' => 'AQ-'.++$n, 'requisition_date' => '2026-12-20', 'mode' => PurchaseRequisition::MODE_MULTI,
        'level' => PurchaseRequisition::LEVEL_DEPARTMENT, 'requisition_type' => PurchaseRequisition::TYPE_MONTHLY,
        'department_role' => 'production', 'status' => PurchaseRequisition::STATUS_STORE_REVIEWED,
        'department_review_status' => PurchaseRequisition::DEPT_REVIEW_APPROVED,
        'store_ack_at' => now(), 'store_ack_by' => $store->id, 'created_by' => $store->id,
    ])->save();
    $category = ItemCategory::firstOrCreate(['name' => 'Consumables']);
    foreach (['Oil' => [10, 100], 'Needle' => [40, 5]] as $name => [$qty, $rate]) {
        $item = StockItem::firstOrCreate(['name' => $name], ['uom' => 'Pc', 'is_active' => true, 'item_category_id' => $category->id]);
        PurchaseRequisitionItem::create([
            'purchase_requisition_id' => $sheet->id, 'stock_item_id' => $item->id, 'sort_order' => 0, 'user_dept' => 'Cutting',
            'qty_requested' => $qty, 'to_be_procured_qty' => $qty, 'rate_appx' => $rate, 'amount' => $qty * $rate,
        ]);
    }

    return $sheet->fresh();
}

function adjKey(string $name): string
{
    return app(PurchaseRequisitionService::class)->lineKey(['stock_item_id' => StockItem::where('name', $name)->value('id')]);
}

/** Merge one received sheet with these choices, and give last month's consumption to plan from. */
function adjFinal(User $store, array $choices = [], array $months = ['0', '2']): PurchaseRequisition
{
    $source = adjReceived($store);
    test()->actingAs($store)->post(route('store.stock.requisitions.merge'), [
        'ids' => [$source->id], 'months' => $months, 'lines_json' => json_encode((object) $choices),
    ])->assertSessionHasNoErrors()->assertRedirect();
    $final = $source->fresh()->mergedInto;
    $final->items()->update(['consumption_last_month_snapshot' => 20]);

    return $final->fresh();
}

function adjLine(PurchaseRequisition $final, string $name): PurchaseRequisitionItem
{
    return $final->items()->whereHas('stockItem', fn ($q) => $q->where('name', $name))->firstOrFail();
}

function adjSave(User $user, PurchaseRequisition $final, array $adjustments, ?string $reason = null)
{
    return test()->actingAs($user)->post(route('store.stock.requisitions.adjustments', $final), [
        'adjustments_json' => json_encode((object) $adjustments), 'adjustment_reason' => $reason,
    ]);
}

it('saves the Adj. Qty typed on Review Before Merge, and the Amount follows', function () {
    $store = adjUser();
    $final = adjFinal($store, [adjKey2('Oil', $store) => ['adjustment' => '7']]);

    $oil = adjLine($final, 'Oil');
    expect($final->uses_adjustment)->toBeTrue()
        ->and((float) $oil->qty_requested)->toBe(10.0)          // the request itself is untouched
        ->and($oil->calculatedProcureQty())->toBe(10.0)
        ->and((float) $oil->adjustment_qty)->toBe(7.0)
        ->and((float) $oil->to_be_procured_qty)->toBe(7.0)
        ->and((float) $oil->amount)->toBe(700.0)
        ->and($oil->planFor(2))->toBe(['qty' => 14.0, 'rate' => 100.0, 'value' => 1400.0]);

    $needle = adjLine($final, 'Needle');
    expect($needle->adjustment_qty)->toBeNull()->and((float) $needle->amount)->toBe(200.0)
        ->and($needle->planFor(2)['qty'])->toBe(44.0);
});

/** The key of an item that may not exist yet: made as adjReceived() makes it. */
function adjKey2(string $name, User $store): string
{
    StockItem::firstOrCreate(['name' => $name], ['uom' => 'Pc', 'is_active' => true, 'item_category_id' => ItemCategory::firstOrCreate(['name' => 'Consumables'])->id]);

    return adjKey($name);
}

it('raises, lowers and clears an Adj. Qty on the draft, and records it', function () {
    $store = adjUser();
    $final = adjFinal($store);
    $id = adjLine($final, 'Oil')->id;

    $this->actingAs($store)->get(route('store.stock.requisitions.show', $final))->assertOk()
        ->assertSee('Adj. Qty')->assertSee('Save Adj. Qty')->assertSee('To Be Procured for 2 months');

    adjSave($store, $final, [$id => 25])->assertSessionHasNoErrors();
    $line = adjLine($final, 'Oil');
    expect((float) $line->to_be_procured_qty)->toBe(25.0)->and((float) $line->amount)->toBe(2500.0)
        ->and($line->planFor(2)['value'])->toBe(5000.0);

    $action = $final->actions()->first();
    expect($action->action)->toBe(PurchaseRequisitionAction::QTY_CHANGED)
        ->and($action->meta['lines'])->toHaveCount(1)
        ->and($action->meta['lines'][0])->toMatchArray(['item' => 'Oil', 'old_qty' => 10, 'new_qty' => 25]);

    // 0 is an adjustment (buy nothing); a blank goes back to the calculated figure.
    adjSave($store, $final, [$id => 0]);
    expect((float) adjLine($final, 'Oil')->amount)->toBe(0.0)->and(adjLine($final, 'Oil')->planFor(2)['qty'])->toBe(0.0);
    adjSave($store, $final, [$id => '']);
    $line = adjLine($final, 'Oil');
    expect($line->adjustment_qty)->toBeNull()
        ->and((float) $line->amount)->toBe(1000.0)->and($line->planFor(2)['qty'])->toBe(44.0);

    foreach ([-1, 2.5, 'abc'] as $bad) {
        adjSave($store, $final, [$id => $bad])->assertSessionHasErrors('adjustments.'.$id);
    }
    adjSave($store, $final, [])->assertSessionHasErrors('adjustments');
    adjSave($store, $final, [999999 => 1])->assertSessionHasErrors('adjustments');
});

it('keeps an Adj. Qty when the draft is saved or submitted, and drops it when the quantity changes', function () {
    $store = adjUser();
    $final = adjFinal($store);
    adjSave($store, $final, [adjLine($final, 'Oil')->id => 7, adjLine($final, 'Needle')->id => 50]);

    $this->actingAs($store)->get(route('store.stock.requisitions.edit', $final))->assertOk()->assertSee('adjustment_qty');
    $items = $final->items()->get()->map(fn ($l) => [
        'id' => $l->id, 'stock_item_id' => $l->stock_item_id, 'rate_appx' => $l->rate_appx,
        'qty_requested' => $l->displayName() === 'Needle' ? 45 : $l->qty_requested,
    ])->all();
    $this->actingAs($store)->put(route('store.stock.requisitions.update', $final), [
        'action' => 'submit', 'mode' => PurchaseRequisition::MODE_MULTI, 'requisition_date' => $final->requisition_date->toDateString(), 'items' => $items,
    ])->assertSessionHasNoErrors();

    $oil = adjLine($final, 'Oil');
    expect($final->fresh()->status)->toBe(PurchaseRequisition::STATUS_SUBMITTED)
        ->and((float) $oil->to_be_procured_qty)->toBe(7.0)->and((float) $oil->amount)->toBe(700.0)
        ->and($oil->planFor(2)['qty'])->toBe(14.0)
        ->and((float) adjLine($final, 'Needle')->to_be_procured_qty)->toBe(45.0)
        ->and(adjLine($final, 'Needle')->adjustment_qty)->toBeNull();
});

it('lets the Store head adjust at their stage with a reason, and nobody else once it is submitted', function () {
    $store = adjUser();
    $head = $this->approvers['store_head'];
    $head->assignRole(Role::findOrCreate('store', 'web'))->givePermissionTo('store.requisition.view');
    $final = adjFinal($store);
    $id = adjLine($final, 'Oil')->id;

    $outsider = adjUser('production');
    adjSave($outsider, $final, [$id => 1])->assertNotFound();

    $this->actingAs($store)->put(route('store.stock.requisitions.update', $final), [
        'action' => 'submit', 'mode' => PurchaseRequisition::MODE_MULTI, 'requisition_date' => $final->requisition_date->toDateString(),
        'items' => $final->items()->get()->map(fn ($l) => ['id' => $l->id, 'stock_item_id' => $l->stock_item_id, 'qty_requested' => $l->qty_requested, 'rate_appx' => $l->rate_appx])->all(),
    ])->assertSessionHasNoErrors();

    adjSave($store, $final, [$id => 1])->assertForbidden();
    adjSave($head, $final, [$id => 6])->assertSessionHasErrors('adjustment_reason');
    adjSave($head, $final, [$id => 6], 'Enough for the month')->assertSessionHasNoErrors();
    expect((float) adjLine($final, 'Oil')->amount)->toBe(600.0)
        ->and($final->actions()->first()->comment)->toContain('Enough for the month');

    // Change Quantities replaces the request the adjustment was made against.
    $this->actingAs($head)->post(route('store.stock.requisitions.stage-quantities', $final), ['qty' => [$id => 0], 'comment' => 'Not needed'])->assertSessionHasNoErrors();
    expect((float) adjLine($final, 'Oil')->to_be_procured_qty)->toBe(0.0);
    adjSave($head, $final, [$id => 6], 'Again')->assertSessionHasErrors('adjustments');

    // An approver outside the Store sees the usual layout: no Adj. Qty, no stock.
    $this->actingAs($head)->post(route('store.stock.requisitions.stage-approve', $final))->assertSessionHasNoErrors();
    $hr = $this->approvers['hr'];
    expect(app(RequisitionWorkflow::class)->canAct($final->fresh(), $hr))->toBeTrue();
    adjSave($hr, $final, [adjLine($final, 'Needle')->id => 1], 'x')->assertForbidden();
    $this->actingAs($hr)->get(route('store.stock.requisitions.show', $final))->assertOk()
        ->assertViewHas('showAdjustment', false)->assertDontSee('To Be Procured for 2 months');
});

it('leaves a Final Requisition from before Adj. Qty as it was', function () {
    $store = adjUser();
    $final = adjFinal($store);
    $final->update(['uses_adjustment' => false]);

    $this->actingAs($store)->get(route('store.stock.requisitions.show', $final))->assertOk()
        ->assertViewHas('showAdjustment', false)->assertDontSee('Save Adj. Qty');
    adjSave($store, $final, [adjLine($final, 'Oil')->id => 1])->assertForbidden();
});

it('prints Adj. Qty on the PDF and Excel, with formulas that follow it', function () {
    $store = adjUser();
    $final = adjFinal($store, [], ['0', '2', '3']);
    adjSave($store, $final, [adjLine($final, 'Oil')->id => 7])->assertSessionHasNoErrors();

    foreach (['', 'category'] as $view) {
        $this->actingAs($store)->get(route('store.stock.requisitions.pdf', [$final, 'view' => $view]))->assertOk();
    }

    $path = tempnam(sys_get_temp_dir(), 'aq').'.xlsx';
    file_put_contents($path, $this->actingAs($store)->get(route('store.stock.requisitions.excel', $final))->assertOk()->streamedContent());
    $ws = IOFactory::load($path)->getSheet(0);
    @unlink($path);

    for ($r = 1; $ws->getCell('A'.$r)->getValue() !== 'SL'; $r++) {
        expect($r)->toBeLessThan(30);
    }
    $c = 1;
    while ($ws->getCell([$c, $r + 1])->getValue() !== 'Qty Requested') {
        expect(++$c)->toBeLessThan(30);
    }
    $cells = function (int $row, bool $raw = false) use ($ws, $c) {
        return array_map(fn (int $i) => $raw ? $ws->getCell([$c + $i, $row])->getValue() : (float) $ws->getCell([$c + $i, $row])->getCalculatedValue(), range(7, 16));
    };
    $heads = array_map(fn (int $i) => $ws->getCell([$c + $i, $r + 1])->getValue(), range(7, 14));
    expect($heads)->toBe(['Qty', 'Adj. Qty', 'Rate Appx.', 'Amount', 'Qty', 'Rate', 'Value', 'Qty']);

    // By name inside the category: Needle, Oil, then the sum and the total.
    expect($cells($r + 3))->toBe([10.0, 7.0, 100.0, 700.0, 14.0, 100.0, 1400.0, 21.0, 100.0, 2100.0])
        ->and($cells($r + 2))->toBe([40.0, 40.0, 5.0, 200.0, 44.0, 5.0, 220.0, 66.0, 5.0, 330.0]);
    $raw = $cells($r + 2, true);
    expect($raw[1])->toStartWith('=')->and($cells($r + 3, true)[1])->toEqual(7);
    expect($cells($r + 4)[0])->toBe(50.0)->and($cells($r + 4)[1])->toBe(47.0)->and($cells($r + 4)[3])->toBe(900.0)
        ->and($cells($r + 5)[3])->toBe(900.0)->and($cells($r + 5)[6])->toBe(1620.0)->and($cells($r + 5)[9])->toBe(2430.0);
});

it('carries Adj. Qty into the Monthly Report, screen and Excel, by item and by section', function () {
    $store = adjUser();
    $final = adjFinal($store);
    adjSave($store, $final, [adjLine($final, 'Oil')->id => 7]);
    $final->update(['status' => PurchaseRequisition::STATUS_SUBMITTED]);

    $report = app(MonthlyRequisitionReportService::class);
    foreach ([MonthlyRequisitionReportService::VIEW_ALL, MonthlyRequisitionReportService::VIEW_SECTION] as $view) {
        $row = $report->rows(Carbon::parse('2026-12-01'), [], $view)->firstWhere('item_name', 'Oil');
        expect($row['to_be_procured'])->toBe(7.0)->and($row['amount'])->toBe(700.0)
            ->and(\App\Support\PlanningQty::forRow($row, 2)['qty'])->toBe(14.0);
    }

    $path = tempnam(sys_get_temp_dir(), 'aq').'.xlsx';
    file_put_contents($path, $this->actingAs($store)->get(route('store.stock.requisitions.report.excel', ['month' => '2026-12', 'months' => ['2']]))->assertOk()->streamedContent());
    $ws = IOFactory::load($path)->getSheet(0);
    @unlink($path);
    $found = null;
    foreach ($ws->toArray(null, true, false, false) as $row) {
        if (($row[1] ?? null) === 'Oil') {
            $found = $row;
        }
    }
    // SL..User Dept. (6), stock (4), last purchase (3), then Qty, Rate, Amount and Qty, Rate, Value.
    expect(array_map('floatval', array_slice($found, 13, 6)))->toBe([7.0, 100.0, 700.0, 14.0, 100.0, 1400.0]);
});

it('takes a large cut off several sections so they still add up to the item', function () {
    $store = adjUser();
    $final = adjFinal($store);
    $final->update(['status' => PurchaseRequisition::STATUS_SUBMITTED]);
    $line = adjLine($final, 'Oil');
    foreach (['Sewing', 'Quality'] as $section) {
        $line->replicate()->fill(['user_dept' => $section])->save();
    }
    $line->update(['adjustment_qty' => 0, 'to_be_procured_qty' => 0, 'amount' => 0]);
    $line->newQuery()->where('user_dept', 'Sewing')->update(['adjustment_qty' => 0, 'to_be_procured_qty' => 0, 'amount' => 0]);

    $report = app(MonthlyRequisitionReportService::class);
    $month = Carbon::parse('2026-12-01');
    $sum = fn (string $view) => $report->rows($month, [], $view)->where('item_name', 'Oil')->sum('to_be_procured');
    expect($sum(MonthlyRequisitionReportService::VIEW_ALL))->toBe(10.0)
        ->and($sum(MonthlyRequisitionReportService::VIEW_SECTION))->toBe(10.0);
});
