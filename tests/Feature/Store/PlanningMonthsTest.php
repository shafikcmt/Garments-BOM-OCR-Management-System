<?php

use App\Models\ItemCategory;
use App\Models\PurchaseRequisition;
use App\Models\PurchaseRequisitionItem;
use App\Models\StockItem;
use App\Models\User;
use App\Support\PlanningMonths;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * The user chooses the "To Be Procured for N months" groups (owner,
 * 2026-12-29): when merging, on the sheet, and on the Monthly Report. A sheet
 * nobody chose for keeps 2 and 3.
 */
beforeEach(function () {
    Carbon::setTestNow('2026-12-29 10:00:00');
    requisitionApprovers();
});

afterEach(fn () => Carbon::setTestNow());

function pmUser(string $role = 'store', array $permissions = ['store.requisition.create']): User
{
    $user = User::factory()->create()->assignRole(Role::findOrCreate($role, 'web'));
    foreach (['store.requisition.view', ...$permissions] as $p) {
        $user->givePermissionTo(Permission::findOrCreate($p, 'web'));
    }

    return $user;
}

function pmSheet(User $by, array $over = []): PurchaseRequisition
{
    static $n = 0;
    $n++;
    $sheet = new PurchaseRequisition;
    $sheet->forceFill($over + [
        'requisition_no' => 'PM-'.$n, 'requisition_date' => '2026-12-20', 'mode' => PurchaseRequisition::MODE_MULTI,
        'level' => PurchaseRequisition::LEVEL_FINAL, 'status' => PurchaseRequisition::STATUS_SUBMITTED, 'created_by' => $by->id,
    ])->save();
    $item = StockItem::firstOrCreate(['name' => 'Gel Pen'], ['uom' => 'Pc', 'is_active' => true]);
    PurchaseRequisitionItem::create([
        'purchase_requisition_id' => $sheet->id, 'stock_item_id' => $item->id, 'sort_order' => 0,
        'item_category_id' => ItemCategory::firstOrCreate(['name' => 'Stationery'])->id,
        'qty_requested' => 10, 'stock_in_hand_snapshot' => 2, 'safety_stock_snapshot' => 0, 'consumption_last_month_snapshot' => 20,
        'to_be_procured_qty' => 8, 'rate_appx' => 100, 'amount' => 800,
    ]);

    return $sheet->fresh();
}

/** Group headings and first item row of a workbook's first sheet, plus its last column. */
function pmWorkbook(string $binary): array
{
    $path = tempnam(sys_get_temp_dir(), 'pm').'.xlsx';
    file_put_contents($path, $binary);
    $ws = IOFactory::load($path)->getSheet(0);
    @unlink($path);

    for ($r = 1; $ws->getCell('A'.$r)->getValue() !== 'SL'; $r++) {
        expect($r)->toBeLessThan(30);
    }

    $groups = [];
    for ($c = 1; $c <= Coordinate::columnIndexFromString($ws->getHighestDataColumn()); $c++) {
        if (preg_match('/^To Be Procured for (\d+) month/', (string) $ws->getCell([$c, $r])->getValue(), $m)) {
            $groups[(int) $m[1]] = (float) $ws->getCell([$c, $r + 2])->getCalculatedValue();
        }
    }

    return [$groups, Coordinate::columnIndexFromString($ws->getHighestDataColumn())];
}

it('cleans a choice, and falls back to 2 and 3 only when nothing was chosen', function () {
    expect(PlanningMonths::clean(null))->toBe([2, 3])
        ->and(PlanningMonths::clean([]))->toBe([])
        ->and(PlanningMonths::clean(['0', '6', '2', '6', '13', '1', 'x']))->toBe([2, 6])
        ->and(PlanningMonths::clean([2, 3, 4, 5, 6]))->toHaveCount(PlanningMonths::MAX_GROUPS)
        ->and(PlanningMonths::label([]))->toBe('1')
        ->and(PlanningMonths::label([2, 6]))->toBe('1, 2, 6');
});

it('prints 2 and 3 months on a sheet nobody chose for, and the chosen months after a change', function () {
    $store = pmUser();
    $sheet = pmSheet($store);
    $excel = fn () => pmWorkbook($this->actingAs($store)->get(route('store.stock.requisitions.excel', $sheet))->assertOk()->streamedContent());

    // 1 month: 10 - 2 = 8. The others: 20 x months x 1.1.
    expect($excel())->toBe([[1 => 8.0, 2 => 44.0, 3 => 66.0], 24]);

    $save = fn (array $months) => $this->actingAs($store)
        ->post(route('store.stock.requisitions.planning-months', $sheet), ['months' => $months]);

    $save(['0', '4', '6', '12'])->assertSessionHasNoErrors()->assertRedirect();
    expect($sheet->fresh()->planningMonths())->toBe([4, 6, 12])
        ->and($excel())->toBe([[1 => 8.0, 4 => 88.0, 6 => 132.0, 12 => 264.0], 27]);

    $save(['0'])->assertSessionHasNoErrors();
    expect($sheet->fresh()->planningMonths())->toBe([])
        ->and($excel())->toBe([[1 => 8.0], 18]);

    $save(['0', '2', '3', '4', '5', '6'])->assertSessionHasErrors('months');
    $save(['0', '13'])->assertSessionHasErrors('months.1');
    // The purchase figures never move.
    expect((float) $sheet->fresh()->items->first()->to_be_procured_qty)->toBe(8.0);

    foreach (['', 'category'] as $view) {
        $this->actingAs($store)->get(route('store.stock.requisitions.pdf', [$sheet, 'view' => $view]))->assertOk();
    }
});

it('lets only the Store change the months, and only before approval', function () {
    $store = pmUser();
    $post = fn ($user, $sheet) => $this->actingAs($user)->post(route('store.stock.requisitions.planning-months', $sheet), ['months' => ['0', '5']]);

    $approved = pmSheet($store, ['status' => PurchaseRequisition::STATUS_APPROVED]);
    $post($store, $approved)->assertForbidden();
    $this->actingAs($store)->get(route('store.stock.requisitions.show', $approved))->assertOk()->assertDontSee('name="months[]"', false);

    $individual = pmSheet($store, ['level' => PurchaseRequisition::LEVEL_DEPARTMENT, 'requisition_type' => PurchaseRequisition::TYPE_INDIVIDUAL]);
    $post($store, $individual)->assertForbidden();

    $department = pmUser('production');
    $own = pmSheet($department, ['level' => PurchaseRequisition::LEVEL_DEPARTMENT, 'requisition_type' => PurchaseRequisition::TYPE_MONTHLY, 'department_role' => 'production']);
    $post($department, $own)->assertForbidden();

    $open = pmSheet($store);
    $this->actingAs($store)->get(route('store.stock.requisitions.show', $open))->assertOk()->assertSee('name="months[]"', false);
});

it('stores the months picked on Review Before Merge on the Final Requisition', function () {
    $store = pmUser();
    $source = fn () => pmSheet($store, [
        'level' => PurchaseRequisition::LEVEL_DEPARTMENT, 'requisition_type' => PurchaseRequisition::TYPE_MONTHLY,
        'department_role' => 'production', 'status' => PurchaseRequisition::STATUS_STORE_REVIEWED,
        'department_review_status' => PurchaseRequisition::DEPT_REVIEW_APPROVED, 'store_ack_at' => now(), 'store_ack_by' => $store->id,
    ]);

    $first = $source();
    expect($first->isReadyToMerge())->toBeTrue();
    $this->actingAs($store)->get(route('store.stock.requisitions.merge-review', ['ids' => [$first->id]]))->assertOk()
        ->assertSee('name="months[]"', false)->assertSee('1, 2, 3');

    $this->actingAs($store)->post(route('store.stock.requisitions.merge'), ['ids' => [$first->id], 'months' => ['0', '6', '4']])
        ->assertSessionHasNoErrors()->assertCookie(PlanningMonths::COOKIE, '4,6');
    expect($first->fresh()->mergedInto->planningMonths())->toBe([4, 6]);

    // A merge that never sent the boxes keeps the usual months.
    $second = $source();
    $this->actingAs($store)->post(route('store.stock.requisitions.merge'), ['ids' => [$second->id]])->assertSessionHasNoErrors();
    expect($second->fresh()->mergedInto->planning_months)->toBeNull()
        ->and($second->fresh()->mergedInto->planningMonths())->toBe([2, 3]);
});

it('shows the chosen months on the Monthly Report, its PDF and Excel, and remembers them', function () {
    $store = pmUser();
    pmSheet($store);
    $url = fn (string $route, array $query = []) => route('store.stock.requisitions.'.$route, ['month' => '2026-12'] + $query);

    $this->actingAs($store)->get($url('report'))->assertOk()
        ->assertSee('To Be Procured for 2 months')->assertSee('To Be Procured for 3 months');

    $this->get($url('report', ['months' => ['0', '1', '2', '6']]))->assertOk()
        ->assertCookie(PlanningMonths::COOKIE, '2,6')
        ->assertSee('To Be Procured for 6 months')->assertDontSee('To Be Procured for 3 months')
        ->assertSee('13,200.00');  // 20 x 6 x 1.1 = 132 at 100

    $this->withCookie(PlanningMonths::COOKIE, '5')->get($url('report'))->assertOk()
        ->assertSee('To Be Procured for 5 months')->assertDontSee('To Be Procured for 2 months');

    // The address wins over the remembered choice; [0] is "1 month only".
    $this->withCookie(PlanningMonths::COOKIE, '5')->get($url('report', ['months' => ['0']]))->assertOk()
        ->assertSee('To Be Procured for 1 month')->assertDontSee('To Be Procured for 5 months');

    [$groups] = pmWorkbook($this->get($url('report.excel', ['months' => ['4']]))->assertOk()->streamedContent());
    expect($groups)->toBe([1 => 8.0, 4 => 88.0]);

    foreach (['all', 'section'] as $view) {
        $this->get($url('report.pdf', ['view' => $view, 'months' => ['2', '3', '6', '12']]))->assertOk();
    }
});

it('keeps the PDF table on the page for any number of months', function (array $months) {
    foreach ([true, false] as $withCategory) {
        $html = view('store.stock.requisitions._report-rows', [
            'rows' => collect(), 'qty' => fn ($v) => $v, 'money' => fn ($v) => $v, 'date' => fn ($v) => $v, 'typeLabels' => [],
            'withCategory' => $withCategory, 'planningMonths' => $months,
        ])->render();
        preg_match_all('/width: ([\d.]+)%/', $html, $widths);

        expect($widths[1])->toHaveCount(17 + 3 * count($months) + ($withCategory ? 1 : 0))
            ->and(array_sum(array_map('floatval', $widths[1])))->toEqualWithDelta(100, 0.1);
    }
})->with([[[]], [[2]], [[2, 3]], [[2, 3, 4]], [[2, 3, 6, 12]]]);

it('gives every column of the items table a width, so it fills the page for any number of months', function (array $months) {
    $store = pmUser();
    $sheet = pmSheet($store);
    $check = function (string $url, int $columns) use ($store) {
        $html = $this->actingAs($store)->get($url)->assertOk()->getContent();
        preg_match('/<colgroup>(.*?)<\/colgroup>/s', $html, $group);
        preg_match_all('/width: ([\d.]+)%/', $group[1] ?? '', $widths);

        expect($widths[1])->toHaveCount($columns)
            ->and(array_sum(array_map('floatval', $widths[1])))->toEqualWithDelta(100, 0.1);
    };

    $check(route('store.stock.requisitions.report', ['month' => '2026-12', 'months' => $months ?: [0]]), 18 + 3 * count($months));
    $check(route('store.stock.requisitions.show', $sheet), 19);
})->with([[[]], [[2]], [[2, 3, 6, 12]]]);
