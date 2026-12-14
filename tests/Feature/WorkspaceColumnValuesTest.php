<?php

use App\Models\ExcelCell;
use App\Models\ExcelFile;
use App\Models\ExcelHeader;
use App\Models\ExcelRow;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function cvSetup(): array
{
    $owner = Role::findOrCreate('supply_chain', 'web');
    Role::findOrCreate('admin', 'web');
    $h = [];
    foreach (['vendor_name' => 'Vendor Name', 'style_name' => 'Style Name', 'sap_code' => 'SAP Code'] as $i => $name) {
        $h[$i] = ExcelHeader::create(['header_key' => $i, 'header_name' => $name, 'owner_role_id' => $owner->id, 'position' => count($h) + 1, 'field_type' => 'text', 'is_active' => true]);
    }
    $file = ExcelFile::create(['file_name' => 'b.xlsx', 'original_file_name' => 'b.xlsx', 'file_path' => 'b.xlsx', 'uploaded_by' => User::factory()->create()->id, 'total_rows' => 3]);
    foreach ([['J-Long', 'TR_Flex', '1000744'], ['J-Long', 'TR_Flex', '1000745'], ['Wilson', 'TR_Other', '1000999']] as $n => [$vendor, $style, $sap]) {
        $row = ExcelRow::create(['excel_file_id' => $file->id, 'row_number' => $n + 1, 'origin' => ExcelRow::ORIGIN_IMPORTED]);
        foreach (['vendor_name' => $vendor, 'style_name' => $style, 'sap_code' => $sap] as $key => $value) {
            ExcelCell::create(['row_id' => $row->id, 'header_id' => $h[$key]->id, 'value' => $value]);
        }
    }

    return [$file, $h, User::factory()->create()->assignRole('admin')];
}

it('lists every value of a column when nothing else is filtered', function () {
    [$file, $h, $user] = cvSetup();

    $this->actingAs($user)->getJson(route('uploaded-files.column_values', $file) . '?header_id=' . $h['sap_code']->id)
        ->assertOk()->assertJsonPath('values', ['1000744', '1000745', '1000999']);
});

it('narrows a column list to the rows left by the other filters and ticks', function () {
    [$file, $h, $user] = cvSetup();
    $base = route('uploaded-files.column_values', $file);

    // Text filter on vendor.
    $this->actingAs($user)->getJson($base . '?' . http_build_query(['header_id' => $h['sap_code']->id, 'filters' => [$h['vendor_name']->id => 'Wilson']]))
        ->assertJsonPath('values', ['1000999']);

    // Ticked style.
    $this->actingAs($user)->getJson($base . '?' . http_build_query(['header_id' => $h['sap_code']->id, 'pick' => [$h['style_name']->id => ['TR_Flex']]]))
        ->assertJsonPath('values', ['1000744', '1000745']);

    // The column's own filter does not hide its other values.
    $this->actingAs($user)->getJson($base . '?' . http_build_query(['header_id' => $h['vendor_name']->id, 'filters' => [$h['vendor_name']->id => 'Wilson'], 'pick' => [$h['style_name']->id => ['TR_Flex']]]))
        ->assertJsonPath('values', ['J-Long']);

    // Global search.
    $this->actingAs($user)->getJson($base . '?' . http_build_query(['header_id' => $h['sap_code']->id, 'search' => 'TR_Other']))
        ->assertJsonPath('values', ['1000999']);
});

it('offers (Blank) in a column list and filters the sheet to rows with nothing in that column', function () {
    [$file, $h, $user] = cvSetup();
    $blankRow = ExcelRow::create(['excel_file_id' => $file->id, 'row_number' => 4, 'origin' => ExcelRow::ORIGIN_IMPORTED]);
    ExcelCell::create(['row_id' => $blankRow->id, 'header_id' => $h['vendor_name']->id, 'value' => 'Wilson']);
    ExcelCell::create(['row_id' => $blankRow->id, 'header_id' => $h['sap_code']->id, 'value' => '   ']); // spaces only = blank
    $base = route('uploaded-files.column_values', $file);

    // The SAP Code list says some rows are blank; Style (blank cell missing on row 4) too.
    $this->actingAs($user)->getJson($base . '?header_id=' . $h['sap_code']->id)->assertJsonPath('blank', true);
    $this->actingAs($user)->getJson($base . '?header_id=' . $h['style_name']->id)->assertJsonPath('blank', true);
    // Not offered while the user types to narrow the list, nor when no row is blank.
    $this->actingAs($user)->getJson($base . '?header_id=' . $h['sap_code']->id . '&q=100')->assertJsonPath('blank', false);
    $this->actingAs($user)->getJson($base . '?' . http_build_query(['header_id' => $h['sap_code']->id, 'filters' => [$h['vendor_name']->id => 'J-Long']]))->assertJsonPath('blank', false);

    // Ticking (Blank) on the sheet keeps only the blank rows (row 4); (Blank) + a value keeps both kinds.
    $firstRowId = ExcelCell::where('header_id', $h['sap_code']->id)->where('value', '1000744')->value('row_id');
    $show = fn (array $pick) => $this->withoutVite()->actingAs($user)->get(route('uploaded-files.show', $file) . '?' . http_build_query(['pick' => [$h['sap_code']->id => $pick]]))->assertOk()->viewData('allMatchingRowIds');

    $onlyBlank = $show(['__BLANK__']);
    expect($onlyBlank)->toContain($blankRow->id)->not->toContain($firstRowId);

    $both = $show(['__BLANK__', '1000744']);
    expect($both)->toContain($blankRow->id)->toContain($firstRowId);

    $onlyValue = $show(['1000744']);
    expect($onlyValue)->toContain($firstRowId)->not->toContain($blankRow->id);
});
