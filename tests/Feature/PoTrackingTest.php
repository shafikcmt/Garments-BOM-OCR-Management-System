<?php

use App\Models\Buyer;
use App\Models\ExportPo;
use App\Models\ExportPoFile;
use App\Models\User;
use App\Services\PdfText;
use App\Services\PoPdf\PoPdfReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

/** PO Tracking: PDF upload, PO entry, search, revision history, access. */
beforeEach(function () {
    Carbon::setTestNow('2026-12-22 09:00:00');
    Storage::fake('local');
    // The text of a PDF is whatever its test content says after the header.
    $this->mock(PdfText::class, function ($mock) {
        $mock->shouldReceive('available')->andReturn(true);
        foreach (['read', 'layout'] as $method) {
            $mock->shouldReceive($method)->andReturnUsing(fn ($path) => substr((string) file_get_contents($path), 9) ?: null);
        }
    });
    $this->user = User::factory()->create(['status' => 1])->assignRole('po_tracking');
    $this->hb = Buyer::create(['buyer_name' => 'Sample Buyer A', 'is_active' => true]);
    $this->macys = Buyer::create(['buyer_name' => 'Sample Buyer B', 'is_active' => true]);
});
afterEach(fn () => Carbon::setTestNow());

function poPdf(string $name, string $text): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n" . $text);
}

function upload($test, UploadedFile $pdf, ?Buyer $buyer = null): ?ExportPoFile
{
    $test->actingAs($test->user)->post(route('po_tracking.files.store'), ['buyer_id' => ($buyer ?? $test->hb)->id, 'files' => [$pdf]])->assertSessionHasNoErrors();

    return ExportPoFile::latest('id')->first();
}

function poInput(array $extra = []): array
{
    return $extra + [
        'po_no' => '4500001234', 'season' => 'S99XX', 'po_date' => '2026-07-06', 'currency' => 'usd', 'status' => 'placed', 'stated_qty' => 116 + 100,
        'sizes' => ['48', '52'],
        'lines' => [
            ['item_no' => '00030', 'style_no' => '90001111', 'style_name' => 'T_Sample', 'color' => '101 Dark Blue', 'destination' => 'UK', 'ship_mode' => 'sea', 'ihod' => '2026-11-03', 'unit_price' => '12.50', 'size_qty' => ['50', '66'], 'qty' => ''],
            ['item_no' => '00010', 'style_no' => '90001111', 'style_name' => 'T_Sample', 'color' => '001 Black', 'destination' => 'Hong Kong', 'ship_mode' => 'sea', 'ihod' => '2026-11-03', 'unit_price' => '12.50', 'qty' => '100'],
            ['item_no' => '', 'style_no' => '', 'size_qty' => ['', '']],
        ],
    ];
}

it('keeps an uploaded PDF once, privately, and lists it as to enter', function () {
    $file = upload($this, poPdf('Purchase order 4500001234.pdf', 'PO-No. 4500001234'));
    expect($file->text)->toContain('4500001234');
    Storage::disk('local')->assertExists($file->file_path);

    $this->post(route('po_tracking.files.store'), ['buyer_id' => $this->hb->id, 'files' => [poPdf('copy.pdf', 'PO-No. 4500001234')]])->assertSessionHas('warning');
    $this->postJson(route('po_tracking.files.store'), ['buyer_id' => $this->hb->id, 'files' => [poPdf('copy.pdf', 'PO-No. 4500001234')]])->assertExactJson(['added' => 0, 'already' => 1, 'matches' => 0]);
    expect(ExportPoFile::count())->toBe(1);

    $this->get(route('po_tracking.files.index'))->assertOk()->assertSee('Purchase order 4500001234.pdf')->assertSee('To enter');
    $this->post(route('po_tracking.files.store'), ['buyer_id' => $this->hb->id, 'files' => [UploadedFile::fake()->create('a.xlsx', 5)]])->assertSessionHasErrors('files.0');
});

it('saves a PO beside its PDF with sizes, totals and value', function () {
    $file = upload($this, poPdf('hb.pdf', "cover\fPO 4500001234"));
    $this->get(route('po_tracking.create', ['file' => $file->id]))->assertOk()->assertSee('hb.pdf');

    $this->post(route('po_tracking.store'), poInput(['file_id' => $file->id]))->assertSessionHasNoErrors();
    $po = ExportPo::with('lines', 'files')->firstOrFail();

    expect($po->buyer_id)->toBe($this->hb->id)->and($po->currency)->toBe('USD')->and($po->lines)->toHaveCount(2)
        ->and($po->totalQty())->toBe(216)->and($po->totalValue())->toBe(2700.0)
        ->and($po->lines[0]->sizeQty('52'))->toBe(66)->and($po->sizeNames())->toBe(['48', '52'])
        ->and($po->files->first()->id)->toBe($file->id)->and($po->isLate())->toBeTrue();

    $this->get(route('po_tracking.show', $po))->assertOk()->assertSee('T_Sample')->assertSee('2,700.00')->assertSee('03-NOV-2026');
    $this->get(route('po_tracking.edit', $po))->assertOk()->assertSee('4500001234')->assertSee('#page=2', false);
    $this->get(route('po_tracking.files.open', ['file' => $file, 'find' => '4500001234']))->assertRedirect(route('po_tracking.files.open', $file) . '#page=2');
    $this->get(route('po_tracking.files.open', $file))->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

it('refuses totals that do not match, an IHOD before the PO date, and the same PO twice', function () {
    $this->actingAs($this->user);
    $save = fn (array $extra) => $this->post(route('po_tracking.store'), poInput($extra + ['buyer_id' => $this->hb->id]));

    $save(['stated_qty' => 999])->assertSessionHasErrors('stated_qty');
    $lines = poInput()['lines'];
    $lines[0]['ihod'] = '2026-02-23';   // a wrong-year slip
    $save(['lines' => $lines])->assertSessionHasErrors('lines.0.ihod');
    $lines = poInput()['lines'];
    $lines[0]['qty'] = '115';
    $save(['lines' => $lines])->assertSessionHasErrors('lines.0.qty');
    $save(['sizes' => ['48', '']])->assertSessionHasErrors('sizes');
    $save(['sizes' => ['48', '48']])->assertSessionHasErrors('sizes');
    $save(['lines' => []])->assertSessionHasErrors('lines');
    $save(['status' => 'cancelled'])->assertSessionHasErrors('status');
    expect(ExportPo::count())->toBe(0);

    $save([])->assertSessionHasNoErrors();
    $save(['po_no' => ' 45000 01234 '])->assertSessionHasErrors('po_no');
    // Another buyer may use the same number.
    $this->post(route('po_tracking.store'), poInput(['buyer_id' => $this->macys->id]))->assertSessionHasNoErrors();
    expect(ExportPo::count())->toBe(2);
});

it('shows a failed entry again with what was typed', function () {
    $this->actingAs($this->user)->from(route('po_tracking.create'))->followingRedirects()
        ->post(route('po_tracking.store'), poInput(['buyer_id' => $this->hb->id, 'stated_qty' => 5]))
        ->assertOk()->assertSee('The lines add up to 216')->assertSee('101 Dark Blue');
});

it('links a revised PDF to the PO and records old and new values', function () {
    $first = upload($this, poPdf('v1.pdf', 'PO 4500001234'));
    $this->post(route('po_tracking.store'), poInput(['file_id' => $first->id]));
    $po = ExportPo::firstOrFail();

    $second = upload($this, poPdf('v2.pdf', 'PO 4500001234 revised'));
    $this->get(route('po_tracking.create', ['file' => $second->id]))->assertSee('already entered');
    $this->post(route('po_tracking.files.link', $second), ['link_po_no' => 'nope'])->assertSessionHasErrors('link_po_no');
    $this->post(route('po_tracking.files.link', $second), ['link_po_no' => '4500001234'])->assertRedirect(route('po_tracking.edit', ['po' => $po, 'file' => $second->id]));

    $input = poInput(['reason' => 'Buyer email']);
    $input['lines'][0]['ihod'] = '2026-11-17';
    $this->put(route('po_tracking.update', $po), $input)->assertSessionHasNoErrors();

    $log = $po->logs()->first();
    expect($po->files()->count())->toBe(2)->and($log->reason)->toBe('Buyer email')
        ->and($log->changes)->toBe([['field' => '00030 / 90001111 / 101 Dark Blue / UK: IHOD', 'old' => '03-NOV-2026', 'new' => '17-NOV-2026']]);
    $this->get(route('po_tracking.show', $po))->assertSee('Buyer email')->assertSee('17-NOV-2026');

    // Saving with nothing changed adds no history.
    $count = $po->logs()->count();
    $this->put(route('po_tracking.update', $po), $input);
    expect($po->logs()->count())->toBe($count);
});

it('enters several POs from one PDF, starting from the last one', function () {
    $file = upload($this, poPdf('multi.pdf', '7770271 7770273'), $this->macys);
    $response = $this->post(route('po_tracking.store'), poInput(['file_id' => $file->id, 'po_no' => '7770271', 'contract_no' => '777027', 'next' => 'another']));
    $response->assertRedirect(route('po_tracking.create', ['file' => $file->id, 'like' => ExportPo::first()->id]));
    $this->get($response->headers->get('Location'))->assertOk()->assertSee('777027');
    $this->post(route('po_tracking.store'), poInput(['file_id' => $file->id, 'po_no' => '7770273']))->assertSessionHasNoErrors();
    expect($file->pos()->count())->toBe(2);
});

it('finds a PO by its details or its PDF text, and PDFs not entered yet', function () {
    $file = upload($this, poPdf('a.pdf', 'Sampletown warehouse'));
    $this->post(route('po_tracking.store'), poInput(['file_id' => $file->id]));
    upload($this, poPdf('waiting.pdf', 'Purchase Order 6600730'), $this->macys);

    foreach (['45000', '90001111', 't_sample', 'dark blue', 'hong', 'sampletown', 'S99'] as $term) {
        $this->get(route('po_tracking.index', ['q' => $term]))->assertOk()->assertSee('4500001234');
    }
    $this->get(route('po_tracking.index', ['q' => '6600730']))->assertSee('waiting.pdf')->assertDontSee('4500001234');
    $this->get(route('po_tracking.index', ['ihod' => '2026-11']))->assertSee('4500001234');
    $this->get(route('po_tracking.index', ['ihod' => '2026-12']))->assertDontSee('4500001234');
    $this->get(route('po_tracking.index', ['status' => 'late']))->assertSee('4500001234');
    $this->get(route('po_tracking.index', ['status' => 'shipped']))->assertDontSee('4500001234');
    $this->get(route('po_tracking.files.index', ['q' => '6600730']))->assertSee('waiting.pdf');
    $this->get(route('po_tracking.export', ['q' => '45000']))->assertOk();
});

it('confines a user to their buyers', function () {
    $file = upload($this, poPdf('hb.pdf', 'PO 4500001234'));
    $this->post(route('po_tracking.store'), poInput(['file_id' => $file->id]));
    $po = ExportPo::firstOrFail();

    $other = User::factory()->create(['status' => 1, 'buyer_scope_mode' => 'specific'])->assignRole('po_tracking');
    $other->buyers()->attach($this->macys->id);
    $this->flushSession();
    $this->actingAs($other)->get(route('po_tracking.index'))->assertOk()->assertDontSee('4500001234');
    $this->get(route('po_tracking.index', ['q' => 'hb.pdf']))->assertDontSee('Open PDF');
    foreach ([route('po_tracking.show', $po), route('po_tracking.edit', $po), route('po_tracking.files.open', $file), route('po_tracking.create', ['file' => $file->id])] as $url) {
        $this->get($url)->assertForbidden();
    }
    $this->post(route('po_tracking.files.store'), ['buyer_id' => $this->hb->id, 'files' => [poPdf('x.pdf', 'x')]])->assertForbidden();
    $this->post(route('po_tracking.store'), poInput(['buyer_id' => $this->hb->id]))->assertForbidden();
    $this->put(route('po_tracking.update', $po), poInput())->assertForbidden();
});

it('gives the PO Tracking role this module and no other department screen', function () {
    expect(DB::table('department_roles')->where('role_name', 'po_tracking')->value('department_key'))->toBe('supply_chain');
    $this->actingAs($this->user)->get('/dashboard')->assertRedirect(route('po_tracking.index'));
    $this->get(route('po_tracking.index'))->assertSee('PO PDFs')->assertDontSee('Payment Request')->assertDontSee('My Bookings');
    foreach (['supply_chain.dashboard', 'supply_chain.workspace', 'supply_chain.bookings.index', 'supply_chain.payment_requests.index', 'commercial.shipments.index', 'store.dashboard', 'admin.users.index', 'merchant.dashboard'] as $name) {
        $this->get(route($name))->assertForbidden();
    }
    $this->actingAs(User::factory()->create())->get(route('po_tracking.index'))->assertForbidden();
});

it('lets management look but not enter, and only a delete right remove', function () {
    $file = upload($this, poPdf('hb.pdf', 'PO 4500001234'));
    $this->post(route('po_tracking.store'), poInput(['file_id' => $file->id]));
    $po = ExportPo::firstOrFail();
    $this->delete(route('po_tracking.destroy', $po))->assertForbidden();

    $boss = User::factory()->create(['status' => 1])->assignRole(Role::findOrCreate('management', 'web'));
    $boss->givePermissionTo(['po_tracking.view', 'po_tracking.export']);
    $this->actingAs($boss)->get(route('po_tracking.show', $po))->assertOk()->assertDontSee('Edit</a>', false);
    $this->get(route('po_tracking.edit', $po))->assertForbidden();

    $this->user->givePermissionTo('po_tracking.delete');
    $this->actingAs($this->user->fresh())->delete(route('po_tracking.files.destroy', $file))->assertSessionHas('error');
    $this->delete(route('po_tracking.destroy', $po))->assertRedirect(route('po_tracking.index'));
    $this->delete(route('po_tracking.files.destroy', $file))->assertSessionHas('success');
    Storage::disk('local')->assertMissing($file->file_path);
});

it('keeps a PO Tracking user out of the BOM / OCR system, even by address', function () {
    $file = \App\Models\ExcelFile::query()->forceCreate(['file_name' => 'bom.xlsx', 'original_file_name' => 'bom.xlsx', 'file_path' => 'x', 'uploaded_by' => $this->user->id]);
    $this->actingAs($this->user);
    foreach ([route('uploaded-files.show', $file), route('uploaded-files.download', $file), route('uploaded-files.supplier_defaults')] as $url) {
        $this->get($url)->assertForbidden();
    }
    $this->get(route('profile.edit'))->assertOk();
    $this->post(route('logout'))->assertRedirect();

    // Only that role is confined: others still open the file as before.
    $chain = User::factory()->create(['status' => 1])->assignRole(Role::findOrCreate('supply_chain', 'web'));
    expect($this->actingAs($chain)->get(route('uploaded-files.supplier_defaults'))->status())->not->toBe(403);
});

it('offers Export/Import Tracking under Supply Chain on the user form', function () {
    $admin = User::factory()->create(['status' => 1])->assignRole(Role::findOrCreate('admin', 'web'));
    $this->actingAs($admin)->get(route('admin.users.create'))->assertOk()->assertSee('value="po_tracking"', false)->assertSee('Export/Import Tracking');
    foreach ([route('admin.users.index'), route('admin.users.show', $this->user), route('admin.roles.index')] as $url) {
        $this->get($url)->assertOk()->assertSee('Export/Import Tracking')->assertDontSee('Po Tracking')->assertDontSee('Po tracking');
    }
    expect(\App\Support\DepartmentRoles::rolesFor('supply_chain'))->toBe(['supply_chain', 'po_tracking'])
        ->and(\App\Support\DepartmentRoles::departments())->not->toHaveKey('po_tracking')
        ->and($this->user->isBuyerScopedDepartment())->toBeTrue()->and($this->user->isBuyerConfined())->toBeFalse();
});

it('lets the uploader delete their own PDF while no PO uses it', function () {
    $file = upload($this, poPdf('test.pdf', 'just a test'));
    $this->get(route('po_tracking.files.index'))->assertSee('Delete</button>', false);

    // A colleague with the same role sees the PDF but cannot remove it.
    $other = User::factory()->create(['status' => 1])->assignRole('po_tracking');
    $this->actingAs($other)->get(route('po_tracking.files.index'))->assertSee('test.pdf')->assertDontSee('Delete</button>', false);
    $this->delete(route('po_tracking.files.destroy', $file))->assertForbidden();

    $this->actingAs($this->user)->delete(route('po_tracking.files.destroy', $file))->assertSessionHas('success');
    expect(ExportPoFile::count())->toBe(0);
    Storage::disk('local')->assertMissing($file->file_path);

    // The same PDF can be uploaded again, and stays once a PO is entered from it.
    $again = upload($this, poPdf('test.pdf', 'just a test'));
    $this->post(route('po_tracking.store'), poInput(['file_id' => $again->id]))->assertSessionHasNoErrors();
    $this->get(route('po_tracking.files.index', ['show' => 'all']))->assertDontSee('Delete</button>', false);
    $this->delete(route('po_tracking.files.destroy', $again))->assertSessionHas('error');
    expect(ExportPoFile::count())->toBe(1);
});

/** An invented master contract: two POs side by side, the same colour and size in two prepacks. */
function contractText(array $second = ['20', '10'], string $port = 'PORT A,       PORT A,      ', string $via = 'OCEAN'): string
{
    return <<<TXT
          Master Contract No: 700001

    FOB Point     Load Point    Destination            Commodity      Ship Via   Label
    {$port} UNITED STATES PORTS    SAMPLE WEAR    {$via}      SAMPLE
    MMG MC Create Date       Other
    05-AUG-2026       X
    STY0001AB     SAMPLE PANT     1234567890     111     60     EA     5.25     315.00     USD
\f      Division Orders      Master Contract No:     700001
                                 Purchase Order:          7000011       7000012
    PID :      STY0001AB         Ship Date                25-NOV-2026
    Qty per Prepack:                                      6             0
    0100000000001 100 WHITE            10965 SMALL           6       10       0       10
    0100000000002 100 WHITE            10970 MEDIUM          6       20       0       20
    PID :      STY0001AB         Ship Date                25-NOV-2026   02-DEC-2026
    Qty per Prepack:                                      2             2
    0100000000001 100 WHITE            10965 SMALL           2       5       {$second[0]}       25
    0100000000002 100 WHITE            10970 MEDIUM          2       5       {$second[1]}       15
    Total Division Order Qty:                                40       30       70
TXT;
}

it('opens the form filled from the PDF and goes on to the next PO of it', function () {
    $file = upload($this, poPdf('contract.pdf', contractText()));

    $page = $this->get(route('po_tracking.create', ['file' => $file->id]))->assertOk()->assertSee('Filled from the PDF')->assertSee('7000012: 30 pcs');
    $po = $page->viewData('po');
    expect($po->exists)->toBeFalse()->and(ExportPo::count())->toBe(0)
        ->and($po->po_no)->toBe('7000011')->and($po->contract_no)->toBe('700001')->and($po->po_date->toDateString())->toBe('2026-08-05')
        ->and($po->lines)->toHaveCount(1)->and($po->totalQty())->toBe(40)->and($page->viewData('draft')['stated_qty'])->toBe(40)
        ->and($po->lines[0]->only(['style_no', 'style_name', 'color', 'destination', 'ship_mode', 'unit_price']))->toBe([
            'style_no' => 'STY0001AB', 'style_name' => 'SAMPLE PANT', 'color' => '100 WHITE', 'destination' => 'USA', 'ship_mode' => 'sea', 'unit_price' => '5.2500'])
        ->and($po->lines[0]->ihod->toDateString())->toBe('2026-11-25')
        ->and($po->lines[0]->sizes)->toBe([['size' => 'S', 'qty' => 15], ['size' => 'M', 'qty' => 25]]);

    // The person may pick another PO of the PDF.
    expect($this->get(route('po_tracking.create', ['file' => $file->id, 'po' => '7000012']))->viewData('po')->lines[0]->ihod->toDateString())->toBe('2026-12-02');

    $this->post(route('po_tracking.store'), poInput(['po_no' => '7000011', 'file_id' => $file->id, 'next' => 'another']))->assertSessionHasNoErrors();
    $next = $this->get(route('po_tracking.create', ['file' => $file->id, 'like' => ExportPo::first()->id]))->assertSee('7000011: entered');
    expect($next->viewData('po')->po_no)->toBe('7000012')->and($next->viewData('po')->season)->toBe('S99XX');

    $this->post(route('po_tracking.store'), poInput(['po_no' => '7000012', 'file_id' => $file->id]))->assertSessionHasNoErrors();
    $this->get(route('po_tracking.create', ['file' => $file->id]))->assertSee('Every PO on this PDF is already entered')->assertDontSee('Filled from the PDF');
});

it('warns when the lines read do not make the printed total, and leaves an unknown PDF to the person', function () {
    $file = upload($this, poPdf('contract.pdf', contractText(['20', '9'])));
    $this->get(route('po_tracking.create', ['file' => $file->id, 'po' => '7000012']))->assertSee('prints a total of 30')->assertSee('add up to 29');

    $file = upload($this, poPdf('other.pdf', 'Some other layout'));
    $this->get(route('po_tracking.create', ['file' => $file->id]))->assertOk()->assertSee('could not read')->assertDontSee('Filled from the PDF');
});

it('fills a revised PDF into the saved PO only when asked, and logs what changed', function () {
    $first = upload($this, poPdf('v1.pdf', 'first'));
    $this->post(route('po_tracking.store'), poInput(['po_no' => '7000011', 'file_id' => $first->id]))->assertSessionHasNoErrors();
    $po = ExportPo::first();
    $file = upload($this, poPdf('v2.pdf', contractText()));
    $this->post(route('po_tracking.files.link', $file), ['link_po_no' => '7000011']);

    $this->get(route('po_tracking.edit', ['po' => $po, 'file' => $file->id]))->assertSee('Fill from PDF')->assertSee('T_Sample');
    $page = $this->get(route('po_tracking.edit', ['po' => $po, 'file' => $file->id, 'fill' => 1]))->assertOk()->assertSee('Filled from the PDF')->assertDontSee('T_Sample');
    expect($page->viewData('po')->season)->toBe('S99XX')->and($page->viewData('po')->contract_no)->toBe('700001')
        ->and($po->fresh()->contract_no)->toBeNull()->and($po->fresh()->totalQty())->toBe(216);

    $this->get(route('po_tracking.edit', ['po' => $po, 'file' => $first->id, 'fill' => 1]))->assertSee('could not read')->assertSee('T_Sample');
});

it('reads the layout with one row per size', function () {
    [$po] = app(PoPdfReader::class)->readText(<<<'TXT'
    Purchase Order:   6000001          Version No:   2
    Initial Issue Date:   10/08/2026   At Consolidator Date:   01/04/2027
    Total Ordered Units:   30          Total PO Cost:   $ 150.00
    Final Destination:            Other
    SAMPLETOWN # Distribution
    600100      SAMPLE SHORT      1111      Mid Blue      SEA   01/04/2027   03/01/2027   P31   30   $ 5.00   $ 150.00
                LONG              WASH
    600100      SAMPLE SHORT      1111      Mid Blue      24      01/04/2027   03/01/2027   10
    600100      SAMPLE SHORT      1111      Mid Blue      25      01/04/2027   03/01/2027   20
    TXT);
    expect($po)->toMatchArray(['po_no' => '6000001', 'po_date' => '2026-10-08', 'buyer_version' => '2', 'currency' => 'USD', 'stated_qty' => 30])
        ->and($po['lines'])->toHaveCount(1)
        ->and($po['lines'][0])->toMatchArray(['destination' => 'SAMPLETOWN', 'ship_mode' => 'sea', 'ihod' => '2027-01-04', 'unit_price' => '5.00', 'qty' => 30, 'sizes' => ['24' => 10, '25' => 20]]);
});

it('reads the layout with a column per colour, by the place of each number', function () {
    [$po] = app(PoPdfReader::class)->readText(<<<'TXT'
PO-No.               Creation date
4500009999           06.07.2026
S99XX      Bulk
Shipping mode:       SCC Sea freight
Total Quantity       1.030 PC
Total Value of PO    5.150,00 USD
                          PO items
Delivery address:         Sample Company
                          1 Sample Road
                          United Kingdom
Sustainable Material      none
Item                            00010               00010
IHOD                       03.11.2026          04.11.2026
Style                        90001111            90001111
Formname                     T_Sample            T_Sample
Color                             001                 402
Color Description               Black           Dark Blue
Size 44                                                10
     46                         1.000                  20
Total          - PC -           1.000                  30
Price per unit - USD/PC -        5,00                5,10
TXT);
    expect($po)->toMatchArray(['po_no' => '4500009999', 'po_date' => '2026-07-06', 'season' => 'S99XX', 'currency' => 'USD', 'stated_qty' => 1030])
        ->and($po['lines'])->toHaveCount(2)
        ->and($po['lines'][0])->toMatchArray(['color' => '001 Black', 'destination' => 'UK', 'ihod' => '2026-11-03', 'qty' => 1000, 'sizes' => ['46' => 1000]])
        ->and($po['lines'][1])->toMatchArray(['color' => '402 Dark Blue', 'ihod' => '2026-11-04', 'unit_price' => '5.10', 'qty' => 30, 'sizes' => ['44' => 10, '46' => 20]]);
});

it('reads the destination and ship mode under their headings, also when a long port name touches the next cell', function () {
    [$po] = app(PoPdfReader::class)->readText(contractText(port: 'LONG, SAMPLE  LONG, SAMPLE ', via: 'AIR  '));
    expect($po['lines'][0])->toMatchArray(['destination' => 'USA', 'ship_mode' => 'air']);
});

it('takes a season that is not on the PDF from the newest PO of the same buyer and style, and says so', function () {
    $line = ['style_no' => 'STY0001AB'] + poInput()['lines'][1];
    $save = fn (string $no, string $season, Buyer $buyer, array $line) => $this->actingAs($this->user)->post(route('po_tracking.store'),
        poInput(['po_no' => $no, 'season' => $season, 'buyer_id' => $buyer->id, 'stated_qty' => 100, 'lines' => [$line]]))->assertSessionHasNoErrors();
    $file = upload($this, poPdf('contract.pdf', contractText()));
    $open = fn () => $this->get(route('po_tracking.create', ['file' => $file->id]))->assertOk();

    // Another buyer's PO, and another style: nothing to take, but the buyer's own seasons are offered.
    $save('6100001', 'OTHER', $this->macys, $line);
    $save('6100002', 'S98XX', $this->hb, ['style_no' => 'ELSE'] + $line);
    $page = $open()->assertDontSee('same style')->assertSee('<option value="S98XX">', false)->assertDontSee('<option value="OTHER">', false);
    expect($page->viewData('po')->season)->toBeNull();

    $save('6100003', 'S97XX', $this->hb, $line);
    $save('6100004', 'S99XX', $this->hb, $line);
    expect($open()->assertSee('Taken from PO 6100004 (same style)')->viewData('po')->season)->toBe('S99XX');
});

it('downloads and prints a PDF for the same people who may open it', function () {
    $file = upload($this, poPdf('Order 1.pdf', 'PO-No. 4500001234'));
    $this->post(route('po_tracking.store'), poInput(['file_id' => $file->id]))->assertSessionHasNoErrors();
    $download = route('po_tracking.files.open', ['file' => $file, 'download' => 1]);

    $this->get($download)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Disposition', 'attachment; filename="Order 1.pdf"');
    expect($this->get(route('po_tracking.files.open', $file))->headers->get('Content-Disposition'))->toStartWith('inline');
    foreach ([route('po_tracking.index'), route('po_tracking.files.index', ['show' => 'all']), route('po_tracking.show', ExportPo::first()), route('po_tracking.edit', ExportPo::first())] as $page) {
        $this->get($page)->assertOk()->assertSee($download)->assertSee('data-print-pdf="' . route('po_tracking.files.open', $file) . '"', false);
    }

    $this->actingAs(User::factory()->create(['status' => 1]))->get($download)->assertForbidden();
});

it('counts POs per status, tells the days to the IHOD, and shows all PDFs when none is waiting', function () {
    $file = upload($this, poPdf('Order 1.pdf', 'PO-No. 4500001234'));
    $this->get(route('po_tracking.files.index'))->assertViewHas('show', 'todo');
    $lines = array_map(fn ($line) => ['ihod' => '2027-01-01'] + $line, array_slice(poInput()['lines'], 0, 2));
    $this->post(route('po_tracking.store'), poInput(['file_id' => $file->id, 'lines' => $lines]))->assertSessionHasNoErrors();
    $this->post(route('po_tracking.store'), poInput(['po_no' => '4500005678', 'status' => 'booked', 'buyer_id' => $this->hb->id]))->assertSessionHasNoErrors();

    $this->get(route('po_tracking.files.index'))->assertViewHas('show', 'all')->assertSee('Order 1.pdf');
    $this->get(route('po_tracking.files.index', ['show' => 'todo']))->assertSee('Every PDF is entered');
    $page = $this->get(route('po_tracking.index'))->assertSee('in 10 days')->assertSee('49 days late');
    expect($page->viewData('byStatus')->all())->toEqual(['booked' => 1, 'placed' => 1]);

    $po = ExportPo::where('po_no', '4500005678')->first();
    $po->update(['status' => 'shipped']);
    expect($po->fresh()->shipHint())->toBeNull();
});

it('finds the PDFs of POs entered without one, and links them only when confirmed', function () {
    $make = function (string $no, Buyer $buyer, int $qty = 50, string $ihod = '2026-11-25') {
        $po = ExportPo::create(['buyer_id' => $buyer->id, 'po_no' => $no, 'season' => 'S99', 'created_by' => $this->user->id]);
        $po->lines()->create(['style_no' => 'OLD', 'qty' => $qty, 'ihod' => $ihod, 'position' => 0]);

        return $po;
    };
    $one = $make('7000011', $this->hb);
    $inside = $make('70000', $this->hb);          // only part of a longer number
    $byName = $make('7990055', $this->hb);
    $otherBuyer = $make('7000012', $this->macys);

    $this->actingAs($this->user)->postJson(route('po_tracking.files.store'), ['buyer_id' => $this->hb->id, 'files' => [poPdf('contract.pdf', contractText())]])
        ->assertExactJson(['added' => 1, 'already' => 0, 'matches' => 1]);
    $contract = ExportPoFile::latest('id')->first();
    $named = upload($this, poPdf('PO_7990055.pdf', 'scan'));
    upload($this, poPdf('nothing.pdf', 'no number'));

    $page = $this->get(route('po_tracking.files.match'))->assertOk()->assertSee('Total qty')->assertSee('Page ')->assertSee('File name');
    $found = collect($page->viewData('rows'))->flatMap(fn ($r) => array_map(fn ($m) => $r['file']->id . '-' . $m['po']->id, $r['pos']))->sort()->values()->all();
    expect($found)->toBe([$contract->id . '-' . $one->id, $named->id . '-' . $byName->id])
        ->and(DB::table('export_po_file')->count())->toBe(0);

    // A pair of two buyers is refused, whatever the form sends.
    $before = $one->fresh()->toArray();
    $this->post(route('po_tracking.files.match.save'), ['pairs' => [...$found, $contract->id . '-' . $otherBuyer->id]])->assertSessionHas('success');
    expect($one->files()->pluck('export_po_files.id')->all())->toBe([$contract->id])
        ->and($otherBuyer->files()->count())->toBe(0)->and($inside->files()->count())->toBe(0)
        ->and($one->fresh()->toArray())->toBe($before)->and($one->lines()->first()->qty)->toBe(50)
        ->and($one->logs()->pluck('action')->all())->toBe(['file']);

    $this->get(route('po_tracking.files.match'))->assertOk()->assertSee('No PDF to match');
    $this->get(route('po_tracking.show', $one))->assertOk()->assertSee('The newest PDF says something else')->assertSee('Take off PO');
    $this->get(route('po_tracking.index', ['status' => 'nopdf']))->assertOk()->assertSee('70000')->assertDontSee('7990055')->assertViewHas('counts', fn ($c) => $c['nopdf'] === 2);
    $this->post(route('po_tracking.files.match.save'), [])->assertSessionHasErrors('pairs');

    // A later PDF of the same PO is offered as a revision, not ticked.
    upload($this, poPdf('contract v2.pdf', contractText() . ' v2'));
    $rows = $this->get(route('po_tracking.files.match'))->assertSee('Revised?')->viewData('rows');
    expect($rows)->toHaveCount(1)->and($rows[0]['pos'][0]['extra'])->toBeTrue();
});

it('adds a PDF on the PO itself and takes it off again', function () {
    $po = ExportPo::create(['buyer_id' => $this->hb->id, 'po_no' => '7000011']);
    $attach = fn (UploadedFile $pdf, ExportPo $to) => $this->actingAs($this->user)->post(route('po_tracking.files.attach', $to), ['pdf' => $pdf]);

    $attach(poPdf('right.pdf', 'PO 7000011'), $po)->assertSessionHas('success');
    $attach(poPdf('wrong.pdf', 'PO 1'), $po)->assertSessionHas('warning');
    expect($po->files()->count())->toBe(2);

    $wrong = ExportPoFile::firstWhere('original_name', 'wrong.pdf');
    $this->delete(route('po_tracking.files.detach', [$po, $wrong]))->assertSessionHas('success');
    expect($po->files()->pluck('original_name')->all())->toBe(['right.pdf'])->and($wrong->fresh())->not->toBeNull()
        ->and($po->logs()->value('action'))->toBe('file_removed');

    // The same PDF for a second PO is stored once; under another buyer it is refused.
    $second = ExportPo::create(['buyer_id' => $this->hb->id, 'po_no' => '7000012']);
    $attach(poPdf('again.pdf', 'PO 7000011'), $second);
    $foreign = ExportPo::create(['buyer_id' => $this->macys->id, 'po_no' => '7000013']);
    $attach(poPdf('again.pdf', 'PO 7000011'), $foreign)->assertSessionHasErrors('pdf');
    expect(ExportPoFile::count())->toBe(2)->and($second->files()->count())->toBe(1)->and($foreign->files()->count())->toBe(0);

    $this->actingAs(User::factory()->create(['status' => 1])->assignRole('management'));
    $this->get(route('po_tracking.files.match'))->assertForbidden();
    $this->post(route('po_tracking.files.attach', $po), [])->assertForbidden();
    $this->delete(route('po_tracking.files.detach', [$po, $wrong]))->assertForbidden();
});

it('is closed to Management and other Supply Chain users, unless one person is given it', function () {
    $management = Role::findOrCreate('management', 'web')->givePermissionTo(['po_tracking.view', 'po_tracking.export']);
    $role = Role::findOrCreate('supply_chain', 'web')->givePermissionTo(['po_tracking.view', 'po_tracking.create', 'po_tracking.edit', 'po_tracking.export']);
    $kept = $role->permissions()->where('name', 'not like', 'po_tracking.%')->count();
    (require database_path('migrations/2026_12_24_000001_keep_po_tracking_to_its_own_role.php'))->up();
    expect($role->fresh()->permissions()->count())->toBe($kept);

    expect($management->fresh()->permissions()->whereLike('name', 'po_tracking.%')->count())->toBe(0);
    $this->actingAs(User::factory()->create(['status' => 1])->assignRole('management'))->get(route('po_tracking.index'))->assertForbidden();
    $chain = User::factory()->create(['status' => 1])->assignRole('supply_chain');
    foreach (['po_tracking.index', 'po_tracking.files.index', 'po_tracking.import.index', 'po_tracking.export'] as $name) {
        $this->actingAs($chain)->get(route($name))->assertForbidden();
    }
    $this->get(route('supply_chain.dashboard'))->assertOk()->assertDontSee('PO PDFs');

    $this->actingAs($this->user->fresh())->get(route('po_tracking.index'))->assertOk()->assertSee('PO PDFs');
    $chain->givePermissionTo('po_tracking.view');
    $this->actingAs($chain->fresh())->get(route('po_tracking.index'))->assertOk();
});
