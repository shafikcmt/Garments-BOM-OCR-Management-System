<?php

use App\Models\Department;
use App\Models\PurchaseRequisition;
use App\Models\StockItem;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * A Store user can raise the Store's OWN Monthly requisition (owner,
 * 2026-12-02): a department-level sheet like any other department's — head
 * step, Received by a Store colleague, then merged into the Final sheet —
 * next to the Final Requisition they already raise.
 */
beforeEach(function () {
    $this->approvers = requisitionApprovers();
});

function smUser(string $name, array $permissions = ['store.requisition.create']): User
{
    $user = User::factory()->create(['name' => $name])->assignRole(Role::findOrCreate('store', 'web'));

    foreach (array_merge(['store.requisition.view'], $permissions) as $p) {
        $user->givePermissionTo(Permission::findOrCreate($p, 'web'));
    }

    return $user;
}

it('shows the Store user a New Monthly Requisition button beside New Requisition', function () {
    $this->actingAs(smUser('Store Clerk'))
        ->get(route('store.stock.requisitions.index'))
        ->assertOk()
        ->assertSee('New Monthly Requisition')
        ->assertSee('raise_as=department', false);
});

it('opens the Store monthly form as a department sheet, not the Final one', function () {
    $this->actingAs(smUser('Store Clerk'))
        ->get(route('store.stock.requisitions.create', ['type' => 'monthly', 'raise_as' => 'department']))
        ->assertOk()
        ->assertSee('New Monthly Requisition')
        ->assertSee('name="raise_as"', false);

    $this->actingAs(smUser('Store Clerk 2'))
        ->get(route('store.stock.requisitions.create'))
        ->assertOk()
        ->assertDontSee('name="raise_as"', false);
});

it('raises a department-level Monthly sheet for the store department that reaches the Store queue', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-22'));
    $item = StockItem::firstOrCreate(['name' => 'Machine Oil'], ['uom' => 'Ltr', 'is_active' => true]);
    $raiser = smUser('Store Clerk');

    $this->actingAs($raiser)->post(route('store.stock.requisitions.store'), [
        'action' => 'submit', 'mode' => PurchaseRequisition::MODE_MULTI,
        'requisition_date' => '2026-12-22', 'requisition_type' => 'monthly', 'raise_as' => 'department',
        'items' => [['stock_item_id' => $item->id, 'qty_requested' => 5]],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $sheet = PurchaseRequisition::latest('id')->firstOrFail();

    expect($sheet->level)->toBe(PurchaseRequisition::LEVEL_DEPARTMENT)
        ->and($sheet->department_role)->toBe('store')
        ->and($sheet->requisition_type)->toBe(PurchaseRequisition::TYPE_MONTHLY)
        ->and($sheet->department_review_status)->toBe(PurchaseRequisition::DEPT_REVIEW_PENDING)
        ->and(PurchaseRequisition::query()->fromDepartments()->whereKey($sheet->id)->exists())->toBeFalse();

    // The Store Head checks it, a Store colleague (not the raiser) receives it,
    // and it joins the month's merge queue like any department's sheet.
    $this->actingAs($this->approvers['store_head'])
        ->post(route('store.stock.requisitions.stage-approve', $sheet))->assertSessionHasNoErrors();
    $this->actingAs(smUser('Store Colleague'))
        ->post(route('store.stock.requisitions.stage-approve', $sheet))->assertSessionHasNoErrors();

    expect(PurchaseRequisition::query()->fromDepartments()->whereKey($sheet->id)->exists())->toBeTrue()
        ->and(PurchaseRequisition::query()->fromDepartments()->readyToMerge()->whereKey($sheet->id)->exists())->toBeTrue();
});

it('still raises the Final sheet when raise_as is not sent', function () {
    $item = StockItem::firstOrCreate(['name' => 'Machine Oil'], ['uom' => 'Ltr', 'is_active' => true]);

    $this->actingAs(smUser('Store Clerk'))->post(route('store.stock.requisitions.store'), [
        'action' => 'draft', 'mode' => PurchaseRequisition::MODE_MULTI, 'requisition_date' => '2026-12-05',
        'items' => [['stock_item_id' => $item->id, 'qty_requested' => 5]],
    ])->assertSessionHasNoErrors();

    expect(PurchaseRequisition::latest('id')->firstOrFail()->level)->toBe(PurchaseRequisition::LEVEL_FINAL);
});

it('puts the easy-scroll helper (drag a wide table, bar pinned to the screen bottom) on every page', function () {
    $this->actingAs(smUser('Store Clerk'))
        ->get(route('store.stock.requisitions.index'))
        ->assertOk()
        ->assertSee('gx-es-bar', false)
        ->assertSee('.table-responsive, [data-easy-scroll]', false);
});
