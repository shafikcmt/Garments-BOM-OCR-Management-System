<?php

use App\Models\ExcelCell;
use App\Models\ExcelFile;
use App\Models\ExcelHeader;
use App\Models\ExcelRow;
use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * PO Generate must show every style of a booking. Two styles order the same items
 * from the same vendor, and the vendor cell is not typed the same way on both (a
 * double space, a line break): the Vendor filter offers that name once, so picking
 * it has to bring both styles, in the list and in the preview.
 */
beforeEach(function () {
    $owner = Role::findOrCreate('supply_chain', 'web');
    $this->user = User::factory()->create()->assignRole($owner);

    $position = 1;
    foreach ([
        'buyer_name' => 'Buyer Name', 'style_name' => 'Style Name', 'season_name' => 'Season Name',
        'contract_shipment_date' => 'Contract Shipment Date', 'material_type' => 'Material Type',
        'sap_code' => 'SAP Code', 'vendor_name' => 'Vendor Name', 'materials_ordered' => 'Materials Ordered',
    ] as $key => $name) {
        $this->headers[$key] = ExcelHeader::create([
            'header_name' => $name, 'header_key' => $key, 'owner_role_id' => $owner->id,
            'position' => $position++, 'field_type' => 'text', 'is_active' => true,
        ]);
    }

    $this->file = ExcelFile::create([
        'file_name' => 'bom.xlsx', 'original_file_name' => 'bom.xlsx', 'file_path' => 'bom.xlsx',
        'uploaded_by' => $this->user->id, 'total_rows' => 0,
    ]);
    $this->n = 0;

    $this->line = function (string $style, string $item, string $vendor, string $shipDate, array $more = []) {
        $row = ExcelRow::create(['excel_file_id' => $this->file->id, 'row_number' => ++$this->n]);
        foreach ($more + [
            'buyer_name' => "Macy's", 'season_name' => 'SU27', 'style_name' => $style, 'material_type' => $item,
            'vendor_name' => $vendor, 'contract_shipment_date' => $shipDate, 'materials_ordered' => '100',
        ] as $key => $value) {
            ExcelCell::create(['row_id' => $row->id, 'header_id' => $this->headers[$key]->id, 'value' => $value]);
        }

        return $row;
    };

    $this->pending = fn (array $query = []) => $this->withoutVite()->actingAs($this->user)
        ->get(route('supply_chain.bookings.index', $query))->assertOk();
});

it('brings every spelling of the picked vendor, so no style is missing from the list', function (string $otherSpelling) {
    ($this->line)('100247242MN', 'Carton Sticker', 'Avery Dennison', '2027-03-24');
    ($this->line)('100245330MN', 'Carton Sticker', $otherSpelling, '2027-02-26');
    ($this->line)('100249999MN', 'Zipper', 'YKK', '2027-02-26');

    $page = ($this->pending)();
    $offered = collect($page->viewData('filterOptions')['vendors'])->filter(fn ($v) => str_starts_with(strtolower($v), 'avery'));
    expect($offered)->toHaveCount(1);

    $rows = ($this->pending)(['vendor' => [$offered->first()]])->viewData('pendingRows');
    expect($rows->pluck('booking_preview')->pluck('style_name')->sort()->values()->all())->toBe(['100245330MN', '100247242MN']);
})->with(['double space' => 'Avery  Dennison', 'line break' => "Avery Dennison\n", 'full stop' => 'AVERY DENNISON.', 'hard space' => "Avery\u{00A0}Dennison"]);

it('shows both styles on the row and in the preview when they are one booking', function () {
    $first = ($this->line)('100247242MN', 'Carton Sticker', 'Avery Dennison', '2027-03-24');
    $second = ($this->line)('100245330MN', 'Carton Sticker', 'Avery  Dennison', '2027-03-24');

    $page = ($this->pending)();
    $rows = $page->viewData('pendingRows');
    expect($rows->total())->toBe(1);
    $page->assertSee('Styles: 100247242MN, 100245330MN');

    foreach ([$first, $second] as $row) {
        $preview = $this->postJson(route('supply_chain.bookings.preview', $row), ['scope_rows' => $rows->first()->booking_member_ids])->assertOk();
        expect($preview->json('group_rows'))->toBe(2)
            ->and($preview->json('preview_html'))->toContain('100247242MN')->toContain('100245330MN');
    }
});

it('says how many more styles a large booking holds', function () {
    foreach (range(1, 7) as $i) {
        ($this->line)("STYLE-$i", 'Carton Sticker', 'Avery Dennison', '2027-03-24');
    }

    ($this->pending)()->assertSee('Styles: STYLE-1, STYLE-2, STYLE-3, STYLE-4, STYLE-5 +2 more');
});

it('keeps a filter value with no letters or digits an exact match', function () {
    ($this->line)('S1', 'Carton Sticker', '-', '2027-03-24');
    ($this->line)('S2', 'Carton Sticker', 'YKK', '2027-03-24');

    expect(($this->pending)(['vendor' => ['-']])->viewData('pendingRows')->total())->toBe(1);
});

it('shows which PO an unlisted row is on, and releases only the rows that are not on it', function () {
    $this->headers['material_po_number'] = ExcelHeader::create([
        'header_name' => 'Material PO Number', 'header_key' => 'material_po_number', 'field_type' => 'text',
        'owner_role_id' => Role::findByName('supply_chain', 'web')->id, 'position' => 20, 'is_active' => true,
    ]);
    $poNoOf = fn ($row) => (string) ExcelCell::where('row_id', $row->id)->where('header_id', $this->headers['material_po_number']->id)->value('value');

    // Two lines booked together, through the real screen.
    $onPo = ($this->line)('100245330MN', 'Generic Sticker', 'Avery Dennison', '2027-02-26');
    $sibling = ($this->line)('100245330MN', 'Hang Tag', 'Avery Dennison', '2027-02-26');
    $this->actingAs($this->user)->postJson(route('supply_chain.bookings.generate', $onPo), [])->assertOk();
    $poNo = $poNoOf($onPo);
    expect($poNo)->not->toBe('')->and($poNoOf($sibling))->toBe($poNo);

    // Never booked, but carrying that number (a duplicated row), and a number no PO has.
    $copied = ($this->line)('100245330MN', 'Carton Sticker', 'Avery Dennison', '2027-02-26', ['material_po_number' => $poNo]);
    $typed = ($this->line)('100245330MN', 'Poly sticker', 'Avery Dennison', '2027-02-26', ['material_po_number' => 'OLD-1']);
    $ids = collect([$onPo, $sibling, $copied, $typed])->pluck('id')->implode(',');

    $page = ($this->pending)(['row_ids' => $ids]);
    expect($page->viewData('pendingRows')->total())->toBe(0)
        ->and($page->viewData('orderedRows')->pluck('on_po')->all())->toBe([true, true, false, false])
        ->and($page->viewData('orderedRows')->pluck('releasable')->all())->toBe([false, false, true, true]);
    $page->assertSee('Not on this PO')->assertSee('No such PO in the system')->assertSee('Move 2 rows to Pending');

    // Asking for all four frees only the two that are on no PO.
    $this->post(route('supply_chain.bookings.release_rows'), ['rows' => $ids])->assertRedirect()->assertSessionHas('success');
    expect([$poNoOf($onPo), $poNoOf($sibling), $poNoOf($copied), $poNoOf($typed)])->toBe([$poNo, $poNo, '', '']);

    $rows = ($this->pending)(['row_ids' => $ids])->viewData('pendingRows');
    expect($rows->first()->booking_group_items)->toBe(['Carton Sticker', 'Poly sticker']);
});

it('does not release a row of a buyer the user cannot see, or when an old PO did not record its rows', function () {
    $this->headers['material_po_number'] = ExcelHeader::create([
        'header_name' => 'Material PO Number', 'header_key' => 'material_po_number', 'field_type' => 'text',
        'owner_role_id' => Role::findByName('supply_chain', 'web')->id, 'position' => 20, 'is_active' => true,
    ]);
    $primary = ($this->line)('S1', 'Zipper', 'YKK', '2027-02-26', ['material_po_number' => 'PO-1']);
    $other = ($this->line)('S1', 'Slider', 'YKK', '2027-02-26', ['material_po_number' => 'PO-1']);
    App\Models\BookingPo::create([
        'excel_file_id' => $this->file->id, 'excel_row_id' => $primary->id, 'po_no' => 'PO-1', 'status' => 'completed',
        'booking_data' => ['items' => [['item_name' => 'Zipper'], ['item_name' => 'Slider']]],
    ]);

    $ordered = ($this->pending)(['row_ids' => "$primary->id,$other->id"])->viewData('orderedRows');
    expect($ordered->pluck('on_po')->all())->toBe([true, null])->and($ordered->pluck('releasable')->all())->toBe([false, false]);

    $loose = ($this->line)('S2', 'Zipper', 'YKK', '2027-02-26', ['material_po_number' => 'PO-9']);
    $mine = App\Models\Buyer::create(['buyer_name' => 'Mine', 'is_active' => true]);
    $theirs = App\Models\Buyer::create(['buyer_name' => 'Theirs', 'is_active' => true]);
    $this->file->update(['buyer_id' => $theirs->id]);
    $confined = User::factory()->create(['buyer_id' => $mine->id])->assignRole('supply_chain');
    expect($confined->isBuyerConfined())->toBeTrue();

    $this->actingAs($confined)->post(route('supply_chain.bookings.release_rows'), ['rows' => (string) $loose->id])->assertSessionHas('warning');
    expect(ExcelCell::where('row_id', $loose->id)->where('header_id', $this->headers['material_po_number']->id)->value('value'))->toBe('PO-9');
});

it('previews two styles with different ship dates together when both are selected', function () {
    $rows = [
        ($this->line)('100247242MN', 'Carton Sticker', 'Avery Dennison', '2027-03-24')->id,
        ($this->line)('100245330MN', 'Carton Sticker', "Avery Dennison\n", '2027-02-26')->id,
    ];
    $this->actingAs($this->user);

    $html = $this->postJson(route('supply_chain.bookings.batch_preview'), ['rows' => $rows])->assertOk()->json('preview_html');
    expect($html)->toContain('100247242MN')->toContain('100245330MN');
});
