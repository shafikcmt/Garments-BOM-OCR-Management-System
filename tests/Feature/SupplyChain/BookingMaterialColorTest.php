<?php

use App\Models\BookingPo;
use App\Models\ExcelCell;
use App\Models\ExcelFile;
use App\Models\ExcelHeader;
use App\Models\ExcelRow;
use App\Models\User;
use App\Services\BookingPoSourceService;
use Spatie\Permission\Models\Role;

/**
 * The PO's Color is the Material Color, never the garment (GMTS) colour while a material
 * colour is there, even though the GMTS Color column comes first in the sheet.
 *
 * @param  array<int, array{0: string, 1: string, 2: ?string, 3: int}>  $lines  style, GMTS colour, material colour, qty
 * @return array<int, ExcelRow>
 */
function bmcRows(array $lines): array
{
    $owner = Role::findOrCreate('supply_chain', 'web');
    $headers = [];
    foreach ([
        'buyer_name' => 'Buyer Name', 'season_name' => 'Season Name', 'vendor_name' => 'Vendor Name', 'style_name' => 'Style Name',
        'gmts_color_name' => 'GMTS Color Name', 'material_description' => 'Material Description', 'sap_code' => 'SAP Code',
        'material_color' => 'Material Color', 'po_no' => 'Material PO Number', 'materials_ordered' => 'Materials Ordered',
    ] as $key => $name) {
        $headers[$key] = ExcelHeader::firstOrCreate(['header_key' => $key], [
            'header_name' => $name, 'owner_role_id' => $owner->id, 'position' => count($headers) + 1, 'field_type' => 'text', 'is_active' => true,
        ]);
    }

    $file = ExcelFile::create([
        'file_name' => 'bom.xlsx', 'original_file_name' => 'bom.xlsx', 'file_path' => 'bom.xlsx',
        'uploaded_by' => User::factory()->create()->id, 'total_rows' => count($lines),
    ]);

    return array_map(function (array $line, int $i) use ($file, $headers) {
        [$style, $gmts, $material, $qty] = $line;
        $row = ExcelRow::create(['excel_file_id' => $file->id, 'row_number' => $i + 1, 'origin' => ExcelRow::ORIGIN_IMPORTED]);
        foreach ([
            'buyer_name' => "Macy's", 'season_name' => 'SU27', 'vendor_name' => 'Universal', 'style_name' => $style,
            'gmts_color_name' => $gmts, 'material_description' => 'Elastic', 'sap_code' => 'EI-101325',
            'material_color' => $material, 'materials_ordered' => (string) $qty,
        ] as $key => $value) {
            ExcelCell::create(['row_id' => $row->id, 'header_id' => $headers[$key]->id, 'value' => $value]);
        }

        return $row->fresh();
    }, $lines, array_keys($lines));
}

function bmcSupplyChain(): User
{
    return User::factory()->create(['status' => 1])->assignRole(Role::findOrCreate('supply_chain', 'web'));
}

/** Style => [colour, qty] of each PO line. */
function bmcLines(BookingPo $po): array
{
    return collect($po->fresh()->booking_data['items'])
        ->map(fn ($i) => [$i['style_order'], $i['color'], (float) $i['booking_qty']])->all();
}

it('puts the material color on the PO, not the garment color', function () {
    [$a] = bmcRows([['100247242MN', 'GALLANT GREEN', 'White', 3876], ['100245330MN', 'Blue Tempest', 'Black', 1947]]);

    $html = $this->actingAs(bmcSupplyChain())->postJson(route('supply_chain.bookings.preview', $a))->assertOk()->json('preview_html');
    expect($html)->toContain('White')->toContain('Black');

    $this->postJson(route('supply_chain.bookings.generate', $a))->assertOk();
    $po = BookingPo::sole();

    expect($po->color)->toBe('White')
        ->and(bmcLines($po))->toBe([['100247242MN', 'White', 3876.0], ['100245330MN', 'Black', 1947.0]]);
    $this->get(route('supply_chain.bookings.print', $po))->assertOk()
        ->assertSee('White')->assertDontSee('GALLANT GREEN')->assertDontSee('Blue Tempest');
});

it('uses the garment color only when the sheet has no material color', function () {
    [$a] = bmcRows([['S1', 'Navy', '', 100]]);

    $this->actingAs(bmcSupplyChain())->postJson(route('supply_chain.bookings.generate', $a))->assertOk();

    expect(BookingPo::sole()->color)->toBe('Navy');
});

it('gives Store and payment requests the material color too', function () {
    [$a, $b] = bmcRows([['S1', 'GALLANT GREEN', 'White', 100], ['S2', 'Navy', '', 50]]);
    $source = app(BookingPoSourceService::class);

    expect($source->sourceValueForRow($a, 'material_color'))->toBe('White')
        ->and($source->sourceValueForRow($a, 'gmts_color'))->toBe('GALLANT GREEN')
        ->and($source->sourceValueForRow($b, 'material_color'))->toBe('Navy');
});

it('corrects every line of an older PO on re-generate, whichever line it was booked from', function () {
    [$a, $b] = bmcRows([['100247242MN', 'GALLANT GREEN', 'White', 3876], ['100245330MN', 'Blue Tempest', 'Black', 1947]]);
    $this->actingAs(bmcSupplyChain())->postJson(route('supply_chain.bookings.generate', $a))->assertOk();

    // As the old version saved it: garment colours, and owned by the row on the second line.
    $po = BookingPo::sole();
    $data = $po->booking_data;
    $data['admin_control'] = ['access_version' => 1, 'edit_permission' => 'all_users', 'authorized_user_ids' => [], 'locked' => false, 'lock_scope' => 'all_users'];
    $data['items'][0]['color'] = 'GALLANT GREEN';
    $data['items'][1]['color'] = 'Blue Tempest';
    $po->update(['booking_data' => $data, 'excel_row_id' => $b->id, 'color' => 'Blue Tempest']);

    $this->postJson(route('supply_chain.bookings.regenerate', $po))->assertOk();

    expect(bmcLines($po))->toBe([['100247242MN', 'White', 3876.0], ['100245330MN', 'Black', 1947.0]])
        ->and((float) $po->fresh()->qty)->toBe(5823.0);
});

it('splits an older line that held two material colors, keeping the total quantity', function () {
    [$a, $b, $c] = bmcRows([['S1', 'Navy', 'White', 100], ['S1', 'Navy', 'Black', 40], ['S1', 'Navy', 'White', 10]]);
    $this->actingAs(bmcSupplyChain())->postJson(route('supply_chain.bookings.generate', $a))->assertOk();

    $po = BookingPo::sole();
    $data = $po->booking_data;
    $data['admin_control'] = ['access_version' => 1, 'edit_permission' => 'all_users', 'authorized_user_ids' => [], 'locked' => false, 'lock_scope' => 'all_users'];
    $data['items'] = [array_replace($data['items'][0], ['color' => 'Navy', 'row_id' => $a->id, 'row_ids' => [$a->id, $b->id, $c->id], 'booking_qty' => 150, 'tolerance_qty' => 4.5])];
    $po->update(['booking_data' => $data, 'color' => 'Navy']);

    $this->postJson(route('supply_chain.bookings.regenerate', $po))->assertOk();

    expect(bmcLines($po))->toBe([['S1', 'White', 110.0], ['S1', 'Black', 40.0]])
        ->and(collect($po->fresh()->booking_data['items'])->pluck('tolerance_qty')->all())->toEqual([3.3, 1.2])
        ->and((float) $po->fresh()->qty)->toBe(150.0);
});
