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
 * SAP Code / Article on the PO is the Workspace's SAP Code. A blank code stays blank:
 * it used to be filled with the vendor's name.
 *
 * @param  array<string, ?string>  $lines  material description => SAP code
 * @return array<int, ExcelRow>
 */
function bscRows(array $lines): array
{
    $owner = Role::findOrCreate('supply_chain', 'web');
    foreach ([
        'buyer_name' => 'Buyer Name', 'season_name' => 'Season Name', 'vendor_name' => 'Vendor Name', 'style_name' => 'Style Name',
        'material_description' => 'Material Description', 'sap_code' => 'SAP Code',
        'po_no' => 'Material PO Number', 'materials_ordered' => 'Materials Ordered',
    ] as $key => $name) {
        ExcelHeader::firstOrCreate(['header_key' => $key], [
            'header_name' => $name, 'owner_role_id' => $owner->id, 'position' => 1, 'field_type' => 'text', 'is_active' => true,
        ]);
    }

    $file = ExcelFile::create([
        'file_name' => 'bom.xlsx', 'original_file_name' => 'bom.xlsx', 'file_path' => 'bom.xlsx',
        'uploaded_by' => User::factory()->create()->id, 'total_rows' => count($lines),
    ]);

    $rows = [];
    foreach ($lines as $description => $code) {
        $row = ExcelRow::create(['excel_file_id' => $file->id, 'row_number' => count($rows) + 1, 'origin' => ExcelRow::ORIGIN_IMPORTED]);
        foreach ([
            'buyer_name' => "Macy's", 'season_name' => 'SU27', 'vendor_name' => 'Avery Dennison', 'style_name' => '100245330MN',
            'material_description' => $description, 'materials_ordered' => '206',
        ] as $key => $value) {
            bscSet($row, $key, $value);
        }
        if ($code !== null) {
            bscSet($row, 'sap_code', $code);
        }
        $rows[] = $row->fresh();
    }

    return $rows;
}

function bscSet(ExcelRow $row, string $key, string $value): void
{
    ExcelCell::updateOrCreate(['row_id' => $row->id, 'header_id' => ExcelHeader::where('header_key', $key)->value('id')], ['value' => $value]);
}

/** Description => SAP code / article of each PO line. */
function bscArticles(BookingPo $po): array
{
    return collect($po->fresh()->booking_data['items'])->mapWithKeys(fn ($i) => [$i['description'] => (string) $i['supplier_article']])->all();
}

/** The PO lines table only: the vendor's name belongs in the TO box above it. */
function bscLinesHtml(string $html): string
{
    expect($html)->toContain('SAP Code / Article</th>');

    return \Illuminate\Support\Str::after($html, 'SAP Code / Article</th>');
}

it('leaves the SAP code blank instead of showing the vendor name', function () {
    // Rows with a SAP code are booked apart from rows without one.
    [$blank, $coded] = bscRows(['Carton Sticker' => null, 'Price Ticket' => 'AD-5521']);
    $this->actingAs(User::factory()->create(['status' => 1])->assignRole(Role::findOrCreate('supply_chain', 'web')));

    $preview = fn (ExcelRow $row) => $this->postJson(route('supply_chain.bookings.preview', $row))->assertOk()->json('preview_html');
    expect(bscLinesHtml($preview($blank)))->toContain('Carton Sticker')->not->toContain('<td>Avery Dennison</td>')
        ->and(bscLinesHtml($preview($coded)))->toContain('<td>AD-5521</td>');

    $this->postJson(route('supply_chain.bookings.generate', $blank))->assertOk();
    expect(bscArticles(BookingPo::sole()))->toBe(['Carton Sticker' => '']);
});

it('cleans a PO already made with the vendor name, and re-generating picks up the codes filled since', function () {
    [$a, $b] = bscRows(['Carton Sticker' => null, 'Price Ticket' => null]);
    $this->actingAs(User::factory()->create(['status' => 1])->assignRole(Role::findOrCreate('supply_chain', 'web')));
    $this->postJson(route('supply_chain.bookings.generate', $a))->assertOk();

    // The PO as it was saved before the fix.
    $po = BookingPo::sole();
    $data = $po->booking_data;
    $data['admin_control'] = ['access_version' => 1, 'edit_permission' => 'all_users', 'authorized_user_ids' => [], 'locked' => false, 'lock_scope' => 'all_users'];
    foreach ($data['items'] as &$item) {
        $item['supplier_article'] = 'Avery Dennison';
    }
    unset($item);
    $po->update(['booking_data' => $data, 'supplier_article' => 'Avery Dennison']);

    expect(bscLinesHtml($this->get(route('supply_chain.bookings.print', $po))->assertOk()->getContent()))
        ->toContain('Carton Sticker')->not->toContain('<td>Avery Dennison</td>')
        ->and($po->fresh()->supplier_article)->toBeNull()
        ->and($po->fresh()->toStockPayload()['sap_code'])->toBeNull()
        ->and(app(BookingPoSourceService::class)->paymentSnapshot($po->fresh())['sap_code'])->toBeNull();

    bscSet($a, 'sap_code', 'AD-1001');
    bscSet($b, 'sap_code', 'AD-1002');
    $this->postJson(route('supply_chain.bookings.regenerate', $po))->assertOk();
    expect(bscArticles($po))->toBe(['Carton Sticker' => 'AD-1001', 'Price Ticket' => 'AD-1002']);
});
