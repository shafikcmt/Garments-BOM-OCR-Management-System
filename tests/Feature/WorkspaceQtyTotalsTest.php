<?php

use App\Models\ExcelCell;
use App\Models\ExcelFile;
use App\Models\ExcelHeader;
use App\Models\ExcelRow;
use App\Models\User;
use Spatie\Permission\Models\Role;

/** A filtered sheet totals the quantity columns, like it already does for PI Amount. */
it('shows a total over the filtered rows for quantity columns only', function () {
    $role = Role::findOrCreate('merchant', 'web');
    $user = User::factory()->create()->assignRole('merchant');
    $file = ExcelFile::create(['file_name' => 'b.xlsx', 'original_file_name' => 'b.xlsx', 'file_path' => 'b.xlsx',
        'status' => 'processing', 'uploaded_by' => $user->id, 'buyer_id' => null, 'total_rows' => 2]);

    $mk = fn ($name, $pos) => ExcelHeader::create(['header_name' => $name, 'header_key' => str($name)->snake()->toString(),
        'owner_role_id' => $role->id, 'position' => $pos, 'field_type' => 'text', 'value_mode' => 'manual', 'is_active' => true]);
    $style = $mk('Style Name', 1);
    $qty = $mk('Materials Ordered', 2);
    $status = $mk('Material Order Status', 3);

    foreach ([['A', '1,000'], ['A', '250.5']] as $i => [$s, $q]) {
        $row = ExcelRow::create(['excel_file_id' => $file->id, 'row_number' => $i + 1]);
        ExcelCell::create(['row_id' => $row->id, 'header_id' => $style->id, 'value' => $s]);
        ExcelCell::create(['row_id' => $row->id, 'header_id' => $qty->id, 'value' => $q]);
        ExcelCell::create(['row_id' => $row->id, 'header_id' => $status->id, 'value' => '5']);
    }

    $page = $this->actingAs($user)
        ->get(route('uploaded-files.show', ['excelFile' => $file->id, 'search' => 'A']))
        ->assertOk()->getContent();

    expect($page)->toContain('<b class="pi-total-num">1,250.50</b>');
    expect(substr_count($page, 'pi-total-chip'))->toBeGreaterThanOrEqual(1);
});
