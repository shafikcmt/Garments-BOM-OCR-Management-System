<?php

use App\Models\MaterialCategory;
use App\Models\MaterialItem;
use App\Models\MaterialItemType;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Production Item Master (Phase 1): seed, SKU, naming, duplicates, permissions, import. */
function pimUser(string $role = 'store', array $extra = []): User
{
    // Roles are made after the migration ran, so give them what the migration gives them.
    $matrix = ['store' => ['view', 'create', 'edit', 'setup'], 'merchant' => ['view']];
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
    $store = pimUser('store');

    pimPost($store, pimThread(), ['material' => 'Polyester', 'type' => 'Spun', 'tex' => '27', 'color' => 'White'])->assertRedirect();
    pimPost($store, pimThread(), ['material' => 'Cotton', 'color' => 'Black'])->assertRedirect();

    $items = MaterialItem::orderBy('id')->get();
    expect($items[0]->sku)->toBe('THD-00001')
        ->and($items[0]->name)->toBe('Thread - Polyester Spun 27 - White')
        ->and($items[1]->sku)->toBe('THD-00002');
});

it('warns about a duplicate and saves it only when allowed', function () {
    $store = pimUser('store');
    $specs = ['material' => 'Polyester', 'color' => 'White'];
    pimPost($store, pimThread(), $specs);

    pimPost($store, pimThread(), ['material' => ' polyester ', 'color' => 'WHITE'])->assertSessionHasErrors('duplicate');
    expect(MaterialItem::count())->toBe(1);

    pimPost($store, pimThread(), ['material' => 'polyester', 'color' => 'white'], ['allow_duplicate' => 1])->assertSessionHasNoErrors();
    expect(MaterialItem::count())->toBe(2);
});

it('needs at least one detail', function () {
    pimPost(pimUser('store'), pimThread(), [])->assertSessionHasErrors('specs');
});

it('keeps the code when an item is edited, and does not move its category', function () {
    $store = pimUser('store');
    pimPost($store, pimThread(), ['material' => 'Polyester']);
    $item = MaterialItem::first();
    $other = MaterialCategory::where('short_code', 'ZIP')->first();

    $this->actingAs($store)->put(route('production_items.update', $item), ['category_id' => $other->id, 'specs' => ['material' => 'Nylon']])->assertRedirect();

    $item->refresh();
    expect($item->sku)->toBe('THD-00001')->and($item->category_id)->toBe(pimThread()->id)->and($item->name)->toBe('Thread - Nylon');
});

it('learns a new value as a suggestion', function () {
    pimPost(pimUser('store'), pimThread(), ['material' => 'Polyester', 'color' => 'Sky Blue']);

    expect(\App\Models\MaterialOption::where('field_key', 'color')->where('value', 'Sky Blue')->exists())->toBeTrue();
});

it('lets merchant view but not create, and store reach the setup', function () {
    $merchant = pimUser('merchant');
    $this->actingAs($merchant)->get(route('production_items.index'))->assertOk();
    $this->actingAs($merchant)->get(route('production_items.create'))->assertForbidden();
    pimPost($merchant, pimThread(), ['material' => 'X'])->assertForbidden();

    $this->actingAs(pimUser('store'))->get(route('production_items.setup'))->assertOk();
    $this->actingAs($merchant)->get(route('production_items.setup'))->assertForbidden();
});

it('shows the list, the form and the setup screens', function () {
    $store = pimUser('store');
    pimPost($store, pimThread(), ['material' => 'Polyester']);

    $this->actingAs($store)->get(route('production_items.index'))->assertOk()->assertSee('THD-00001');
    $this->actingAs($store)->get(route('production_items.index', ['type' => 'TRM', 'q' => 'poly']))->assertOk()->assertSee('THD-00001');
    $this->actingAs($store)->get(route('production_items.create'))->assertOk();
    $this->actingAs($store)->get(route('production_items.edit', MaterialItem::first()))->assertOk();
    $this->actingAs($store)->get(route('production_items.setup'))->assertOk()->assertSee('Sewing Trim');
});

it('adds a category and locks its short code once items exist', function () {
    $store = pimUser('store');
    $type = MaterialItemType::where('code', 'TRM')->first();

    $this->actingAs($store)->post(route('production_items.setup.categories.store'), [
        'item_type_id' => $type->id, 'name' => 'Rope', 'short_code' => 'rop', 'fields' => [['label' => 'Material'], ['label' => 'Thickness']],
    ])->assertSessionHasNoErrors();
    $cat = MaterialCategory::where('short_code', 'ROP')->firstOrFail();
    expect(collect($cat->fields())->pluck('key')->all())->toBe(['material', 'thickness']);

    pimPost($store, $cat, ['material' => 'Cotton']);
    $this->actingAs($store)->put(route('production_items.setup.categories.update', $cat), ['name' => 'Rope', 'short_code' => 'RPE', 'fields' => [['label' => 'Material', 'key' => 'material']], 'is_active' => 1]);

    expect($cat->refresh()->short_code)->toBe('ROP');
});

it('imports a file, and imports nothing when one row is wrong', function () {
    $store = pimUser('store');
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
    $store = pimUser('store');
    pimPost($store, pimThread(), ['material' => 'Polyester']);

    $this->actingAs($store)->getJson(route('production_items.check', ['category_id' => pimThread()->id, 'specs' => ['material' => 'polyester']]))
        ->assertOk()->assertJsonCount(1, 'duplicates');
});

it('toggles an item inactive and exports', function () {
    $store = pimUser('store');
    pimPost($store, pimThread(), ['material' => 'Polyester']);
    $item = MaterialItem::first();

    $this->actingAs($store)->post(route('production_items.toggle', $item))->assertRedirect();
    expect($item->refresh()->status)->toBe('inactive');
    $this->actingAs($store)->get(route('production_items.export'))->assertOk();
});
