<?php

use App\Models\Buyer;
use App\Models\ExportPo;
use App\Models\ExportPoFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** PO Tracking: earlier tracking data from Excel. All data here is invented. */
beforeEach(function () {
    Carbon::setTestNow('2026-12-22 09:00:00');
    Storage::fake('local');
    $this->user = User::factory()->create(['status' => 1])->assignRole('po_tracking');
    $this->north = Buyer::create(['buyer_name' => 'North Coast', 'is_active' => true]);
    $this->sample = Buyer::create(['buyer_name' => 'Sampleys', 'is_active' => true]);
    $this->actingAs($this->user);
});
afterEach(fn () => Carbon::setTestNow());

const XL_HEAD = ['Buyer', 'SEASON', 'STYLE', 'COLOR', 'PO NUMBER', 'ITEM NUMBER', 'S / 34', 'M / 36', 'TOTAL PO RECEIVED QTY', 'IHOD', 'PREVIOUS IHOD', 'Invoice No.', 'SHIPMODE', 'DESTINATION', 'Type', 'Price', 'Status', null, 'IHOD', 'TOTAL'];

function xlRow(array $over = []): array
{
    return array_values(array_replace([
        'buyer' => 'NC', 'season' => 'S99', 'style' => 'ST-1', 'color' => '001 Black', 'po' => 7700001, 'item' => 10, 's' => 40, 'm' => 60, 'qty' => 100,
        'ihod' => Date::PHPToExcel(new DateTime('2026-06-10')), 'prev' => null, 'invoice' => 'INV-1', 'mode' => 'SCC Sea freight', 'dest' => 'Germany', 'type' => 'BULK', 'price' => 12.5, 'status' => 'Shipped',
        'gap' => null, 'side1' => 'x', 'side2' => 999,
    ], $over));
}

/** A cover sheet, then the table with its headings on row 3 and data from row 4. */
function xlFile(array $rows): UploadedFile
{
    $book = new Spreadsheet();
    $book->getActiveSheet()->setTitle('Cover')->fromArray([['Report'], ['Buyer', 'Total']]);
    $book->createSheet()->setTitle('Orders')->fromArray([['Title'], [], XL_HEAD, ...$rows], null, 'A1', true);
    $path = tempnam(sys_get_temp_dir(), 'xl') . '.xlsx';
    (new Xlsx($book))->setPreCalculateFormulas(false)->save($path);

    return new UploadedFile($path, 'old tracking.xlsx', null, null, true);
}

function readXl($test, array $rows)
{
    $test->post(route('po_tracking.import.upload'), ['file' => xlFile($rows)])->assertSessionHasNoErrors()->assertRedirect(route('po_tracking.import.index'));

    return $test->get(route('po_tracking.import.index'))->assertOk();
}

function saveXl($test, array $buyers, array $extra = [])
{
    $data = json_decode(Storage::disk('local')->get('po-tracking/imports/' . $test->user->id . '.json'), true);

    return $test->post(route('po_tracking.import.save'), $extra + ['batch' => $data['batch'], 'buyer' => $buyers]);
}

it('shows what was read first and adds the POs only when confirmed', function () {
    $page = readXl($this, [
        xlRow(['prev' => Date::PHPToExcel(new DateTime('2026-06-01'))]),
        xlRow(['color' => "402\nNavy", 'dest' => 'UK', 'mode' => 'SSC DHL CURRIER', 's' => '   -  ', 'm' => "\u{a0}", 'qty' => 25, 'invoice' => 'INV-2', 'price' => '- ']),
        xlRow(['buyer' => "SAMPLEY'S", 'po' => 8800001, 'mode' => 'Sea-Air', 'status' => null, 'ihod' => Date::PHPToExcel(new DateTime('2027-02-01'))]),
    ]);
    $page->assertSee('Add 2 POs')->assertViewHas('chosen', ['nc' => $this->north->id, 'sampleys' => $this->sample->id]);
    expect(ExportPo::count())->toBe(0);

    saveXl($this, [$this->north->id, $this->sample->id], ['currency' => ['EUR', 'USD']])->assertRedirect(route('po_tracking.index'))->assertSessionHas('success', '2 POs added from Excel.');

    $po = ExportPo::with('lines', 'logs')->where('po_no', '7700001')->firstOrFail();
    expect($po->only(['buyer_id', 'season', 'currency', 'status', 'created_by']))->toBe(['buyer_id' => $this->north->id, 'season' => 'S99', 'currency' => 'EUR', 'status' => 'shipped', 'created_by' => $this->user->id])
        ->and($po->remarks)->toBe("Invoice no: INV-1, INV-2\nType: BULK\nPrevious IHOD: " . Carbon::parse('2026-06-01')->dmy())
        ->and($po->totalQty())->toBe(125)
        ->and($po->logs->pluck('action')->all())->toBe(['imported']);
    [$a, $b] = $po->lines->all();
    expect($a->sizes)->toBe([['size' => 'S / 34', 'qty' => 40], ['size' => 'M / 36', 'qty' => 60]])
        ->and([$a->style_no, $a->color, $a->item_no, $a->destination, $a->ship_mode, $a->ihod->toDateString(), (float) $a->unit_price])->toBe(['ST-1', '001 Black', '10', 'Germany', 'sea', '2026-06-10', 12.5])
        ->and([$b->color, $b->ship_mode, $b->sizes, $b->qty, $b->unit_price])->toBe(['402 Navy', 'courier', null, 25, null]);
    $other = ExportPo::with('lines')->where('po_no', '8800001')->firstOrFail();
    expect([$other->buyer_id, $other->status, $other->lines[0]->ship_mode])->toBe([$this->sample->id, 'placed', 'sea_air']);

    $this->get(route('po_tracking.show', $po))->assertOk()->assertSee('Added from Excel');
    $this->get(route('po_tracking.index', ['q' => 'inv-2']))->assertOk()->assertSee('7700001')->assertDontSee('8800001');
});

it('never changes a PO that is already entered, and adds nothing twice', function () {
    $old = ExportPo::create(['buyer_id' => $this->north->id, 'po_no' => '7700001', 'season' => 'KEEP']);
    $rows = [xlRow(), xlRow(['po' => 7700002])];

    readXl($this, $rows)->assertSee('Add 1 PO');
    $stale = json_decode(Storage::disk('local')->get('po-tracking/imports/' . $this->user->id . '.json'), true)['batch'];
    saveXl($this, [$this->north->id])->assertSessionHas('success');
    expect(ExportPo::count())->toBe(2)->and($old->fresh()->season)->toBe('KEEP')->and($old->lines()->count())->toBe(0);

    // The button pressed again, and the same file again.
    $this->post(route('po_tracking.import.save'), ['batch' => $stale, 'buyer' => [$this->north->id]])->assertSessionHas('warning');
    readXl($this, $rows);
    saveXl($this, [$this->north->id])->assertSessionHas('warning');
    expect(ExportPo::count())->toBe(2);
});

it('leaves out a whole PO with an unreadable row and says which row', function () {
    $page = readXl($this, [
        xlRow(), xlRow(['qty' => null, 's' => null, 'm' => null]),                 // 4, 5
        xlRow(['po' => 7700002, 'ihod' => '05/06/2026']),                          // 6
        xlRow(['po' => null]),                                                     // 7
        ['SIZE', null, null, null, null, null, 30, 32],                            // 8
        xlRow(['po' => 7700003, 'm' => 70]),                                       // 9
        xlRow(['po' => 7700004, 'status' => 'Placed']),                            // 10
    ]);
    $page->assertSee('Row 5')->assertSee('No quantity.')->assertSee('The whole PO (2 rows) waits.')
        ->assertSee('The IHOD is not a clear date.')->assertSee('No PO number.')->assertSee('Not an order line')
        ->assertSee('The sizes do not add up to the total')->assertSee('has passed. Check the date and the status.');

    saveXl($this, [$this->north->id]);
    expect(ExportPo::orderBy('po_no')->pluck('po_no')->all())->toBe(['7700003', '7700004'])
        ->and(ExportPo::with('lines')->firstWhere('po_no', '7700003')->lines[0]->only(['qty', 'sizes']))->toBe(['qty' => 100, 'sizes' => null]);
});

it('adds only the buyers that were chosen and allowed', function () {
    readXl($this, [xlRow(), xlRow(['buyer' => 'QQQ', 'po' => 9900001])])->assertSee('Choose the buyer, or leave out')->assertViewHas('plan', fn ($plan) => $plan['unmatched'] === 1);
    $this->get(route('po_tracking.import.index', ['buyer' => ['', $this->sample->id]]))->assertViewHas('plan', fn ($plan) => array_column($plan['add'], 'po_no') === ['9900001']);

    $this->user->update(['buyer_scope_mode' => 'specific']);
    $this->user->buyers()->sync([$this->sample->id]);
    $this->user = $this->user->fresh();
    $this->actingAs($this->user);
    saveXl($this, [$this->north->id, $this->sample->id]);
    expect(ExportPo::pluck('po_no')->all())->toBe(['9900001']);
});

it('takes back an upload but keeps the POs worked on since', function () {
    readXl($this, [xlRow(), xlRow(['po' => 7700002]), xlRow(['po' => 7700003])]);
    saveXl($this, [$this->north->id]);
    ExportPo::firstWhere('po_no', '7700002')->logs()->create(['user_id' => $this->user->id, 'action' => 'changed', 'changes' => []]);
    $file = ExportPoFile::create(['buyer_id' => $this->north->id, 'original_name' => 'a.pdf', 'file_path' => 'x', 'sha256' => str_repeat('a', 64)]);
    ExportPo::firstWhere('po_no', '7700003')->files()->attach($file);
    $batch = ExportPo::value('import_batch');

    $other = User::factory()->create(['status' => 1])->assignRole('po_tracking');
    $this->actingAs($other)->delete(route('po_tracking.import.undo', $batch))->assertNotFound();

    $this->actingAs($this->user)->get(route('po_tracking.import.index'))->assertSee('Delete these POs');
    $this->delete(route('po_tracking.import.undo', $batch))->assertSessionHas('success');
    expect(ExportPo::orderBy('po_no')->pluck('po_no')->all())->toBe(['7700002', '7700003']);
});

it('refuses a file without the headings, cancels, and is closed without the right to enter POs', function () {
    $book = new Spreadsheet();
    $book->getActiveSheet()->fromArray([['Name', 'Amount'], ['a', 1]]);
    $path = tempnam(sys_get_temp_dir(), 'xl') . '.xlsx';
    (new Xlsx($book))->save($path);
    $this->post(route('po_tracking.import.upload'), ['file' => new UploadedFile($path, 'x.xlsx', null, null, true)])->assertSessionHasErrors('file');
    $this->post(route('po_tracking.import.upload'), ['file' => UploadedFile::fake()->create('x.pdf', 5)])->assertSessionHasErrors('file');

    readXl($this, [xlRow()]);
    $this->delete(route('po_tracking.import.cancel'))->assertRedirect();
    $this->get(route('po_tracking.import.index'))->assertOk()->assertDontSee('Add 1 PO');
    expect(ExportPo::count())->toBe(0);

    $this->actingAs(User::factory()->create(['status' => 1])->assignRole('management'))->get(route('po_tracking.import.index'))->assertForbidden();
});
