<?php

use App\Models\Department;
use App\Models\IndentSection;
use App\Models\PurchaseRequisition;
use App\Models\PurchaseRequisitionItem;
use App\Models\StockIssue;
use App\Models\StockItem;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Department Stock: a department's requested and issued, by section and item.
 * A department person sees their own department; Admin and Management see all;
 * the Store has no page.
 */
function deptStockUser(string $role, array $permissions = ['store.requisition.view'], array $attributes = []): User
{
    $user = User::factory()->create($attributes)->assignRole(Role::findOrCreate($role, 'web'));

    foreach ($permissions as $p) {
        $user->givePermissionTo(Permission::findOrCreate($p, 'web'));
    }

    return $user;
}

it('opens for a department person on their own department only, and not for others', function () {
    $production = deptStockUser('production');
    IndentSection::create(['name' => 'Cutting', 'department_key' => 'production', 'is_active' => true]);

    $this->actingAs($production)->get(route('store.stock.department-stock'))
        ->assertOk()->assertSee('Department Stock')->assertSee('Production');

    // Asking for another department's page falls back to their own.
    $this->actingAs($production)->get(route('store.stock.department-stock', ['department' => 'store']))
        ->assertOk()->assertDontSee('id="dsDepartment"', false);

    // A user with no department has no page.
    $this->actingAs(deptStockUser('requisition_raiser'))->get(route('store.stock.department-stock'))->assertForbidden();
});

it('lets Admin and Management choose any department', function (string $role) {
    $this->actingAs(deptStockUser($role))
        ->get(route('store.stock.department-stock', ['department' => 'production']))
        ->assertOk()->assertSee('id="dsDepartment"', false);
})->with(['admin', 'management']);

it('keeps Department Stock and Monthly Window off the Store panel', function () {
    $store = deptStockUser('store');
    // The Store head on another role, holding the permission the head gets automatically.
    $head = deptStockUser('requisition_raiser', ['store.requisition.view', 'store.requirement_issue.view']);
    Department::updateOrCreate(['key' => 'store'], ['label' => 'Store', 'is_active' => true, 'head_user_id' => $head->id]);

    foreach ([$store, $head->fresh()] as $user) {
        $this->actingAs($user)->get(route('store.stock.requisitions.index'))->assertOk()
            ->assertSee('Monthly Report')
            ->assertDontSee(route('store.stock.department-stock'), false)
            ->assertDontSee(route('store.stock.requisitions.window.edit'), false);
        $this->actingAs($user)->get(route('store.stock.department-stock'))->assertForbidden();
    }

    $this->actingAs(deptStockUser('admin'))->get(route('store.stock.requisitions.index'))->assertOk()
        ->assertSee(route('store.stock.department-stock'), false)
        ->assertSee(route('store.stock.requisitions.window.edit'), false);
});

it('shows requested against issued per section for the chosen department', function () {
    Department::where('key', 'production')->exists() || Department::create(['key' => 'production', 'label' => 'Production', 'is_active' => true, 'sort_order' => 1]);
    $section = IndentSection::create(['name' => 'Cutting', 'department_key' => 'production', 'is_active' => true]);
    $other = IndentSection::create(['name' => 'Sewing Store', 'department_key' => 'store', 'is_active' => true]);
    $item = StockItem::create(['name' => 'Machine Oil', 'uom' => 'Ltr', 'unit_price' => 100, 'is_active' => true]);

    $raiser = deptStockUser('production', ['store.requisition.view', 'store.requisition.create']);
    $sheet = PurchaseRequisition::create([
        'requisition_no' => 'R-1', 'requisition_date' => now()->toDateString(), 'mode' => 'multi',
        'level' => PurchaseRequisition::LEVEL_DEPARTMENT, 'department_role' => 'production', 'requisition_type' => 'monthly',
        'status' => PurchaseRequisition::STATUS_APPROVED, 'indent_section_id' => $section->id, 'created_by' => $raiser->id,
        'submitted_at' => now(), 'approved_at' => now(),
    ]);
    PurchaseRequisitionItem::create(['purchase_requisition_id' => $sheet->id, 'stock_item_id' => $item->id, 'sort_order' => 1, 'qty_requested' => 10, 'to_be_procured' => 10]);

    // An item the department asked for in an earlier month still shows its stock.
    $old = StockItem::create(['name' => 'Old Month Gloves', 'uom' => 'Pair', 'unit_price' => 20, 'is_active' => true]);
    $earlier = PurchaseRequisition::create([
        'requisition_no' => 'R-0', 'requisition_date' => now()->subMonths(3)->toDateString(), 'mode' => 'multi',
        'level' => PurchaseRequisition::LEVEL_DEPARTMENT, 'department_role' => 'production', 'requisition_type' => 'monthly',
        'status' => PurchaseRequisition::STATUS_APPROVED, 'indent_section_id' => $section->id, 'created_by' => $raiser->id,
        'submitted_at' => now()->subMonths(3), 'approved_at' => now()->subMonths(3),
    ]);
    PurchaseRequisitionItem::create(['purchase_requisition_id' => $earlier->id, 'stock_item_id' => $old->id, 'sort_order' => 1, 'qty_requested' => 4, 'to_be_procured' => 4]);

    StockItem::create(['name' => 'Untouched Widget', 'uom' => 'Pcs', 'unit_price' => 5, 'is_active' => true]);

    // The item's General Stock position is shown, and items the department never touched are not listed.
    $this->actingAs($raiser)->get(route('store.stock.department-stock'))
        ->assertOk()->assertSee('Cutting')->assertSee('Machine Oil')->assertSee('Old Month Gloves')->assertSee('Item stock')->assertSee('In Stock')
        ->assertDontSee('Sewing Store')->assertDontSee('Untouched Widget');
});

it('shows the Department Stock button on the requisition list only to people who have the page', function () {
    $this->actingAs(deptStockUser('production'))->get(route('store.stock.requisitions.index'))->assertOk()->assertSee('Department Stock');
    $this->actingAs(deptStockUser('requisition_raiser'))->get(route('store.stock.requisitions.index'))->assertOk()->assertDontSee('Department Stock');
});

it('counts the department items by stock level and filters the list from a card', function () {
    $section = IndentSection::create(['name' => 'Cutting', 'department_key' => 'production', 'is_active' => true]);
    $raiser = deptStockUser('production', ['store.requisition.view', 'store.requisition.create']);
    $sheet = PurchaseRequisition::create([
        'requisition_no' => 'R-9', 'requisition_date' => now()->toDateString(), 'mode' => 'multi',
        'level' => PurchaseRequisition::LEVEL_DEPARTMENT, 'department_role' => 'production', 'requisition_type' => 'monthly',
        'status' => PurchaseRequisition::STATUS_APPROVED, 'indent_section_id' => $section->id, 'created_by' => $raiser->id,
        'submitted_at' => now(), 'approved_at' => now(),
    ]);
    foreach (['Empty Tin', 'Full Tin'] as $n => $name) {
        $item = StockItem::create(['name' => $name, 'uom' => 'Pcs', 'unit_price' => 10, 'is_active' => true]);
        PurchaseRequisitionItem::create(['purchase_requisition_id' => $sheet->id, 'stock_item_id' => $item->id, 'sort_order' => $n + 1, 'qty_requested' => 1, 'to_be_procured' => 1]);
    }

    $this->actingAs($raiser)->get(route('store.stock.department-stock'))
        ->assertOk()->assertSee('Out of stock')->assertSee('Low stock')->assertSee('Empty Tin')->assertSee('Full Tin');

    // A card filters the list to one stock level; the item count is the filtered one.
    $this->actingAs($raiser)->get(route('store.stock.department-stock', ['show' => 'out']))
        ->assertOk()->assertSee('Show all items');
});

it('offers Department Stock in the sidebar to people who have the page', function () {
    $this->actingAs(deptStockUser('production'))->get(route('store.stock.requisitions.index'))->assertOk()
        ->assertSee(route('store.stock.department-stock'), false);
    $this->actingAs(deptStockUser('requisition_raiser'))->get(route('store.stock.requisitions.index'))->assertOk()
        ->assertDontSee(route('store.stock.department-stock'), false);
});

it('does not offer Department Stock to a person the page would refuse (no Store requisition access)', function () {
    $scm = deptStockUser('supply_chain', []);

    expect(\App\Http\Controllers\Store\DepartmentStockController::canOpen($scm))->toBeFalse();
    $this->actingAs($scm)->get(route('store.stock.department-stock'))->assertForbidden();
    expect(\App\Http\Controllers\Store\DepartmentStockController::canOpen(deptStockUser('production')))->toBeTrue();
});
