<?php

use App\Models\MaterialCategory;
use App\Models\MaterialItem;
use App\Models\MaterialItemType;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Production Item Master (Phase 1): seed, SKU, naming, duplicates, permissions, import. */
function pimUser(string $role = 'merchant', array $extra = []): User
{
    // Roles are made after the migration ran, so give them what the migration gives them.
    $matrix = ['store' => ['view', 'store_verify'], 'merchant' => ['view', 'create', 'edit']];
    $roleModel = Role::findOrCreate($role, 'web');
    foreach ($matrix[$role] ?? [] as $p) {
        $roleModel->givePermissionTo(Permission::findOrCreate('production_items.' . $p, 'web'));
    }
    $user = User::factory()->create(['status' => 1])->assignRole($role);
    foreach ($extra as $p) {
        $user->givePermissionTo(Permission::findOrCreate($p, 'web'));
    }

    return $user;
}

function pimThread(): MaterialCategory
{
    return MaterialCategory::where('short_code', 'THD')->firstOrFail();
}

function pimPost(User $user, MaterialCategory $cat, array $specs, array $extra = [])
{
    return test()->actingAs($user)->post(route('production_items.store'), ['category_id' => $cat->id, 'specs' => $specs] + $extra);
}

it('starts with the four item types and the agreed categories', function () {
    expect(MaterialItemType::orderBy('sort_order')->pluck('code')->all())->toBe(['FAB', 'TRM', 'PKG', 'INS']);
    expect(MaterialCategory::count())->toBe(32);
    expect(pimThread()->fields())->not->toBeEmpty();
});

it('lets store create an item with an auto name and a fixed code', function () {
    $store = pimUser('merchant');

    pimPost($store, pimThread(), ['material' => 'Polyester', 'type' => 'Spun', 'tex' => '27', 'color' => 'White'])->assertRedirect();
    pimPost($store, pimThread(), ['material' => 'Cotton', 'color' => 'Black'])->assertRedirect();

    $items = MaterialItem::orderBy('id')->get();
    expect($items[0]->sku)->toBe('THD-00001')
        ->and($items[0]->name)->toBe('Thread - Polyester Spun 27 - White')
        ->and($items[1]->sku)->toBe('THD-00002');
});

it('warns about a duplicate and saves it only when allowed', function () {
    $store = pimUser('merchant');
    $specs = ['material' => 'Polyester', 'color' => 'White'];
    pimPost($store, pimThread(), $specs);

    pimPost($store, pimThread(), ['material' => ' polyester ', 'color' => 'WHITE'])->assertSessionHasErrors('duplicate');
    expect(MaterialItem::count())->toBe(1);

    pimPost($store, pimThread(), ['material' => 'polyester', 'color' => 'white'], ['allow_duplicate' => 1])->assertSessionHasNoErrors();
    expect(MaterialItem::count())->toBe(2);
});

it('needs at least one detail', function () {
    pimPost(pimUser('merchant'), pimThread(), [])->assertSessionHasErrors('specs');
});

it('keeps the code when an item is edited, and does not move its category', function () {
    $store = pimUser('merchant');
    pimPost($store, pimThread(), ['material' => 'Polyester']);
    $item = MaterialItem::first();
    $other = MaterialCategory::where('short_code', 'ZIP')->first();

    $this->actingAs($store)->put(route('production_items.update', $item), ['category_id' => $other->id, 'specs' => ['material' => 'Nylon']])->assertRedirect();

    $item->refresh();
    expect($item->sku)->toBe('THD-00001')->and($item->category_id)->toBe(pimThread()->id)->and($item->name)->toBe('Thread - Nylon');
});

it('learns a new value as a suggestion', function () {
    pimPost(pimUser('merchant'), pimThread(), ['material' => 'Polyester', 'color' => 'Sky Blue']);

    expect(\App\Models\MaterialOption::where('field_key', 'color')->where('value', 'Sky Blue')->exists())->toBeTrue();
});

it('lets merchant add items, store only look, and keeps the setup with admin', function () {
    $merchant = pimUser('merchant');
    $store = pimUser('store');
    $admin = pimUser('admin');

    $this->actingAs($merchant)->get(route('production_items.create'))->assertOk();
    pimPost($merchant, pimThread(), ['material' => 'X'])->assertRedirect();

    $this->actingAs($store)->get(route('production_items.index'))->assertOk()->assertSee('THD-00001');
    $this->actingAs($store)->get(route('production_items.create'))->assertForbidden();
    pimPost($store, pimThread(), ['material' => 'Y'])->assertForbidden();
    $this->actingAs($store)->get(route('production_items.setup'))->assertForbidden();
    $this->actingAs($merchant)->get(route('production_items.setup'))->assertForbidden();

    $this->actingAs($admin)->get(route('production_items.setup'))->assertOk();
});

it('shows the list, the form and the setup screens', function () {
    $store = pimUser('merchant');
    $admin = pimUser('admin');
    pimPost($store, pimThread(), ['material' => 'Polyester']);

    $this->actingAs($store)->get(route('production_items.index'))->assertOk()->assertSee('THD-00001');
    $this->actingAs($store)->get(route('production_items.index', ['type' => 'TRM', 'q' => 'poly']))->assertOk()->assertSee('THD-00001');
    $this->actingAs($store)->get(route('production_items.create'))->assertOk();
    $this->actingAs($store)->get(route('production_items.edit', MaterialItem::first()))->assertOk();
    $this->actingAs($admin)->get(route('production_items.setup'))->assertOk()->assertSee('Sewing Trim');
});

it('adds a category and locks its short code once items exist', function () {
    $store = pimUser('merchant');
    $admin = pimUser('admin');
    $type = MaterialItemType::where('code', 'TRM')->first();

    $this->actingAs($admin)->post(route('production_items.setup.categories.store'), [
        'item_type_id' => $type->id, 'name' => 'Rope', 'short_code' => 'rop', 'fields' => [['label' => 'Material'], ['label' => 'Thickness']],
    ])->assertSessionHasNoErrors();
    $cat = MaterialCategory::where('short_code', 'ROP')->firstOrFail();
    expect(collect($cat->fields())->pluck('key')->all())->toBe(['material', 'thickness']);

    pimPost($store, $cat, ['material' => 'Cotton']);
    $this->actingAs($admin)->put(route('production_items.setup.categories.update', $cat), ['name' => 'Rope', 'short_code' => 'RPE', 'fields' => [['label' => 'Material', 'key' => 'material']], 'is_active' => 1]);

    expect($cat->refresh()->short_code)->toBe('ROP');
});

it('imports a file, and imports nothing when one row is wrong', function () {
    $store = pimUser('merchant');
    $csv = function (array $rows) {
        $path = tempnam(sys_get_temp_dir(), 'pim') . '.csv';
        file_put_contents($path, "Item Type,Category,Details,Name\n" . implode("\n", $rows) . "\n");

        return new UploadedFile($path, 'items.csv', 'text/csv', null, true);
    };

    $bad = $csv(['Sewing Trim,Thread,"Material: Polyester; Color: White",', 'Sewing Trim,Thread,"Weight: 5",']);
    $this->actingAs($store)->post(route('production_items.import'), ['file' => $bad])->assertSessionHasErrors('file');
    expect(MaterialItem::count())->toBe(0);

    $good = $csv(['Sewing Trim,Thread,"Material: Polyester; Color: White",', 'Fabric,Woven,"Composition: Cotton 100%; Width: 58",']);
    $this->actingAs($store)->post(route('production_items.import'), ['file' => $good])->assertRedirect(route('production_items.index'));
    expect(MaterialItem::count())->toBe(2)->and(MaterialItem::where('sku', 'WVN-00001')->exists())->toBeTrue();
});

it('answers the live duplicate check', function () {
    $store = pimUser('merchant');
    pimPost($store, pimThread(), ['material' => 'Polyester']);

    $this->actingAs($store)->getJson(route('production_items.check', ['category_id' => pimThread()->id, 'specs' => ['material' => 'polyester']]))
        ->assertOk()->assertJsonCount(1, 'duplicates');
});

it('toggles an item inactive and exports', function () {
    $store = pimUser('merchant');
    pimPost($store, pimThread(), ['material' => 'Polyester']);
    $item = MaterialItem::first();

    $this->actingAs($store)->post(route('production_items.toggle', $item))->assertRedirect();
    expect($item->refresh()->status)->toBe('inactive');
    $this->actingAs($store)->get(route('production_items.export'))->assertOk();
});

/* ---------------------------------------------------------------- approval */

function pimApprover(User $user, ?int $typeId = null): \App\Models\MaterialItemApprover
{
    return \App\Models\MaterialItemApprover::create(['user_id' => $user->id, 'item_type_id' => $typeId]);
}

it('needs no approval until Admin chooses an approver', function () {
    pimPost(pimUser('merchant'), pimThread(), ['material' => 'Polyester'])->assertRedirect();

    expect(MaterialItem::first()->approval_status)->toBe('approved');
});

it('lets Admin choose the approvers from the setup screen', function () {
    $admin = pimUser('admin');
    $head = pimUser('merchant');

    $this->actingAs($admin)->post(route('production_items.setup.approvers.store'), ['user_id' => $head->id])->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('production_items.setup.approvers.store'), ['user_id' => $head->id])->assertSessionHasErrors('user_id');
    $this->actingAs($admin)->get(route('production_items.setup'))->assertOk()->assertSee($head->name);
    $this->actingAs(pimUser('merchant'))->post(route('production_items.setup.approvers.store'), ['user_id' => $head->id])->assertForbidden();

    $this->actingAs($admin)->delete(route('production_items.setup.approvers.destroy', \App\Models\MaterialItemApprover::first()));
    expect(\App\Models\MaterialItemApprover::count())->toBe(0);
});

it('holds a new item for the approver, and only an approved item can be picked', function () {
    $head = pimUser('merchant');
    pimApprover($head);
    $maker = pimUser('merchant');

    pimPost($maker, pimThread(), ['material' => 'Polyester'])->assertSessionHas('success');
    $item = MaterialItem::first();
    expect($item->approval_status)->toBe('pending');
    $this->actingAs($maker)->getJson(route('production_items.search', ['q' => 'Thread']))->assertOk()->assertJsonCount(0);

    // The maker cannot approve their own item; someone who is not an approver cannot either.
    $this->actingAs($maker)->post(route('production_items.approve', $item))->assertForbidden();
    $this->actingAs(pimUser('merchant'))->post(route('production_items.approve', $item))->assertForbidden();

    $this->actingAs($head)->post(route('production_items.approve', $item))->assertSessionHas('success');
    expect($item->refresh()->approval_status)->toBe('approved')->and($item->approved_by)->toBe($head->id);
    $this->actingAs($maker)->getJson(route('production_items.search', ['q' => 'Thread']))->assertJsonCount(1)->assertJsonPath('0.sku', 'THD-00001');

    // An inactive item is not offered either.
    $item->update(['status' => 'inactive']);
    $this->actingAs($maker)->getJson(route('production_items.search', ['q' => 'Thread']))->assertJsonCount(0);
});

it('approves an approvers own item straight away, and limits an approver to one type', function () {
    $head = pimUser('merchant');
    pimApprover($head, \App\Models\MaterialItemType::where('code', 'FAB')->value('id'));

    pimPost($head, pimThread(), ['material' => 'Cotton']);              // not his type, so it waits
    expect(MaterialItem::first()->approval_status)->toBe('pending');

    $fabric = \App\Models\MaterialCategory::where('short_code', 'WVN')->first();
    pimPost($head, $fabric, ['composition' => 'Cotton 100%']);          // his own type: approved at once
    expect(MaterialItem::where('category_id', $fabric->id)->first()->approval_status)->toBe('approved');

    $other = MaterialItem::where('category_id', pimThread()->id)->first();
    $this->actingAs($head)->post(route('production_items.approve', $other))->assertForbidden();
});

it('returns an item with a reason and sends it back to the approver when the maker fixes it', function () {
    $head = pimUser('merchant');
    pimApprover($head);
    $maker = pimUser('merchant');
    pimPost($maker, pimThread(), ['material' => 'Polyester']);
    $item = MaterialItem::first();

    $this->actingAs($head)->post(route('production_items.return', $item), ['reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($head)->post(route('production_items.return', $item), ['reason' => 'Add the tex'])->assertSessionHas('success');
    expect($item->refresh()->approval_status)->toBe('returned')->and($item->approval_note)->toBe('Add the tex');

    $this->actingAs($maker)->get(route('production_items.edit', $item))->assertOk()->assertSee('Add the tex');
    $this->actingAs($maker)->put(route('production_items.update', $item), ['specs' => ['material' => 'Polyester', 'tex' => '27']])->assertRedirect();
    expect($item->refresh()->approval_status)->toBe('pending');

    $this->actingAs($maker)->get(route('production_items.index', ['approval' => 'attention']))->assertOk()->assertSee('THD-00001');
    $this->actingAs($head)->get(route('production_items.index', ['approval' => 'attention']))->assertOk()->assertSee('THD-00001');
});

it('lets the Store verify an item, and clears it when the details change', function () {
    $maker = pimUser('merchant');
    $store = pimUser('store');
    pimPost($maker, pimThread(), ['material' => 'Polyester']);
    $item = MaterialItem::first();

    $this->actingAs($maker)->post(route('production_items.store_verify', $item))->assertForbidden();
    $this->actingAs($store)->post(route('production_items.store_verify', $item))->assertSessionHas('success');
    expect($item->refresh()->store_verified_by)->toBe($store->id);
    $this->actingAs($store)->get(route('production_items.index'))->assertSee('Store verified');

    $this->actingAs($maker)->put(route('production_items.update', $item), ['specs' => ['material' => 'Cotton']]);
    expect($item->refresh()->store_verified_at)->toBeNull();
});

it('links a Consumption Master line to an approved item only', function () {
    $maker = pimUser('merchant');
    pimPost($maker, pimThread(), ['material' => 'Polyester']);
    $item = MaterialItem::first();
    $buyer = \App\Models\Buyer::create(['buyer_name' => 'Ann Taylor', 'is_active' => true]);

    $payload = fn ($id) => ['buyer_id' => $buyer->id, 'material_description' => 'Thread - Polyester', 'consumption' => 1, 'material_item_id' => $id];
    $this->actingAs($maker)->post(route('merchant.consumption.store'), $payload($item->id))->assertSessionHas('success');
    $row = \App\Models\ConsumptionMaster::first();
    expect($row->material_item_id)->toBe($item->id);

    // The inline Save posts no link; the link stays.
    $this->put(route('merchant.consumption.update', $row), ['buyer_id' => $buyer->id, 'material_description' => 'Thread - Polyester', 'consumption' => 2]);
    expect($row->refresh()->material_item_id)->toBe($item->id);

    $item->update(['approval_status' => 'pending']);
    $this->post(route('merchant.consumption.store'), $payload($item->id));
    expect(\App\Models\ConsumptionMaster::orderByDesc('id')->first()->material_item_id)->toBeNull();
});

it('tells the approvers about a waiting item and the maker about the decision', function () {
    $head = pimUser('merchant');
    pimApprover($head);
    $maker = pimUser('merchant');
    pimPost($maker, pimThread(), ['material' => 'Polyester']);
    $item = MaterialItem::first();

    expect(\App\Models\AppNotification::where('user_id', $head->id)->where('type', 'material_item')->count())->toBe(1)
        ->and(\App\Models\AppNotification::where('user_id', $maker->id)->count())->toBe(0);

    $this->actingAs($head)->post(route('production_items.approve', $item));
    $this->actingAs($head)->post(route('production_items.return', $item), ['reason' => 'x'])->assertSessionHasErrors();

    expect(\App\Models\AppNotification::where('user_id', $maker->id)->where('title', 'Item approved')->count())->toBe(1);
});

it('sends an approved item back for approval when a non-approver changes its details, but not for a remark', function () {
    $head = pimUser('merchant');
    pimApprover($head);
    $maker = pimUser('merchant');
    pimPost($head, pimThread(), ['material' => 'Polyester']);
    $item = MaterialItem::first();
    expect($item->approval_status)->toBe('approved');

    $this->actingAs($maker)->put(route('production_items.update', $item), ['specs' => ['material' => 'Polyester'], 'remarks' => 'note only'])->assertRedirect();
    expect($item->refresh()->approval_status)->toBe('approved');

    $this->actingAs($maker)->put(route('production_items.update', $item), ['specs' => ['material' => 'Polyester', 'tex' => '27']])->assertRedirect();
    expect($item->refresh()->approval_status)->toBe('pending');
    expect(\App\Models\MaterialItem::usable()->count())->toBe(0);

    // An approver's own change stays approved.
    $this->actingAs(pimUser('admin'))->post(route('production_items.approve', $item))->assertSessionHas('success');
    $this->actingAs($head)->put(route('production_items.update', $item), ['specs' => ['material' => 'Polyester', 'tex' => '30']])->assertRedirect();
    expect($item->refresh()->approval_status)->toBe('approved');
});

it('keeps a history of an item with what changed, and shows it on the edit page', function () {
    $maker = pimUser('merchant');
    pimPost($maker, pimThread(), ['material' => 'Polyester']);
    $item = MaterialItem::first();

    $this->actingAs($maker)->put(route('production_items.update', $item), ['specs' => ['material' => 'Polyester', 'tex' => '27'], 'sap_code' => 'S-9'])->assertRedirect();
    $this->actingAs($maker)->post(route('production_items.toggle', $item));

    expect($item->logs()->pluck('action')->all())->toBe(['made_inactive', 'edited', 'created']);
    $edited = $item->logs()->where('action', 'edited')->first();
    expect($edited->changes['SAP code'])->toBe(['', 'S-9'])->and($edited->changes['Tex'])->toBe(['', '27']);

    $this->actingAs($maker)->get(route('production_items.edit', $item))->assertOk()->assertSee('History')->assertSee('S-9');
});
