<?php

use App\Models\Buyer;
use App\Models\ExportPo;
use App\Models\ExportPoFile;
use App\Models\User;
use App\Services\PdfText;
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
        $mock->shouldReceive('read')->andReturnUsing(fn ($path) => substr((string) file_get_contents($path), 9) ?: null);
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
    $this->postJson(route('po_tracking.files.store'), ['buyer_id' => $this->hb->id, 'files' => [poPdf('copy.pdf', 'PO-No. 4500001234')]])->assertExactJson(['added' => 0, 'already' => 1]);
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
