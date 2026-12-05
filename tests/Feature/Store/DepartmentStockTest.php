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
 * A department person sees their own department; the Store side sees all.
 */
function dsUser(string $role, array $permissions = ['store.requisition.view'], array $attributes = []): User
{
    $user = User::factory()->create($attributes)->assignRole(Role::findOrCreate($role, 'web'));

    foreach ($permissions as $p) {
        $user->givePermissionTo(Permission::findOrCreate($p, 'web'));
    }

    return $user;
}

it('opens for a department person on their own department only, and not for others', function () {
    $production = dsUser('production');
    IndentSection::create(['name' => 'Cutting', 'department_key' => 'production', 'is_active' => true]);

    $this->actingAs($production)->get(route('store.stock.department-stock'))
        ->assertOk()->assertSee('Department Stock')->assertSee('Production');

    // Asking for another department's page falls back to their own.
    $this->actingAs($production)->get(route('store.stock.department-stock', ['department' => 'store']))
        ->assertOk()->assertDontSee('id="dsDepartment"', false);

    // A user with no department has no page.
    $this->actingAs(dsUser('requisition_raiser'))->get(route('store.stock.department-stock'))->assertForbidden();
});

it('lets the Store side choose any department', function () {
    $this->actingAs(dsUser('store'))
        ->get(route('store.stock.department-stock', ['department' => 'production']))
        ->assertOk()->assertSee('id="dsDepartment"', false);
});

it('shows requested against issued per section for the chosen department', function () {
    Department::where('key', 'production')->exists() || Department::create(['key' => 'production', 'label' => 'Production', 'is_active' => true, 'sort_order' => 1]);
    $section = IndentSection::create(['name' => 'Cutting', 'department_key' => 'production', 'is_active' => true]);
    $other = IndentSection::create(['name' => 'Sewing Store', 'department_key' => 'store', 'is_active' => true]);
    $item = StockItem::create(['name' => 'Machine Oil', 'uom' => 'Ltr', 'unit_price' => 100, 'is_active' => true]);

    $raiser = dsUser('production', ['store.requisition.view', 'store.requisition.create']);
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
    $this->actingAs(dsUser('production'))->get(route('store.stock.requisitions.index'))->assertOk()->assertSee('Department Stock');
    $this->actingAs(dsUser('requisition_raiser'))->get(route('store.stock.requisitions.index'))->assertOk()->assertDontSee('Department Stock');
});
