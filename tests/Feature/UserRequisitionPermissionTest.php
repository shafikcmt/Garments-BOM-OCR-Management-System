<?php

use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * Giving an ordinary user the right to raise a Purchase Requisition, on top of
 * their own department role, from the Admin > Users screens.
 */
function raiseAdmin(): User
{
    Role::findOrCreate('admin', 'web');

    return User::factory()->create(['status' => 1])->assignRole('admin');
}

it('grants requisition view and create when creating a user', function () {
    $admin = raiseAdmin();
    Role::findOrCreate('production', 'web');

    $this->actingAs($admin)->post(route('admin.users.store'), [
        'name' => 'Line Supervisor',
        'email' => 'line@example.test',
        'password' => 'secret123',
        'status' => 1,
        'department' => 'production',
        'role' => 'production',
        'permissions' => ['store.requisition.view', 'store.requisition.create'],
    ])->assertSessionHasNoErrors();

    $user = User::where('email', 'line@example.test')->firstOrFail();

    expect($user->can('store.requisition.view'))->toBeTrue()
        ->and($user->can('store.requisition.create'))->toBeTrue();
});

it('grants requisition view and create to an existing user without changing their role', function () {
    $admin = raiseAdmin();
    Role::findOrCreate('production', 'web');
    $user = User::factory()->create(['status' => 1])->assignRole('production');

    $this->actingAs($admin)->put(route('admin.users.update', $user), [
        'name' => $user->name,
        'email' => $user->email,
        'status' => 1,
        'department' => 'production',
        'role' => 'production',
        'permissions' => ['store.requisition.view', 'store.requisition.create'],
    ])->assertSessionHasNoErrors();

    $user->refresh();

    expect($user->hasRole('production'))->toBeTrue()
        ->and($user->can('store.requisition.view'))->toBeTrue()
        ->and($user->can('store.requisition.create'))->toBeTrue();
});

it('lets each department role open the requisition screens once granted', function (string $role) {
    $this->withoutVite();
    Role::findOrCreate($role, 'web');
    $user = User::factory()->create(['status' => 1])->assignRole($role);
    $user->givePermissionTo(['store.requisition.view', 'store.requisition.create']);

    $this->actingAs($user)->get(route('store.stock.requisitions.index'))->assertOk();
    $this->actingAs($user)->get(route('store.stock.requisitions.create'))->assertOk();
})->with(['production', 'merchant', 'account', 'commercial', 'supply_chain', 'management', 'store', 'maintenance', 'harc']);

it('shows the raise-requisition switch on the create and edit screens', function () {
    $this->withoutVite();
    $admin = raiseAdmin();
    Role::findOrCreate('merchant', 'web');
    $user = User::factory()->create(['status' => 1])->assignRole('merchant');

    $this->actingAs($admin)->get(route('admin.users.create'))->assertOk()->assertSee('Portal Access')->assertSee('General Stock Requisition');
    $this->actingAs($admin)->get(route('admin.users.edit', $user))->assertOk()->assertSee('Portal Access')->assertSee('General Stock Requisition');
});

it('turns requisition access on and off with the switch, for any department, general stock only', function () {
    $admin = raiseAdmin();
    Role::findOrCreate('merchant', 'web');
    $user = User::factory()->create(['status' => 1])->assignRole('merchant');

    $base = [
        'name' => $user->name, 'email' => $user->email, 'status' => 1,
        'department' => 'merchandising', 'role' => 'merchant',
        'portal_access_control' => 1,
    ];

    $this->actingAs($admin)->put(route('admin.users.update', $user), $base + ['portal_access' => ['general_requisition' => 1]])
        ->assertSessionHasNoErrors();

    $user = $user->fresh();
    expect($user->can('store.requisition.view'))->toBeTrue()
        ->and($user->can('store.requisition.create'))->toBeTrue()
        ->and($user->getAllPermissions()->pluck('name')->filter(fn ($n) => str_starts_with($n, 'material.')))->toBeEmpty();

    // Switch off: the matrix still posts the boxes ticked, the switch wins.
    $this->actingAs($admin)->put(route('admin.users.update', $user), $base + [
        'permissions' => ['store.requisition.view', 'store.requisition.create'],
    ])->assertSessionHasNoErrors();

    $user = $user->fresh();
    expect($user->can('store.requisition.view'))->toBeFalse()
        ->and($user->can('store.requisition.create'))->toBeFalse()
        ->and($user->hasRole('merchant'))->toBeTrue();
});

it('grants requisition access through the switch when creating a user', function () {
    $admin = raiseAdmin();
    Role::findOrCreate('account', 'web');

    $this->actingAs($admin)->post(route('admin.users.store'), [
        'name' => 'Accounts Clerk', 'email' => 'clerk@example.test', 'password' => 'secret123',
        'status' => 1, 'department' => 'accounts', 'role' => 'account',
        'portal_access_control' => 1, 'portal_access' => ['general_requisition' => 1],
    ])->assertSessionHasNoErrors();

    $user = User::where('email', 'clerk@example.test')->firstOrFail();
    expect($user->can('store.requisition.create'))->toBeTrue();
});

it('offers Buyer Access only to Merchandising and Supply Chain, but keeps it for an already-confined user', function () {
    $this->withoutVite();
    $admin = raiseAdmin();
    Role::findOrCreate('account', 'web');
    $buyer = \App\Models\Buyer::create(['buyer_name' => 'ACME', 'status' => 1]);
    $plain = User::factory()->create(['status' => 1])->assignRole('account');
    $confined = User::factory()->create(['status' => 1])->assignRole('account');
    $confined->buyers()->sync([$buyer->id]);
    $confined->forceFill(['buyer_id' => $buyer->id, 'buyer_scope_mode' => 'specific'])->save();

    $dataAttr = fn (string $html) => preg_match('/data-scope-departments="([^"]*)"/', $html, $m) ? $m[1] : null;

    $create = $this->actingAs($admin)->get(route('admin.users.create'))->assertOk()->getContent();
    expect($dataAttr($create))->toBe('merchandising,supply_chain');

    $edit = $this->actingAs($admin)->get(route('admin.users.edit', $plain))->assertOk()->getContent();
    expect($dataAttr($edit))->toBe('merchandising,supply_chain');

    $edit = $this->actingAs($admin)->get(route('admin.users.edit', $confined))->assertOk()->getContent();
    expect($dataAttr($edit))->toBe('merchandising,supply_chain,accounts');
});

it('keeps BOM Upload off the screen of a user outside Merchandising', function () {
    $this->withoutVite();
    $admin = raiseAdmin();
    Role::findOrCreate('account', 'web');
    $user = User::factory()->create(['status' => 1])->assignRole('account');

    $html = $this->actingAs($admin)->get(route('admin.users.edit', $user))->assertOk()->getContent();

    expect($html)->toMatch('/class="uf-toggle js-dept-only"[^>]* data-departments="merchandising"\s+hidden/');
});

it('puts the permission matrix under a collapsed Advanced permissions section with a Relevant view', function () {
    $this->withoutVite();
    $admin = raiseAdmin();
    Role::findOrCreate('account', 'web');
    $user = User::factory()->create(['status' => 1])->assignRole('account');

    $html = $this->actingAs($admin)->get(route('admin.users.edit', $user))->assertOk()->getContent();

    expect($html)->toContain('Advanced permissions')
        ->toContain('data-filter="relevant"')
        ->toContain('from the role')
        // collapsed: nothing granted directly and no errors
        ->not->toMatch('/<details class="gx-adv"\s+open/');
});

it('lets an admin set and change the Requisition Section of an existing user', function () {
    $this->withoutVite();
    $admin = raiseAdmin();
    Role::findOrCreate('production', 'web');
    $cutting = \App\Models\IndentSection::create(['name' => 'Cutting', 'department_key' => 'production', 'is_active' => true]);
    $quality = \App\Models\IndentSection::create(['name' => 'Quality', 'department_key' => 'production', 'is_active' => true]);
    $user = User::factory()->create(['status' => 1, 'requisition_section_id' => $cutting->id])->assignRole('production');

    // The Edit screen carries the field, grouped under the department, with the
    // user's current section selected.
    $html = $this->actingAs($admin)->get(route('admin.users.edit', $user))->assertOk()->getContent();
    expect($html)->toContain('id="requisitionSection"')
        ->toContain('<optgroup label="Production">')
        ->toMatch('/<option value="'.$cutting->id.'" data-department="production"\s+selected>/');

    $this->actingAs($admin)->put(route('admin.users.update', $user), [
        'name' => $user->name, 'email' => $user->email, 'status' => 1,
        'department' => 'production', 'role' => 'production',
        'requisition_section_id' => $quality->id,
    ])->assertSessionHasNoErrors();

    expect($user->fresh()->requisition_section_id)->toBe($quality->id);
});

it('shows the requisition approval route on the create and edit screens', function () {
    $this->withoutVite();
    $admin = raiseAdmin();
    Role::findOrCreate('production', 'web');
    $head = User::factory()->create(['status' => 1, 'name' => 'Oli-ur Rahman'])->assignRole('production');
    $section = \App\Models\IndentSection::create(['name' => 'Cutting', 'department_key' => 'production', 'is_active' => true, 'head_user_id' => $head->id]);

    $create = $this->actingAs($admin)->get(route('admin.users.create'))->assertOk()->getContent();
    expect($create)->toContain('Requisition approval route')->toContain('Oli-ur Rahman');

    // On the head's own screen it says they head the section.
    $edit = $this->actingAs($admin)->get(route('admin.users.edit', $head))->assertOk()->getContent();
    expect($edit)->toContain('Requisition approval route')->toContain('Section Head of Cutting');
});

it('renders the requisition item lines with SKU badges and the one-row grid layout', function () {
    $this->withoutVite();
    Role::findOrCreate('production', 'web');
    $user = User::factory()->create(['status' => 1])->assignRole('production');
    $user->givePermissionTo(['store.requisition.view', 'store.requisition.create']);

    $html = $this->actingAs($user)->get(route('store.stock.requisitions.create'))->assertOk()->getContent();

    expect($html)->toContain('data-sku-labels')->toContain('gx-req-line-head');
});

it('keeps a Portal Access switch on when another switch sharing its permission is off', function () {
    $admin = raiseAdmin();
    Role::findOrCreate('merchant', 'web');
    foreach (['store.purchase_cs.view', 'store.purchase_cs.review', 'store.purchase_cs.approve', 'store.purchase_po.view', 'store.purchase_po.review', 'store.purchase_po.approve', 'store.requisition.view', 'store.requisition.create'] as $p) {
        \Spatie\Permission\Models\Permission::findOrCreate($p, 'web');
    }
    $user = User::factory()->create(['status' => 1])->assignRole('merchant');

    $this->actingAs($admin)->put(route('admin.users.update', $user), [
        'name' => $user->name, 'email' => $user->email, 'status' => 1, 'department' => 'merchandising', 'role' => 'merchant',
        'portal_access_control' => 1, 'portal_access' => ['purchase_cs_approve' => 1],
    ])->assertSessionHasNoErrors();

    $user = $user->fresh();
    expect($user->can('store.purchase_cs.approve'))->toBeTrue()
        ->and($user->can('store.purchase_cs.view'))->toBeTrue()
        ->and($user->can('store.purchase_po.view'))->toBeTrue();
});
