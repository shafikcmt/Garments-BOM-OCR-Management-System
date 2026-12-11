<?php

use App\Models\BookingPo;
use App\Models\ExcelCell;
use App\Models\ExcelFile;
use App\Models\ExcelHeader;
use App\Models\ExcelRow;
use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * A line whose Materials to be Ordered is 0 has nothing to book, so it must not
 * land on a PO; and the user can take any other line off a PO in the preview.
 * Lines left off stay pending (no PO number) for a later booking.
 */
function zqUser(): User
{
    Role::findOrCreate('supply_chain', 'web');

    return User::factory()->create()->assignRole('supply_chain');
}

function zqHeaders(): void
{
    $owner = Role::findOrCreate('supply_chain', 'web');
    $position = 1;

    foreach ([
        'buyer_name' => 'Buyer Name', 'season_name' => 'Season Name', 'vendor_name' => 'Vendor Name',
        'style_name' => 'Style Name', 'material_description' => 'Material Description',
        'color' => 'Color', 'po_no' => 'Material PO Number', 'materials_ordered' => 'Materials to be Ordered',
    ] as $key => $name) {
        ExcelHeader::firstOrCreate(['header_key' => $key], [
            'header_name' => $name, 'owner_role_id' => $owner->id, 'position' => $position++,
            'field_type' => 'text', 'is_active' => true,
        ]);
    }
}

/** The PO number written to a row's workspace (null while the row is still pending). */
function zqPoOf(ExcelRow $row): ?string
{
    $value = ExcelCell::where('row_id', $row->id)->where('header_id', ExcelHeader::where('header_key', 'po_no')->value('id'))->value('value');

    return filled($value) ? $value : null;
}

/** Rows of one booking group (same buyer, season and vendor) with the given quantities and colours. */
function zqGroup(array $lines): array
{
    zqHeaders();

    $file = ExcelFile::create([
        'file_name' => 'bom.xlsx', 'original_file_name' => 'bom.xlsx', 'file_path' => 'bom.xlsx',
        'uploaded_by' => User::factory()->create()->id, 'buyer_id' => null, 'total_rows' => count($lines),
    ]);

    $rows = [];
    foreach ($lines as $i => [$colour, $qty]) {
        $row = ExcelRow::create(['excel_file_id' => $file->id, 'row_number' => $i + 1, 'origin' => ExcelRow::ORIGIN_IMPORTED]);
        foreach ([
            'buyer_name' => 'HUGO BOSS', 'season_name' => 'WI-27', 'vendor_name' => 'Suzhou Oracle',
            'style_name' => 'TR_Flex', 'material_description' => 'Fabric Shell', 'color' => $colour,
            'materials_ordered' => (string) $qty,
        ] as $key => $value) {
            ExcelCell::create(['row_id' => $row->id, 'header_id' => ExcelHeader::where('header_key', $key)->value('id'), 'value' => $value]);
        }
        $rows[] = $row->fresh();
    }

    return $rows;
}

it('leaves zero-quantity lines off the booking preview and says how many were left out', function () {
    [$a, $b, $c] = zqGroup([['001 Black', 1591], ['23', 0], ['216', 0]]);

    $json = $this->actingAs(zqUser())->postJson(route('supply_chain.bookings.preview', $a))->assertOk()->json();

    expect($json['group_rows'])->toBe(1)
        ->and($json['preview_html'])->toContain('001 Black')->not->toContain('216')
        ->and($json['preview_html'])->toContain('2 line(s) with Materials to be Ordered = 0');

    // Previewing from a zero-quantity row books the same group, without that row.
    $this->actingAs(zqUser())->postJson(route('supply_chain.bookings.preview', $b))->assertOk()
        ->assertJsonPath('group_rows', 1);
});

it('refuses a booking when every line has nothing to order', function () {
    [$a, $b] = zqGroup([['001 Black', 0], ['23', 0]]);

    $this->actingAs(zqUser())->postJson(route('supply_chain.bookings.preview', $a))
        ->assertStatus(422)->assertJsonPath('success', false)
        ->assertJsonFragment(['message' => 'Nothing to book: Materials to be Ordered is 0 for the selected line(s), so no PO was made. Update the quantity first.']);

    $this->actingAs(zqUser())->postJson(route('supply_chain.bookings.generate', $a))->assertStatus(422);
    expect(BookingPo::count())->toBe(0);
});

it('generates a PO without the zero-quantity lines and leaves them pending', function () {
    [$a, $b, $c] = zqGroup([['001 Black', 1591], ['23', 0], ['216', 0]]);

    $this->actingAs(zqUser())->postJson(route('supply_chain.bookings.generate', $a))->assertOk()->assertJsonPath('success', true);

    $po = BookingPo::firstOrFail();
    expect($po->booking_data['items'])->toHaveCount(1)
        ->and($po->booking_data['items'][0]['color'])->toBe('001 Black')
        ->and((float) $po->qty)->toBe(1591.0)
        ->and(zqPoOf($a))->toBe($po->po_no)
        ->and(zqPoOf($b))->toBeNull()
        ->and(zqPoOf($c))->toBeNull();
});

it('lets the user take a line off the PO in the preview, and keeps it pending', function () {
    [$a, $b, $c] = zqGroup([['001 Black', 1000], ['23', 500], ['216', 200]]);
    $user = zqUser();

    // The preview offers Remove on each line and carries the row it came from.
    $html = $this->actingAs($user)->postJson(route('supply_chain.bookings.preview', $a))->assertOk()->json('preview_html');
    expect($html)->toContain('bf-line-remove')->toContain('data-row-id="'.$b->id.'"');

    $this->actingAs($user)->postJson(route('supply_chain.bookings.generate', $a), ['excluded_rows' => [$b->id]])->assertOk();

    $po = BookingPo::firstOrFail();
    expect(collect($po->booking_data['items'])->pluck('color')->all())->toBe(['001 Black', '216'])
        ->and((float) $po->qty)->toBe(1200.0)
        ->and(zqPoOf($b))->toBeNull()               // still pending, free for another booking
        ->and(zqPoOf($c))->toBe($po->po_no);

    // Removing every line is refused.
    [$d, $e] = zqGroup([['Red', 10], ['Blue', 20]]);
    $this->actingAs($user)->postJson(route('supply_chain.bookings.generate', $d), ['excluded_rows' => [$d->id, $e->id]])->assertStatus(422);
});
