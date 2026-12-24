<?php

use App\Models\Buyer;
use App\Models\ExcelCell;
use App\Models\ExcelFile;
use App\Models\ExcelHeader;
use App\Models\ExcelRow;
use App\Models\PraExtraColumn;
use App\Models\User;
use App\Support\PraExtraColumns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function pecAdmin(): User
{
    $admin = User::factory()->create();
    Role::findOrCreate('admin', 'web');
    $admin->assignRole('admin');

    return $admin;
}

function pecHeader(): ExcelHeader
{
    $role = Role::findOrCreate('supply_chain', 'web');

    return ExcelHeader::create(['header_name' => 'Consolidator PI', 'header_key' => 'consolidator_pi', 'owner_role_id' => $role->id, 'position' => 1, 'field_type' => 'text', 'is_active' => true]);
}

it('lets an admin add a PRA extra column for one buyer', function () {
    $buyer = Buyer::create(['buyer_code' => 'HB', 'buyer_name' => 'HUGO BOSS']);
    $header = pecHeader();

    $this->withoutVite()->actingAs(pecAdmin())->get(route('admin.pra-extra-columns.index'))->assertOk()->assertSee('PRA Extra Columns');

    $this->actingAs(pecAdmin())->post(route('admin.pra-extra-columns.store'), [
        'label' => 'Consolidator PI', 'buyer_id' => $buyer->id, 'header_id' => $header->id, 'is_active' => 1,
    ])->assertSessionHasNoErrors();

    expect(PraExtraColumn::count())->toBe(1);
});

it('applies a PRA extra column only to its buyer and reads the value from the source row', function () {
    $hugo = Buyer::create(['buyer_code' => 'HB', 'buyer_name' => 'HUGO BOSS']);
    Buyer::create(['buyer_code' => 'OT', 'buyer_name' => 'OTHER']);
    $header = pecHeader();
    PraExtraColumn::create(['buyer_id' => $hugo->id, 'label' => 'Consolidator PI', 'header_id' => $header->id]);
    PraExtraColumn::create(['buyer_id' => null, 'label' => 'For all', 'header_id' => $header->id, 'sort_order' => 60]);

    expect(PraExtraColumns::forBuyers(['HUGO BOSS'])->pluck('label')->all())->toBe(['Consolidator PI', 'For all'])
        ->and(PraExtraColumns::forBuyers(['OTHER'])->pluck('label')->all())->toBe(['For all']);

    $file = ExcelFile::create(['file_name' => 'a.xlsx', 'original_file_name' => 'a.xlsx', 'file_path' => 'a.xlsx', 'uploaded_by' => User::factory()->create()->id, 'buyer_id' => null, 'total_rows' => 1]);
    $row = ExcelRow::create(['excel_file_id' => $file->id, 'row_number' => 1, 'origin' => ExcelRow::ORIGIN_IMPORTED]);
    ExcelCell::create(['row_id' => $row->id, 'header_id' => $header->id, 'value' => 'CPI-778']);

    $cols = PraExtraColumns::forBuyers(['HUGO BOSS']);
    expect(PraExtraColumns::valuesForRow($row->id, $cols)[$cols->first()->id])->toBe('CPI-778');
});

it('lets a Supply Chain user set up a PRA extra column, but not other departments', function () {
    $header = pecHeader();

    $sc = User::factory()->create();
    $sc->assignRole('supply_chain');

    $this->withoutVite()->actingAs($sc)->get(route('admin.pra-extra-columns.index'))->assertOk();
    $this->actingAs($sc)->post(route('admin.pra-extra-columns.store'), [
        'label' => 'Consolidator PI', 'header_id' => $header->id, 'is_active' => 1,
    ])->assertSessionHasNoErrors();
    expect(PraExtraColumn::count())->toBe(1);

    $other = User::factory()->create();
    Role::findOrCreate('store', 'web');
    $other->assignRole('store');
    $this->actingAs($other)->get(route('admin.pra-extra-columns.index'))->assertForbidden();

    // It is a tab of Payment Requests.
    $this->withoutVite()->actingAs($sc)->get(route('supply_chain.payment_requests.index'))->assertOk()->assertSee(route('admin.pra-extra-columns.index'), false);
});
