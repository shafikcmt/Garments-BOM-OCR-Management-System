<?php

use App\Models\Department;
use App\Models\PurchaseRequisition;
use App\Models\StockItem;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * A Store user raises the Store's OWN Monthly (owner, 2026-12-02) and
 * Individual requisitions like any other department: head step, then Received by
 * a Store colleague. Nobody raises a Final Requisition directly (owner,
 * 2026-12-29): it is only made by merging.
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

it('offers the Store, Admin and Management the same two buttons as any department, and no Final one', function () {
    $users = [smUser('Store Clerk')];
    foreach (['admin', 'management'] as $role) {
        $users[] = $u = User::factory()->create()->assignRole(Role::findOrCreate($role, 'web'));
        $u->givePermissionTo(Permission::findOrCreate('store.requisition.view', 'web'));
    }

    foreach ($users as $user) {
        $this->actingAs($user)->get(route('store.stock.requisitions.index'))->assertOk()
            ->assertSee('New Monthly Requisition')->assertSee('New Individual Requisition')
            ->assertDontSee('</i>New Requisition', false);
    }
});

it('opens a Monthly or Individual form for the Store, also from an old link', function () {
    $clerk = smUser('Store Clerk');

    foreach ([['type' => 'monthly'], [], ['type' => 'monthly', 'raise_as' => 'department']] as $query) {
        $this->actingAs($clerk)->get(route('store.stock.requisitions.create', $query))
            ->assertOk()->assertSee('New Monthly Requisition')->assertDontSee('New Purchase Requisition');
    }
    $this->actingAs($clerk)->get(route('store.stock.requisitions.create', ['type' => 'individual']))
        ->assertOk()->assertSee('New Individual Requisition');
});

it('raises a department-level Monthly sheet for the store department that reaches the Store queue', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-22'));
    $item = StockItem::firstOrCreate(['name' => 'Machine Oil'], ['uom' => 'Ltr', 'is_active' => true]);
    $raiser = smUser('Store Clerk');

    $this->actingAs($raiser)->post(route('store.stock.requisitions.store'), [
        'action' => 'submit', 'mode' => PurchaseRequisition::MODE_MULTI,
        'requisition_date' => '2026-12-22', 'requisition_type' => 'monthly',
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

it('takes the Store\'s Individual sheet through Finance and Operation, on any day, without a merge', function () {
    \App\Models\AppSetting::put(\App\Support\MonthlyRequisitionWindow::KEY_START_DAY, '20');
    $this->travelTo(\Carbon\Carbon::parse('2026-12-05'));
    $item = StockItem::firstOrCreate(['name' => 'Machine Oil'], ['uom' => 'Ltr', 'is_active' => true]);
    $raiser = smUser('Store Clerk');
    $colleague = smUser('Store Colleague');
    $payload = fn (string $type) => ['action' => 'submit', 'mode' => PurchaseRequisition::MODE_MULTI, 'requisition_date' => '2026-12-05',
        'requisition_type' => $type, 'items' => [['stock_item_id' => $item->id, 'qty_requested' => 5]]];

    // The 5th is outside the Monthly window; an Individual sheet is not held back.
    $this->actingAs($raiser)->post(route('store.stock.requisitions.store'), $payload('monthly'))->assertSessionHasErrors('requisition_type');
    $this->actingAs($raiser)->post(route('store.stock.requisitions.store'), $payload('individual'))->assertSessionHasNoErrors();

    $sheet = PurchaseRequisition::sole();
    expect($sheet->level)->toBe(PurchaseRequisition::LEVEL_DEPARTMENT)->and($sheet->isIndividual())->toBeTrue()
        ->and($sheet->department_role)->toBe('store')->and($sheet->requisition_no)->toStartWith('HAPL/STORE/2026/December/');

    $approve = fn (User $u) => $this->actingAs($u)->post(route('store.stock.requisitions.stage-approve', $sheet));
    $approve($this->approvers['store_head'])->assertSessionHasNoErrors();
    // Neither the raiser nor the Store Head, who has already signed, receives it.
    foreach ([$raiser, $this->approvers['store_head']] as $user) {
        $approve($user);
        expect($sheet->fresh()->store_ack_at)->toBeNull();
    }
    $approve($colleague)->assertSessionHasNoErrors();
    expect($sheet->fresh()->isReadyToMerge())->toBeFalse()
        ->and($sheet->fresh()->progressLabel())->toBe('With Finance & Commercial Head');
    $approve($this->approvers['finance'])->assertSessionHasNoErrors();
    $approve($this->approvers['operation'])->assertSessionHasNoErrors();
    expect($sheet->fresh()->status)->toBe(PurchaseRequisition::STATUS_APPROVED);
});

it('never raises a Final sheet from the form, whoever posts it', function () {
    $item = StockItem::firstOrCreate(['name' => 'Machine Oil'], ['uom' => 'Ltr', 'is_active' => true]);
    $admin = User::factory()->create()->assignRole(Role::findOrCreate('admin', 'web'));
    $final = User::factory()->create()->assignRole(Role::findOrCreate('production', 'web'));
    foreach (['view', 'create', 'final'] as $p) {
        $final->givePermissionTo(Permission::findOrCreate('store.requisition.'.$p, 'web'));
    }

    foreach ([smUser('Store Clerk'), $admin, $final] as $user) {
        $this->actingAs($user)->post(route('store.stock.requisitions.store'), [
            'action' => 'draft', 'level' => 'final', 'mode' => PurchaseRequisition::MODE_MULTI, 'requisition_date' => '2026-12-05',
            'items' => [['stock_item_id' => $item->id, 'qty_requested' => 5]],
        ])->assertSessionHasNoErrors();
    }

    expect(PurchaseRequisition::count())->toBe(3)
        ->and(PurchaseRequisition::where('level', PurchaseRequisition::LEVEL_FINAL)->count())->toBe(0);
});

it('still lets a Final sheet the Store raised earlier be edited and submitted as a Final', function () {
    $item = StockItem::firstOrCreate(['name' => 'Machine Oil'], ['uom' => 'Ltr', 'is_active' => true]);
    $clerk = smUser('Store Clerk');
    $draft = PurchaseRequisition::create([
        'requisition_no' => 'HAPL/STORE/2026/December/01', 'requisition_date' => '2026-12-01', 'mode' => 'multi',
        'level' => PurchaseRequisition::LEVEL_FINAL, 'status' => PurchaseRequisition::STATUS_DRAFT, 'created_by' => $clerk->id,
    ]);

    $this->actingAs($clerk)->get(route('store.stock.requisitions.edit', $draft))->assertOk();
    $this->actingAs($clerk)->put(route('store.stock.requisitions.update', $draft), [
        'action' => 'submit', 'mode' => 'multi', 'requisition_date' => '2026-12-01',
        'items' => [['stock_item_id' => $item->id, 'qty_requested' => 5]],
    ])->assertSessionHasNoErrors();

    expect($draft->fresh()->level)->toBe(PurchaseRequisition::LEVEL_FINAL)
        ->and($draft->fresh()->status)->toBe(PurchaseRequisition::STATUS_SUBMITTED);
});

it('puts the easy-scroll helper (drag a wide table, bar pinned to the screen bottom) on every page', function () {
    $this->actingAs(smUser('Store Clerk'))
        ->get(route('store.stock.requisitions.index'))
        ->assertOk()
        ->assertSee('gx-es-bar', false)
        ->assertSee('.table-responsive, [data-easy-scroll]', false);
});
