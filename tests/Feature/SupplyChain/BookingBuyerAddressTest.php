<?php

use App\Models\BookingDeliveryDestination;
use App\Models\BookingPo;
use App\Models\Buyer;
use App\Models\ExcelCell;
use App\Models\ExcelFile;
use App\Models\ExcelHeader;
use App\Models\ExcelRow;
use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * Bill To / Ship To on a new PO come from the saved list for its buyer. The company
 * address used to be fixed text in the code, so nobody could see or delete it.
 */
function addrUser(string $role = 'supply_chain'): User
{
    Role::findOrCreate($role, 'web');

    return User::factory()->create()->assignRole($role);
}

function addrRow(string $buyerName, ?int $fileBuyerId = null): ExcelRow
{
    $owner = Role::findOrCreate('supply_chain', 'web');
    $file = ExcelFile::create([
        'file_name' => 'bom.xlsx', 'original_file_name' => 'bom.xlsx', 'file_path' => 'bom.xlsx',
        'uploaded_by' => User::factory()->create()->id, 'buyer_id' => $fileBuyerId, 'total_rows' => 1,
    ]);
    $row = ExcelRow::create(['excel_file_id' => $file->id, 'row_number' => 1, 'origin' => ExcelRow::ORIGIN_IMPORTED]);
    $position = 1;

    foreach ([
        'buyer_name' => ['Buyer Name', $buyerName], 'season_name' => ['Season Name', 'SU27'],
        'vendor_name' => ['Vendor Name', 'Suzhou Oracle'], 'style_name' => ['Style Name', '718056'],
        'material_description' => ['Material Description', 'Match book'], 'color' => ['Color', 'Indigo'],
        'po_no' => ['Material PO Number', ''], 'materials_ordered' => ['Materials to be Ordered', '100'],
    ] as $key => [$name, $value]) {
        $header = ExcelHeader::firstOrCreate(['header_key' => $key], [
            'header_name' => $name, 'owner_role_id' => $owner->id, 'position' => $position++, 'field_type' => 'text', 'is_active' => true,
        ]);
        ExcelCell::create(['row_id' => $row->id, 'header_id' => $header->id, 'value' => $value]);
    }

    return $row->fresh();
}

function addrPlace(string $kind, string $title, ?int $buyerId = null, array $more = []): BookingDeliveryDestination
{
    return BookingDeliveryDestination::create($more + [
        'buyer_id' => $buyerId, 'kind' => $kind, 'title' => $title, 'details' => $title.' address', 'is_active' => true, 'sort_order' => 50,
    ]);
}

function addrGenerate(ExcelRow $row): BookingPo
{
    test()->actingAs(addrUser())->postJson(route('supply_chain.bookings.generate', $row))->assertOk();

    return BookingPo::latest('id')->firstOrFail();
}

it('starts a PO with the buyer own Bill To and Ship To', function () {
    $ann = Buyer::create(['buyer_code' => 'AT', 'buyer_name' => 'Ann Taylor', 'is_active' => true]);
    $other = Buyer::create(['buyer_code' => 'HB', 'buyer_name' => 'Hugo Boss', 'is_active' => true]);
    $bill = addrPlace('bill_to', 'Ann HQ', $ann->id);
    $ship = addrPlace('ship_to', 'Ann Warehouse', $ann->id);
    addrPlace('bill_to', 'Hugo HQ', $other->id, ['sort_order' => 0]);

    // The sheet writes the name with a hyphen; it is still the same buyer.
    $row = addrRow('Ann-Taylor');
    $html = $this->actingAs(addrUser())->postJson(route('supply_chain.bookings.preview', $row))->assertOk()->json('preview_html');

    expect($html)->toContain('<option value="'.$bill->id.'" data-details="Ann HQ address" selected>')
        ->not->toContain('Hugo HQ');

    $data = addrGenerate($row)->booking_data;
    expect($data['consignee'])->toBe('Ann HQ address')
        ->and($data['delivery_destination_id'])->toBe((string) $ship->id)
        ->and($data['delivery_destination_details'])->toBe('Ann Warehouse address');
});

it('uses the buyer of the uploaded file before the name on the sheet', function () {
    $ann = Buyer::create(['buyer_code' => 'AT', 'buyer_name' => 'Ann Taylor', 'is_active' => true]);
    addrPlace('bill_to', 'Ann HQ', $ann->id);

    expect(addrGenerate(addrRow('AT Group', $ann->id))->booking_data['consignee'])->toBe('Ann HQ address');
});

it('leaves Ship To for the user when the buyer has several', function () {
    $ann = Buyer::create(['buyer_code' => 'AT', 'buyer_name' => 'Ann Taylor', 'is_active' => true]);
    addrPlace('ship_to', 'Ann Warehouse 1', $ann->id);
    addrPlace('ship_to', 'Ann Warehouse 2', $ann->id);

    expect(addrGenerate(addrRow('Ann Taylor'))->booking_data['delivery_destination_id'])->toBe('');
});

it('falls back to the all-buyers Bill To, which Admin can see and delete', function () {
    $company = BookingDeliveryDestination::where('kind', 'bill_to')->whereNull('buyer_id')->sole();
    $row = addrRow('Ann Taylor');

    $first = addrGenerate($row);
    expect($first->booking_data['consignee'])->toBe($company->details)
        ->and($first->booking_data['delivery_destination_id'])->toBe('');

    $admin = addrUser('admin');
    $this->actingAs($admin)->withoutVite()->get(route('admin.booking-delivery-destinations.index', ['kind' => 'bill_to']))
        ->assertOk()->assertSee($company->title)
        ->assertSee(route('admin.booking-delivery-destinations.destroy', $company), false);
    $this->actingAs($admin)->delete(route('admin.booking-delivery-destinations.destroy', $company))->assertRedirect();

    expect(addrGenerate(addrRow('Ann Taylor'))->booking_data['consignee'])->toBe('');

    // The PO made earlier still prints its own address.
    $this->actingAs(addrUser())->withoutVite()->get(route('supply_chain.bookings.print', $first))
        ->assertOk()->assertSee('Robin / Ashif');
});

it('does not add a Ship To saved later to a PO that already exists', function () {
    $ann = Buyer::create(['buyer_code' => 'AT', 'buyer_name' => 'Ann Taylor', 'is_active' => true]);
    $po = addrGenerate(addrRow('Ann Taylor'));

    // Old POs were stored before Ship To existed, so the keys are missing.
    $po->update(['booking_data' => collect($po->booking_data)->reject(fn ($v, $k) => str_starts_with($k, 'delivery_destination'))->all()]);
    addrPlace('ship_to', 'Later Warehouse', $ann->id);

    $this->actingAs(addrUser())->withoutVite()->get(route('supply_chain.bookings.print', $po))
        ->assertOk()->assertDontSee('Later Warehouse');
});

it('shows a user limited to some buyers only those buyers places', function () {
    $ann = Buyer::create(['buyer_code' => 'AT', 'buyer_name' => 'Ann Taylor', 'is_active' => true]);
    $hugo = Buyer::create(['buyer_code' => 'HB', 'buyer_name' => 'Hugo Boss', 'is_active' => true]);
    $annPlace = addrPlace('bill_to', 'Ann HQ', $ann->id);
    $hugoPlace = addrPlace('bill_to', 'Boss HQ', $hugo->id);
    $shared = BookingDeliveryDestination::where('kind', 'bill_to')->whereNull('buyer_id')->sole();

    $user = addrUser();
    $user->update(['buyer_scope_mode' => \App\Support\BuyerScope::MODE_SPECIFIC]);
    $user->buyers()->sync([$ann->id]);
    $user = $user->fresh();
    $form = ['kind' => 'bill_to', 'title' => 'Changed', 'details' => 'Changed'];

    foreach ([[], ['buyer_id' => $hugo->id]] as $filter) {
        $this->actingAs($user)->withoutVite()->get(route('supply_chain.destinations.index', $filter))
            ->assertOk()->assertDontSee('Boss HQ')->assertDontSee('Hugo Boss');
    }
    $this->get(route('supply_chain.destinations.index'))->assertSee('Ann HQ')->assertSee('View only')
        ->assertDontSee(route('supply_chain.destinations.destroy', $shared).'"', false);

    // Another buyer's place and the all-buyers place cannot be changed by address either.
    foreach ([$hugoPlace, $shared] as $place) {
        $this->put(route('supply_chain.destinations.update', $place), $form + ['buyer_id' => $ann->id])->assertForbidden();
        $this->delete(route('supply_chain.destinations.destroy', $place))->assertForbidden();
    }
    $this->post(route('supply_chain.destinations.store'), $form + ['buyer_id' => $hugo->id])->assertForbidden();
    $this->post(route('supply_chain.destinations.store'), $form)->assertSessionHasErrors('buyer_id');
    $this->put(route('supply_chain.destinations.update', $annPlace), $form + ['buyer_id' => $hugo->id])->assertForbidden();
    $this->postJson(route('supply_chain.bookings.destinations.store'), $form + ['buyer_id' => $hugo->id])->assertForbidden();
    $this->postJson(route('supply_chain.bookings.destinations.store'), $form)->assertForbidden();

    // Their own buyer still works.
    $this->put(route('supply_chain.destinations.update', $annPlace), $form + ['buyer_id' => $ann->id])->assertRedirect();
    expect($annPlace->fresh()->title)->toBe('Changed')
        ->and(BookingDeliveryDestination::where('title', 'Changed')->count())->toBe(1);

    // A user with access to all buyers still sees everything.
    $this->actingAs(addrUser())->get(route('supply_chain.destinations.index'))->assertSee('Boss HQ')->assertDontSee('View only');
});
