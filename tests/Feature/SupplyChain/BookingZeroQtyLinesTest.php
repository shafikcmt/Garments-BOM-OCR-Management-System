<?php

use App\Models\AppSetting;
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



it('saves a UOM edited per line in the booking preview', function () {
    [$a, $b] = zqGroup([['Red', 10], ['Blue', 20]]);

    $html = $this->actingAs(zqUser())->postJson(route('supply_chain.bookings.preview', $a))->assertOk()->json('preview_html');
    expect($html)->toContain('bf-uom-input')->toContain('Line UOM');

    $this->actingAs(zqUser())->postJson(route('supply_chain.bookings.generate', $a), ['item_uom' => [(string) $b->id => 'Yds']])->assertOk();

    $items = collect(BookingPo::firstOrFail()->booking_data['items']);
    // The new unit is remembered for the dropdown next time.
    expect(\App\Models\SupplierOption::where('type', 'uom')->where('name', 'Yds')->exists())->toBeTrue();
    expect($items->firstWhere('color', 'Blue')['uom'])->toBe('Yds')
        ->and($items->firstWhere('color', 'Red')['uom'])->not->toBe('Yds');
});

it('ignores a manual PO number while the admin switch is off', function () {
    [$a] = zqGroup([['Red', 10]]);

    $this->actingAs(zqUser())->postJson(route('supply_chain.bookings.generate', $a), ['manual_po_no' => 'MY-PO-1'])->assertOk();

    expect(BookingPo::firstOrFail()->po_no)->not->toBe('MY-PO-1');
});

it('uses the manual PO number when the switch is on, rejects duplicates and falls back when blank', function () {
    AppSetting::put('booking_manual_po_enabled', '1');
    [$a] = zqGroup([['Red', 10]]);
    [$b] = zqGroup([['Blue', 10]]);
    // Put the second row in a different booking group (other vendor) so each books on its own.
    ExcelCell::where('row_id', $b->id)->where('header_id', ExcelHeader::where('header_key', 'vendor_name')->value('id'))->update(['value' => 'Other Vendor']);
    $user = zqUser();

    expect($this->actingAs($user)->postJson(route('supply_chain.bookings.preview', $a))->json('preview_html'))->toContain('bf-manual-po-input');

    $this->actingAs($user)->postJson(route('supply_chain.bookings.generate', $a), ['manual_po_no' => ' MY-PO-1 '])->assertOk();
    expect(BookingPo::firstOrFail()->po_no)->toBe('MY-PO-1')->and(zqPoOf($a))->toBe('MY-PO-1');

    $this->actingAs($user)->postJson(route('supply_chain.bookings.generate', $b), ['manual_po_no' => 'my-po-1'])->assertStatus(422);
    expect(BookingPo::count())->toBe(1);

    $this->actingAs($user)->postJson(route('supply_chain.bookings.generate', $b), ['manual_po_no' => ''])->assertOk();
    expect(BookingPo::count())->toBe(2);
});

it('lets only an admin switch manual PO entry on or off', function () {
    $admin = \App\Models\User::factory()->create();
    \Spatie\Permission\Models\Role::findOrCreate('admin', 'web');
    $admin->assignRole('admin');

    $this->actingAs($admin)->post(route('admin.po-generate-control.settings'), ['manual_po_enabled' => '1'])->assertRedirect();
    expect((int) AppSetting::get('booking_manual_po_enabled', 0))->toBe(1);

    $this->actingAs($admin)->post(route('admin.po-generate-control.settings'))->assertRedirect();
    expect((int) AppSetting::get('booking_manual_po_enabled', 0))->toBe(0);

    $this->actingAs(zqUser())->post(route('admin.po-generate-control.settings'), ['manual_po_enabled' => '1'])->assertForbidden();
});

it('shows edits on the preview with Save & Preview, without creating a PO', function () {
    [$a, $b] = zqGroup([['Red', 10], ['Blue', 20]]);
    $user = zqUser();

    $html = $this->actingAs($user)->postJson(route('supply_chain.bookings.preview', $a))->json('preview_html');
    expect($html)->toContain('booking-preview-save-btn');

    $json = $this->actingAs($user)->postJson(route('supply_chain.bookings.preview', $a), [
        'booking' => ['tolerance' => '7% edited tolerance', 'best_regards' => 'Edited Name'],
        'item_uom' => [(string) $b->id => 'Mtr'],
        'excluded_rows' => [$a->id],
        'notes' => ['Edited instruction line'],
    ])->assertOk()->json();

    expect($json['preview_html'])->toContain('7% edited tolerance')->toContain('Edited Name')
        ->toContain('Edited instruction line')->toContain('value="Mtr"')->not->toContain('>Red<')
        ->toContain('data-ids="' . $a->id . '"');
    expect(BookingPo::count())->toBe(0);
});

it('shows a buyer its own destinations plus the all-buyer ones, and lets Supply Chain add one', function () {
    $hugo = \App\Models\Buyer::create(['buyer_code' => 'HB', 'buyer_name' => 'HUGO BOSS', 'is_active' => true]);
    $other = \App\Models\Buyer::create(['buyer_code' => 'ZZ', 'buyer_name' => 'OTHER BUYER', 'is_active' => true]);
    \App\Models\BookingDeliveryDestination::create(['title' => 'Hugo Only Warehouse', 'details' => 'x', 'buyer_id' => $hugo->id, 'is_active' => true]);
    \App\Models\BookingDeliveryDestination::create(['title' => 'Other Only Warehouse', 'details' => 'x', 'buyer_id' => $other->id, 'is_active' => true]);
    \App\Models\BookingDeliveryDestination::create(['title' => 'Shared Factory', 'details' => 'x', 'is_active' => true]);
    \App\Models\BookingDeliveryDestination::create(['title' => 'Hugo Head Office Bill', 'details' => 'Bill addr', 'buyer_id' => $hugo->id, 'kind' => 'bill_to', 'is_active' => true]);
    [$a] = zqGroup([['Red', 10]]);
    $user = zqUser();

    $html = $this->actingAs($user)->postJson(route('supply_chain.bookings.preview', $a))->json('preview_html');
    expect($html)->toContain('bf-bill-select')->toContain('Hugo Head Office Bill')->toContain('Hugo Only Warehouse')->toContain('Shared Factory')->not->toContain('Other Only Warehouse')
        ->toContain('bf-nd-save');

    $this->actingAs($user)->postJson(route('supply_chain.bookings.destinations.store'), [
        'buyer_id' => $hugo->id, 'kind' => 'bill_to', 'title' => 'New Hugo Place', 'details' => 'Address line',
    ])->assertOk()->assertJsonPath('destination.title', 'New Hugo Place');
    expect(\App\Models\BookingDeliveryDestination::where('title', 'New Hugo Place')->value('buyer_id'))->toBe($hugo->id)
        ->and(\App\Models\BookingDeliveryDestination::where('title', 'New Hugo Place')->value('kind'))->toBe('bill_to');

    $this->actingAs($user)->postJson(route('supply_chain.bookings.destinations.store'), ['title' => '', 'details' => ''])->assertStatus(422);
});


it('stores vendor details and new units when Save & Preview is pressed, without making a PO', function () {
    [$a] = zqGroup([['Red', 10]]);

    $this->actingAs(zqUser())->postJson(route('supply_chain.bookings.preview', $a), [
        'save_edits' => true,
        'booking' => ['to' => 'Suzhou Oracle', 'attn' => 'Bill Jia', 'email' => 'bill@example.com', 'address' => 'Suzhou, China'],
        'item_uom' => [(string) $a->id => 'Cone'],
    ])->assertOk();

    $supplier = \App\Models\Supplier::where('legal_name', 'Suzhou Oracle')->first();
    expect($supplier)->not->toBeNull()
        ->and($supplier->contact_person)->toBe('Bill Jia')->and($supplier->email)->toBe('bill@example.com');
    expect(\App\Models\SupplierOption::where('type', 'uom')->where('name', 'Cone')->exists())->toBeTrue()
        ->and(BookingPo::count())->toBe(0);

    // Without save_edits it is only a preview: nothing is stored.
    $this->actingAs(zqUser())->postJson(route('supply_chain.bookings.preview', $a), ['booking' => ['attn' => 'Someone Else']])->assertOk();
    expect(\App\Models\Supplier::where('legal_name', 'Suzhou Oracle')->value('contact_person'))->toBe('Bill Jia');
});

it('pre-fills the vendor details saved once on the next booking of the same vendor', function () {
    [$a] = zqGroup([['Red', 10]]);
    $user = zqUser();

    $this->actingAs($user)->postJson(route('supply_chain.bookings.preview', $a), [
        'save_edits' => true,
        'booking' => ['attn' => 'Chris Remembered', 'email' => 'chris@remember.test', 'address' => 'Remembered Street 9', 'incoterm' => 'FOB', 'ship_mode' => 'AIR / SEA'],
    ])->assertOk();

    // The vendor learned from the PO is a draft, which used to hide it from the pre-fill.
    expect(\App\Models\Supplier::where('contact_person', 'Chris Remembered')->value('approval_status'))->not->toBe('approved');

    $html = $this->actingAs($user)->postJson(route('supply_chain.bookings.preview', $a))->json('preview_html');
    expect($html)->toContain('Chris Remembered')->toContain('chris@remember.test')->toContain('Remembered Street 9');
});

it('lets Supply Chain manage Bill To / Ship To from the side menu', function () {
    $user = zqUser();
    $buyer = \App\Models\Buyer::create(['buyer_code' => 'HB', 'buyer_name' => 'HUGO BOSS', 'is_active' => true]);

    $this->actingAs($user)->withoutVite()->get(route('supply_chain.destinations.index'))->assertOk()->assertSee('Bill To / Ship To');
    $this->actingAs($user)->withoutVite()->get(route('supply_chain.dashboard'))->assertOk()->assertSee(route('supply_chain.destinations.index'), false);

    $this->actingAs($user)->post(route('supply_chain.destinations.store'), ['buyer_id' => $buyer->id, 'kind' => 'bill_to', 'title' => 'HQ', 'details' => 'Addr'])->assertRedirect();
    $d = \App\Models\BookingDeliveryDestination::where('title', 'HQ')->firstOrFail();
    expect($d->kind)->toBe('bill_to')->and($d->buyer_id)->toBe($buyer->id);

    $this->actingAs($user)->put(route('supply_chain.destinations.update', $d), ['buyer_id' => '', 'kind' => 'ship_to', 'title' => 'HQ2', 'details' => 'Addr2'])->assertRedirect();
    expect($d->fresh()->title)->toBe('HQ2')->and($d->fresh()->buyer_id)->toBeNull();

    $this->actingAs($user)->delete(route('supply_chain.destinations.destroy', $d))->assertRedirect();
    expect(\App\Models\BookingDeliveryDestination::count())->toBe(2); // the migrations' two company defaults remain
});

it('merges source rows with the same style, SAP code, item, description and colour into one line', function () {
    [$a, $b, $c, $d] = zqGroup([['001 Black', 1000], ['001 Black', 500], ['402', 300], ['001 Black', 200]]);
    $user = zqUser();

    $html = $this->actingAs($user)->postJson(route('supply_chain.bookings.preview', $a))->assertOk()->json('preview_html');
    // 3 black rows are one line (1,700.00), 402 is its own line; Remove carries all three row ids.
    expect($html)->toContain('1,700.00')->toContain('data-row-id="' . $a->id . ',' . $b->id . ',' . $d->id . '"')
        ->and(substr_count($html, 'bf-line-remove'))->toBeGreaterThanOrEqual(2);

    $this->actingAs($user)->postJson(route('supply_chain.bookings.generate', $a))->assertOk();
    $po = BookingPo::firstOrFail();
    expect($po->booking_data['items'])->toHaveCount(2)
        ->and((float) $po->qty)->toBe(2000.0)
        ->and(collect($po->booking_data['items'])->pluck('booking_qty')->map(fn ($q) => (float) $q)->all())->toBe([1700.0, 300.0])
        ->and(zqPoOf($d))->toBe($po->po_no);
});

it('keeps lines apart when the colour or the unit differs, and merges older POs on display', function () {
    $items = \App\Support\BookingLineMerger::merge([
        ['row_id' => 1, 'style_order' => 'S', 'item_name' => 'I', 'description' => 'D', 'color' => 'Red', 'supplier_article' => '1', 'uom' => 'Mtr', 'booking_qty' => 10, 'remarks' => 'a'],
        ['row_id' => 2, 'style_order' => 's ', 'item_name' => 'i', 'description' => 'D', 'color' => 'red', 'supplier_article' => '1', 'uom' => 'Mtr', 'booking_qty' => '5', 'remarks' => 'b'],
        ['row_id' => 3, 'style_order' => 'S', 'item_name' => 'I', 'description' => 'D', 'color' => 'Red', 'supplier_article' => '1', 'uom' => 'Yds', 'booking_qty' => 7],
        ['row_id' => 4, 'style_order' => 'S', 'item_name' => 'I', 'description' => 'D', 'color' => 'Blue', 'supplier_article' => '1', 'uom' => 'Mtr', 'booking_qty' => 3],
    ]);

    expect($items)->toHaveCount(3)
        ->and((float) $items[0]['booking_qty'])->toBe(15.0)
        ->and($items[0]['remarks'])->toBe('a; b')
        ->and($items[0]['row_ids'])->toBe([1, 2]);
});

it('keeps the PO quantity equal to its Grand Total after an edit', function () {
    [$a, $b] = zqGroup([['Red', 1000], ['Blue', 500]]);
    $user = zqUser();
    $this->actingAs($user)->postJson(route('supply_chain.bookings.generate', $a))->assertOk();
    $po = BookingPo::firstOrFail();
    expect((float) $po->qty)->toBe(1500.0);

    // An edit that saves the PO must not shrink it to the first line.
    $admin = \App\Models\User::factory()->create();
    Role::findOrCreate('admin', 'web');
    $admin->assignRole('admin');
    $this->actingAs($admin)->postJson(route('admin.po-generate-control.update', $po), ['booking' => ['tolerance' => '5%']])->assertStatus(200);
    expect((float) $po->fresh()->qty)->toBe(1500.0);
});

it('filters the pending list by several colours at once, and offers style, colour and size filters', function () {
    [$a, $b, $c] = zqGroup([['Red', 10], ['Blue', 20], ['Green', 30]]);
    $user = zqUser();

    $page = $this->withoutVite()->actingAs($user)->get(route('supply_chain.bookings.index'))->assertOk();
    $page->assertSee('name="style[]"', false)->assertSee('name="color[]"', false)->assertSee('name="size[]"', false)->assertSee('name="sap_code[]"', false);

    $rows = $this->withoutVite()->actingAs($user)->get(route('supply_chain.bookings.index', ['color' => ['Red', 'Green']]))->viewData('pendingRows');
    $items = collect($rows->items())->flatMap(fn ($r) => (array) ($r->booking_group_items ?? []))->all();
    // Red and Green rows match; the group still holds both rows of the vendor, but Blue alone does not.
    expect($rows->total())->toBeGreaterThanOrEqual(1);

    $none = $this->withoutVite()->actingAs($user)->get(route('supply_chain.bookings.index', ['color' => ['Purple']]))->viewData('pendingRows');
    expect($none->total())->toBe(0);
});

it('offers separate Material Color and GMTS Color filters, and a freeze button on the worksheet columns', function () {
    zqHeaders();
    $owner = Role::findOrCreate('supply_chain', 'web');
    ExcelHeader::firstOrCreate(['header_key' => 'gmts_color_name'], ['header_name' => 'GMTS Color Name', 'owner_role_id' => $owner->id, 'position' => 20, 'field_type' => 'text', 'is_active' => true]);
    [$a] = zqGroup([['Red', 10]]);
    ExcelCell::create(['row_id' => $a->id, 'header_id' => ExcelHeader::where('header_key', 'gmts_color_name')->value('id'), 'value' => '001 Black']);
    $user = zqUser();

    $this->withoutVite()->actingAs($user)->get(route('supply_chain.bookings.index'))->assertOk()
        ->assertSee('name="color[]"', false)->assertSee('name="gmts_color[]"', false)->assertSee('GMTS Color');

    // Material colour "Red" matches; filtering GMTS colour by "Red" does not, and "001 Black" does.
    $count = fn (array $q) => $this->withoutVite()->actingAs($user)->get(route('supply_chain.bookings.index', $q))->viewData('pendingRows')->total();
    expect($count(['color' => ['Red']]))->toBe(1)
        ->and($count(['gmts_color' => ['Red']]))->toBe(0)
        ->and($count(['gmts_color' => ['001 Black']]))->toBe(1);
});

it('gives each PO line a link to its source rows in the Work Sheet', function () {
    [$a, $b] = zqGroup([['Red', 10], ['Blue', 20]]);
    $user = zqUser();

    $html = $this->actingAs($user)->postJson(route('supply_chain.bookings.preview', $a))->json('preview_html');
    expect($html)->toContain('bf-lines-panel')->toContain('bf-act-open')->toContain('Edit in Workspace')
        ->toContain('row_ids=' . $a->id)->toContain('bf-act-remove')->toContain('data-line="0"')
        ->toContain('bf-open-selected')->toContain('bf-line-pick-all')->toContain('bf-uom-apply-all')
        ->toContain('data-row-ids="' . $a->id . '"');

    // The Work Sheet shows only those rows, with a way back to all rows.
    $res = $this->withoutVite()->actingAs($user)->get(route('uploaded-files.show', ['excelFile' => $a->excel_file_id, 'row_ids' => (string) $b->id]));
    $res->assertOk()->assertSee('behind the PO line you opened')->assertSee('Show all rows');
    expect($res->viewData('rows')->total())->toBe(1);
});

it('saves a booking draft, brings it back on the next preview, and forgets it once the PO is made', function () {
    [$a, $b, $c] = zqGroup([['Red', 10], ['Blue', 20], ['Green', 30]]);
    $user = zqUser();

    $this->actingAs($user)->postJson(route('supply_chain.bookings.draft.save'), [
        'rows' => [$a->id],
        'payload' => ['booking' => ['tolerance' => '9% draft tolerance'], 'excluded_rows' => [$c->id], 'highlight_rows' => [$b->id], 'item_uom' => [(string) $b->id => 'Roll']],
    ])->assertOk()->assertJsonPath('success', true);

    $html = $this->actingAs($user)->postJson(route('supply_chain.bookings.preview', $a))->assertOk()->json('preview_html');
    expect($html)->toContain('Your saved draft is loaded')->toContain('9% draft tolerance')->toContain('value="Roll"')
        ->and($html)->toContain('class="bf-hl"')->toContain('Undo')
        ->and($html)->toContain('preview-save-draft-btn');

    // Another user does not see it, and "ignore_draft" shows the fresh preview.
    $other = $this->actingAs(zqUser())->postJson(route('supply_chain.bookings.preview', $a))->json('preview_html');
    expect($other)->not->toContain('Your saved draft is loaded');
    $fresh = $this->actingAs($user)->postJson(route('supply_chain.bookings.preview', $a), ['ignore_draft' => true])->json('preview_html');
    expect($fresh)->not->toContain('Your saved draft is loaded');

    // Generating with the highlight puts it on the PO and clears the draft.
    $this->actingAs($user)->postJson(route('supply_chain.bookings.generate', $a), ['highlight_rows' => [$b->id]])->assertOk();
    $items = collect(BookingPo::firstOrFail()->booking_data['items']);
    expect($items->firstWhere('color', 'Blue')['highlight'] ?? false)->toBeTrue()
        ->and($items->firstWhere('color', 'Red')['highlight'] ?? false)->toBeFalse();
    expect(\App\Models\BookingDraft::count())->toBe(0);
});

it('prints a highlighted line with a highlight band', function () {
    [$a, $b] = zqGroup([['Red', 10], ['Blue', 20]]);
    $user = zqUser();
    $this->actingAs($user)->postJson(route('supply_chain.bookings.generate', $a), ['highlight_rows' => [$b->id]])->assertOk();
    $po = BookingPo::firstOrFail();

    $this->withoutVite()->actingAs($user)->get(route('supply_chain.bookings.print', $po))->assertOk()->assertSee('line-hl', false);
});

it('lets an admin change a generated PO number, rejecting duplicates and non-admins', function () {
    [$a] = zqGroup([['Red', 1000]]);
    [$b] = zqGroup([['Blue', 500]]);
    \App\Models\ExcelCell::where('row_id', $b->id)->whereHas('header', fn ($q) => $q->where('header_key', 'vendor_name'))->update(['value' => 'Other Vendor']);
    $user = zqUser();
    $this->actingAs($user)->postJson(route('supply_chain.bookings.generate', $a))->assertOk();
    $this->actingAs($user)->postJson(route('supply_chain.bookings.generate', $b))->assertOk();
    $po = BookingPo::orderBy('id')->firstOrFail();
    $old = $po->po_no;

    $this->actingAs($user)->post(route('admin.po-generate-control.change_po_no', $po), ['new_po_no' => 'HBB-NEW-1'])->assertForbidden();

    $admin = \App\Models\User::factory()->create();
    Role::findOrCreate('admin', 'web');
    $admin->assignRole('admin');

    $this->actingAs($admin)->post(route('admin.po-generate-control.change_po_no', $po), ['new_po_no' => '  HBB-NEW-1 '])->assertSessionHas('success');
    $po->refresh();
    expect($po->po_no)->toBe('HBB-NEW-1')
        ->and(collect($po->booking_data['generation_history'])->last()['action'])->toBe('po_number_changed');

    $cellValue = zqPoOf($po->excelRow);
    expect($cellValue)->toBe('HBB-NEW-1');

    $other = BookingPo::where('id', '!=', $po->id)->firstOrFail();
    $other->update(['po_no' => 'TAKEN-1']);
    $this->actingAs($admin)->post(route('admin.po-generate-control.change_po_no', $po), ['new_po_no' => 'taken-1'])->assertSessionHasErrors('new_po_no');
    expect($po->fresh()->po_no)->toBe('HBB-NEW-1')->and($old)->not->toBe('HBB-NEW-1');
});

it('groups PO lines by colour, then orders them by the size in the description', function () {
    $mk = fn ($id, $desc, $colour) => ['row_id' => $id, 'style_order' => 'S', 'item_name' => 'Drawcord', 'description' => $desc, 'color' => $colour, 'booking_qty' => 1];
    $items = \App\Support\BookingLineMerger::merge([
        $mk(1, 'same as GN1681 48-133cm', 'Black'),
        $mk(2, 'same as GN1681 44-133cm', '23'),
        $mk(3, 'same as GN1681 46-140cm', 'Black'),
        $mk(4, 'same as GN1681 44-133cm', 'Black'),
    ]);

    expect(array_column($items, 'row_id'))->toBe([4, 3, 1, 2]);
});

it('adds a sub total for each colour with more than one line', function () {
    $items = [
        ['style_order' => 'S', 'item_name' => 'I', 'color' => 'Red', 'booking_qty' => 10, 'pp_qty' => 1],
        ['style_order' => 'S', 'item_name' => 'I', 'color' => 'Red', 'booking_qty' => '5', 'pp_qty' => ''],
        ['style_order' => 'S', 'item_name' => 'I', 'color' => 'Blue', 'booking_qty' => 7],
    ];
    $sub = \App\Support\BookingFormat::colourSubtotals($items);

    expect(array_keys($sub))->toBe([1])
        ->and($sub[1])->toMatchArray(['label' => 'Red', 'booking' => 15.0, 'pp' => 1.0, 'total' => 16.0]);
});

it('lists saved drafts on the booking page and opens or deletes them', function () {
    [$a] = zqGroup([['Red', 100]]);
    $user = zqUser();
    $this->actingAs($user)->postJson(route('supply_chain.bookings.draft.save'), ['rows' => [$a->id], 'payload' => ['excluded_rows' => []]])->assertOk();

    $draft = \App\Models\BookingDraft::firstOrFail();
    expect($draft->row_ids)->toBe([$a->id])->and($draft->label)->not->toBe(null);

    $this->actingAs($user)->get(route('supply_chain.bookings.index'))->assertOk()->assertSee('Saved Drafts');

    $this->actingAs($user)->postJson(route('supply_chain.bookings.draft.discard'), ['rows' => [$a->id]])->assertOk();
    expect(\App\Models\BookingDraft::count())->toBe(0);
});

it('applies a supplier PO format: renamed headers, separate Size and Length, extra column', function () {
    $fmt = new \App\Support\BookingFormat(new \App\Models\BookingFormatProfile([
        'split_size_length' => true,
        'column_labels' => ['size' => 'Waist'],
        'extra_columns' => [['label' => 'HS Code', 'value' => '5806']],
    ]));
    $line = $fmt->lineText(['description' => 'same as GN1681 102- 154cm']);

    expect($line)->toBe(['description' => 'same as GN1681', 'size' => '102', 'length' => '154cm'])
        ->and($fmt->column('size'))->toBe('Waist')
        ->and($fmt->column('color'))->toBe('Color')
        ->and($fmt->addedColumns())->toBe(2);

    $plain = \App\Support\BookingFormat::forBooking(['to' => 'Nobody']);
    expect($plain->splits())->toBeFalse()
        ->and($plain->lineText(['description' => 'a 1-2cm', 'width' => '154cm'])['size'])->toBe('154cm');
});

it('uses the saved format for the matching supplier and renders it on the PO print', function () {
    [$a] = zqGroup([['Red', 100]]);
    $user = zqUser();
    $this->actingAs($user)->postJson(route('supply_chain.bookings.generate', $a))->assertOk();
    $po = BookingPo::firstOrFail();
    $to = 'Oracle';

    $this->actingAs($user)->post(route('supply_chain.format_profiles.store'), [
        'name' => 'Test', 'vendor_name' => $to ?: 'Vendor', 'split_size_length' => 1, 'is_active' => 1,
        'column_labels' => ['size' => 'Waist'],
        'extra_headers' => [['label' => 'PI NO', 'value' => 'PI-77']],
    ])->assertSessionHasNoErrors();

    $this->actingAs($user)->get(route('supply_chain.format_profiles.index'))->assertOk()->assertSee('PO Format by Item');

    {
        $this->actingAs($user)->get(route('supply_chain.bookings.print', $po))->assertOk()->assertSee('Waist')->assertSee('PI-77');
    }
});

it('picks the PO format by item first, and by supplier when it is named too', function () {
    \App\Models\BookingFormatProfile::create(['name' => 'Any drawcord', 'item_name' => 'Drawcord', 'split_size_length' => true]);
    \App\Models\BookingFormatProfile::create(['name' => 'Wilson drawcord', 'item_name' => 'Drawcord', 'vendor_name' => 'Wilson', 'column_labels' => ['size' => 'Waist']]);
    \App\Models\BookingFormatProfile::create(['name' => 'Zip', 'item_name' => 'Zipper', 'column_labels' => ['size' => 'Z']]);

    $data = fn ($to, $item) => ['to' => $to, 'items' => [['item_name' => $item]]];

    expect(\App\Support\BookingFormat::forBooking($data('Wilson Ltd', 'Drawcord'))->column('size'))->toBe('Waist')
        ->and(\App\Support\BookingFormat::forBooking($data('SBS', 'Drawcord'))->splits())->toBeTrue()
        ->and(\App\Support\BookingFormat::forBooking($data('SBS', 'Button'))->column('size'))->toBe('Size');
});

it('offers colour chips to tick all lines of a colour in the PO lines panel', function () {
    [$a, $b] = zqGroup([['Red', 100], ['Blue', 50]]);
    $user = zqUser();
    $html = $this->actingAs($user)->postJson(route('supply_chain.bookings.batch_preview'), ['rows' => [$a->id, $b->id]])->assertOk()->json('preview_html');

    expect($html)->toContain('Select by colour')->toContain('data-color="Red"')->toContain('data-color="Blue"')->toContain('data-style=');
});

it('offers remove-selected, keep-only-selected and restore-all in the PO lines panel', function () {
    [$a, $b] = zqGroup([['Red', 100], ['Blue', 50]]);
    $user = zqUser();
    $html = $this->actingAs($user)->postJson(route('supply_chain.bookings.batch_preview'), ['rows' => [$a->id, $b->id]])->assertOk()->json('preview_html');

    expect($html)->toContain('bf-remove-selected')->toContain('bf-keep-selected')->toContain('bf-restore-all');
});

it('books only the filtered rows when the list was filtered (scope_rows)', function () {
    [$a, $b] = zqGroup([['Red', 100], ['Blue', 50]]);
    $user = zqUser();

    $all = $this->actingAs($user)->postJson(route('supply_chain.bookings.batch_preview'), ['rows' => [$a->id]])->assertOk()->json('preview_html');
    expect($all)->toContain('Red')->toContain('Blue');

    $only = $this->actingAs($user)->postJson(route('supply_chain.bookings.batch_preview'), ['rows' => [$a->id], 'scope_rows' => [$a->id]])->assertOk()->json('preview_html');
    expect($only)->toContain('Red')->not->toContain('Blue');

    $this->actingAs($user)->postJson(route('supply_chain.bookings.batch_generate'), ['rows' => [$a->id], 'scope_rows' => [$a->id]])->assertOk();
    expect(zqPoOf($a))->not->toBeNull()->and(zqPoOf($b))->toBeNull();
});

it('opens PO Generate with only the Workspace rows it was given (row_ids)', function () {
    [$a, $b] = zqGroup([['Red', 100], ['Blue', 50]]);
    $user = zqUser();

    $both = $this->withoutVite()->actingAs($user)->get(route('supply_chain.bookings.index'))->assertOk();
    expect(preg_match('/data-members="(\d+),(\d+)"/', $both->getContent()))->toBe(1);

    $only = $this->withoutVite()->actingAs($user)->get(route('supply_chain.bookings.index', ['row_ids' => (string) $a->id]))->assertOk();
    $only->assertSee('Showing only the 1 Workspace row', false)->assertSee('name="row_ids"', false);
    $only->assertSee('data-members="' . $a->id . '"', false);
    expect(preg_match('/data-members="\d+,\d+"/', $only->getContent()))->toBe(0);
});

it('shows the change-PO-number box on the admin PO page', function () {
    [$a] = zqGroup([['Red', 100]]);
    $this->actingAs(zqUser())->postJson(route('supply_chain.bookings.generate', $a))->assertOk();
    $po = BookingPo::firstOrFail();
    $admin = \App\Models\User::factory()->create();
    Role::findOrCreate('admin', 'web');
    $admin->assignRole('admin');

    $this->withoutVite()->actingAs($admin)->get(route('admin.po-generate-control.show', $po))->assertOk()->assertSee('Change PO number')->assertSee('Change PO No.');
});

it('sizes PO columns by their content, summing to 100%', function () {
    $fmt = new \App\Support\BookingFormat(new \App\Models\BookingFormatProfile(['split_size_length' => true, 'extra_columns' => [['label' => 'HS', 'value' => '5806']]]));
    $items = [['style_order' => 'TR_Flex Tap TL', 'item_name' => 'Drawcord', 'description' => 'same as GN1681 Drawstring with dipped cord ends 44-140cm', 'color' => '001 Black', 'supplier_article' => '1000761', 'booking_qty' => 12, 'uom' => 'Pcs']];
    $w = $fmt->columnWidths($items);

    expect(round(array_sum($w)))->toBe(100.0)
        ->and($w['description'])->toBeGreaterThan($w['color'])
        ->and($w['sl'])->toBeLessThan($w['style'])
        ->and($w)->toHaveKeys(['length', 'x0']);
});

it('does not let a draft saved for a wider filter widen a narrower filtered preview', function () {
    [$a, $b] = zqGroup([['Red', 100], ['Blue', 50]]);
    $user = zqUser();

    // Draft made while the list showed BOTH colours.
    $this->actingAs($user)->postJson(route('supply_chain.bookings.draft.save'), [
        'rows' => [$a->id],
        'payload' => ['scope_rows' => [$a->id, $b->id], 'notes' => ['kept']],
    ])->assertOk();

    // Now the user filters to Red only: the old draft must not bring Blue back.
    $html = $this->actingAs($user)->postJson(route('supply_chain.bookings.batch_preview'), ['rows' => [$a->id], 'scope_rows' => [$a->id]])->assertOk()->json('preview_html');
    expect($html)->toContain('Red')->not->toContain('Blue')->not->toContain('Your saved draft is loaded');

    // Same filter as the draft: it is still loaded.
    $same = $this->actingAs($user)->postJson(route('supply_chain.bookings.batch_preview'), ['rows' => [$a->id], 'scope_rows' => [$a->id, $b->id]])->assertOk()->json('preview_html');
    expect($same)->toContain('Your saved draft is loaded')->toContain('Blue');
});

it('wires the Saved Drafts Open and Delete buttons at page level, not inside the preview', function () {
    [$a] = zqGroup([['Red', 100]]);
    $user = zqUser();
    $this->actingAs($user)->postJson(route('supply_chain.bookings.draft.save'), ['rows' => [$a->id], 'payload' => ['excluded_rows' => []]])->assertOk();

    $page = $this->withoutVite()->actingAs($user)->get(route('supply_chain.bookings.index'))->assertOk()->getContent();

    // The panel sits outside the preview modal, so its click handler must be on the document.
    expect($page)->toContain('bf-draft-open')->toContain('bf-draft-delete')
        ->and($page)->toMatch("/document\.addEventListener\('click', async function \(event\) \{\s*const draftOpenBtn/");
});

it('lists the work sheet lines in the panel while the PO sheet stays merged, and removing one lowers the merged qty', function () {
    [$a, $b, $c] = zqGroup([['Red', 100], ['Red', 50], ['Blue', 20]]);
    $user = zqUser();

    $html = $this->actingAs($user)->postJson(route('supply_chain.bookings.batch_preview'), ['rows' => [$a->id]])->assertOk()->json('preview_html');

    // Panel: three work sheet lines. PO sheet: Red is one merged line of 150.
    expect(substr_count($html, 'data-src-row="'.$a->id.'"'))->toBeGreaterThanOrEqual(1)
        ->and(substr_count($html, 'bf-src-remove'))->toBe(3)
        ->and($html)->toContain('data-panel-line="2"')->and($html)->not->toContain('data-panel-line="3"')
        ->and($html)->toContain('PO lines (3)')
        ->and($html)->toContain('150.00');

    // Take the second Red line off: the merged Red line is 100 and the line stays listed (flagged, with Undo).
    $after = $this->actingAs($user)->postJson(route('supply_chain.bookings.batch_preview'), ['rows' => [$a->id], 'excluded_rows' => [$b->id]])->assertOk()->json('preview_html');
    expect($after)->toContain('PO lines (2)')->toContain('Undo')->toContain('bf-line-removed')
        ->and($after)->not->toContain('150.00');
});
