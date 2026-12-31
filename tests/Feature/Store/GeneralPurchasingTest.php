<?php

use App\Models\GeneralStockSupplier;
use App\Models\GsComparativeStatement;
use App\Models\GsPurchaseOrder;
use App\Models\PurchaseRequisition;
use App\Models\PurchaseRequisitionItem;
use App\Models\StockItem;
use App\Models\StockPurchase;
use App\Models\User;
use App\Services\GsDocumentNumberGenerator;
use App\Support\AmountInWords;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * General Stock purchasing: To Purchase queue -> Comparative Statement ->
 * Internal PO -> Store receiving against the PO number.
 *
 * In-memory sqlite. The role and permissions come from migration
 * 2026_11_05_000002, exactly as they arrive on the live server.
 */
beforeEach(function () {
    Carbon::setTestNow('2026-10-24 10:00:00');
});

afterEach(fn () => Carbon::setTestNow());

/** A user on the Supply Chain General role, plus any extra permissions. */
function gpUser(array $extra = [], string $name = 'SCM User'): User
{
    $user = User::factory()->create(['name' => $name])->assignRole(Role::findByName('supply_chain_general', 'web'));

    foreach ($extra as $permission) {
        $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }

    return $user;
}

/** An approved Final requisition with one line per [name, to-be-procured qty]. */
function gpApproved(array $lines, array $attributes = []): PurchaseRequisition
{
    $sheet = PurchaseRequisition::create($attributes + [
        'requisition_no' => 'FR-'.uniqid(),
        'requisition_date' => '2026-10-20',
        'mode' => PurchaseRequisition::MODE_MULTI,
        'level' => PurchaseRequisition::LEVEL_FINAL,
        'status' => PurchaseRequisition::STATUS_APPROVED,
        'submitted_at' => now(),
        'approved_at' => now(),
        'created_by' => User::factory()->create()->id,
    ]);

    foreach ($lines as $i => [$name, $qty]) {
        $item = StockItem::firstOrCreate(['name' => $name], ['uom' => 'Pkt', 'is_active' => true]);

        PurchaseRequisitionItem::create([
            'purchase_requisition_id' => $sheet->id,
            'stock_item_id' => $item->id,
            'sort_order' => $i + 1,
            'qty_requested' => $qty,
            'to_be_procured_qty' => $qty,
            'uom_snapshot' => 'Pkt',
        ]);
    }

    return $sheet->fresh('items');
}

/**
 * A CS form payload for the given requisition lines, two suppliers, supplier 1
 * cheaper on every line unless $prices says otherwise.
 *
 * @param  array<int, array{0: float, 1: float}>  $prices  per line index: [supplier0 price, supplier1 price]
 */
function gpPayload($lines, array $prices = [], array $over = []): array
{
    $payload = [
        'cs_date' => '2026-10-24',
        'recommendation' => 'Go with KT Corporation.',
        'suppliers' => [
            0 => ['key' => '0', 'name' => 'Banani Trading House', 'phone' => '01711-696211', 'terms' => 'Excluding VAT.'],
            1 => ['key' => '1', 'name' => 'KT Corporation', 'phone' => '+880 1329-267052', 'terms' => 'Excluding VAT.'],
        ],
        'recommended_supplier' => '1',
        'lines' => [],
    ];

    foreach (collect($lines)->values() as $i => $line) {
        [$a, $b] = $prices[$i] ?? [100, 90];

        $payload['lines'][$i] = [
            'purchase_requisition_item_id' => $line->id,
            'qty' => (string) $line->to_be_procured_qty,
            'selected' => $b < $a ? '1' : '0',
            'quotes' => [0 => ['price' => (string) $a], 1 => ['price' => (string) $b]],
        ];
    }

    return array_replace($payload, $over);
}

/** Walk a CS from a payload to Approved, with three different people. */
function gpApprovedCs(GsComparativeStatement &$cs = null, ?PurchaseRequisition $sheet = null): GsComparativeStatement
{
    $sheet ??= gpApproved([['T/N DPx5 FFG 18', 30], ['F/L UYx128 FFG 18', 20]]);
    $maker = gpUser(['store.purchase_cs.create'], 'Maker');

    test()->actingAs($maker)->post(route('store.purchasing.cs.store'), gpPayload($sheet->items, [[88, 85], [175, 168]]) + ['action' => 'submit'])
        ->assertSessionHasNoErrors();

    $cs = GsComparativeStatement::latest('id')->firstOrFail();

    $checker = gpUser(['store.purchase_cs.review'], 'Checker');
    $approver = gpUser(['store.purchase_cs.approve'], 'Approver');

    test()->actingAs($checker)->post(route('store.purchasing.cs.check', $cs))->assertSessionHasNoErrors();
    test()->actingAs($approver)->post(route('store.purchasing.cs.approve', $cs))->assertSessionHasNoErrors();

    return $cs->fresh(['items.quotes', 'suppliers']);
}

// ---------------------------------------------------------------- pure helpers

it('writes the PO total in words the way the printed PO does', function () {
    expect(AmountInWords::taka(11710))->toBe('Eleven thousand seven hundred ten Taka Only.')
        ->and(AmountInWords::taka(0))->toBe('Zero Taka Only.')
        ->and(AmountInWords::taka(100000))->toBe('One hundred thousand Taka Only.')
        ->and(AmountInWords::taka(2550.5))->toBe('Two thousand five hundred fifty Taka and Fifty Paisa Only.')
        ->and(AmountInWords::taka(1250000))->toBe('One million two hundred fifty thousand Taka Only.');
});

it('numbers CS and PO per financial year, restarting every July', function () {
    $gen = app(GsDocumentNumberGenerator::class);

    DB::transaction(function () use ($gen) {
        expect($gen->nextCs(Carbon::parse('2026-10-24')))->toBe('CS-26-27/0001')
            ->and($gen->nextCs(Carbon::parse('2026-11-02')))->toBe('CS-26-27/0002')
            ->and($gen->nextPo(Carbon::parse('2026-10-24'), ['supplier' => 'K.T. Corporation', 'user' => 'Hriday Sarder']))->toBe('OCT-26-KTC-HS-001')
            // June is still the previous financial year; it has its own counter.
            ->and($gen->nextCs(Carbon::parse('2026-06-30')))->toBe('CS-25-26/0001')
            ->and($gen->nextCs(Carbon::parse('2026-07-01')))->toBe('CS-26-27/0003');
    });

    expect($gen->previewCs(Carbon::parse('2026-10-24')))->toBe('CS-26-27/0004');
});

it('starts the PO series after the last hand-booked PO', function () {
    config(['purchasing.po_first_no' => 81]);
    $gen = app(GsDocumentNumberGenerator::class);

    $who = ['supplier' => 'K.T. Corporation', 'user' => 'Hriday Sarder'];
    expect($gen->previewPo(Carbon::parse('2026-10-26'), $who))->toBe('OCT-26-KTC-HS-081');

    DB::transaction(function () use ($gen, $who) {
        expect($gen->nextPo(Carbon::parse('2026-10-26'), $who))->toBe('OCT-26-KTC-HS-081')
            ->and($gen->nextPo(Carbon::parse('2026-10-27'), $who))->toBe('OCT-26-KTC-HS-082');
    });
});

// ------------------------------------------------------------------ role setup

it('creates the Supply Chain General role with view and create only', function () {
    $role = Role::findByName('supply_chain_general', 'web');

    // Plus the Bill Tracker and the Requisition Tracker, which this desk runs (view and update).
    expect($role->permissions->pluck('name')->sort()->values()->all())->toBe([
        'store.bill_tracker.edit', 'store.bill_tracker.view',
        'store.purchase_cs.create', 'store.purchase_cs.view', 'store.purchase_po.create', 'store.purchase_po.view',
        'store.req_tracker.edit', 'store.req_tracker.view',
    ]);
});

it('keeps buyer-order Supply Chain screens closed to the Supply Chain General role', function () {
    $user = gpUser();

    $this->actingAs($user)->get(route('supply_chain.bookings.index'))->assertForbidden();
    $this->actingAs($user)->get(route('supply_chain.payment_requests.index'))->assertForbidden();
    $this->actingAs($user)->get(route('store.stock.ledger'))->assertForbidden();
});

it('keeps the purchasing screens closed to the Store role and to people with no permission', function () {
    $store = User::factory()->create()->assignRole(Role::findOrCreate('store', 'web'));

    $this->actingAs($store)->get(route('store.purchasing.queue'))->assertForbidden();
    $this->actingAs(User::factory()->create())->get(route('store.purchasing.cs.index'))->assertForbidden();
    $this->actingAs(User::factory()->create())->get(route('store.purchasing.po.index'))->assertForbidden();
});

it('lands a Supply Chain General user on the To Purchase list', function () {
    $this->actingAs(gpUser())->get('/dashboard')->assertRedirect(route('store.purchasing.queue'));
});

// ------------------------------------------------------------------ the queue

it('lists only approved, still-to-buy lines on the To Purchase queue', function () {
    $approved = gpApproved([['Hand Sanitiser 5L', 12], ['Stapler Pins', 0]]);
    gpApproved([['Draft Only Item', 5]], ['status' => PurchaseRequisition::STATUS_SUBMITTED]);
    gpApproved([['Monthly Dept Item', 5]], ['level' => PurchaseRequisition::LEVEL_DEPARTMENT, 'requisition_type' => PurchaseRequisition::TYPE_MONTHLY]);
    gpApproved([['Individual Item', 3]], ['level' => PurchaseRequisition::LEVEL_DEPARTMENT, 'requisition_type' => PurchaseRequisition::TYPE_INDIVIDUAL]);

    $html = $this->actingAs(gpUser())->get(route('store.purchasing.queue'))->assertOk()->getContent();

    expect($html)->toContain('Hand Sanitiser 5L')->toContain($approved->requisition_no)
        ->toContain('Individual Item')
        ->not->toContain('Stapler Pins')        // nothing to procure
        ->not->toContain('Draft Only Item')     // not approved
        ->not->toContain('Monthly Dept Item');  // merged into a Final sheet, never bought from
});

it('groups the queue by requisition and filters it by section and requisition', function () {
    $cutting = \App\Models\IndentSection::create(['name' => 'Cutting', 'department_key' => 'production', 'is_active' => true]);
    $maint = \App\Models\IndentSection::create(['name' => 'Maintenance', 'department_key' => 'maintenance', 'is_active' => true]);
    $dept = ['level' => PurchaseRequisition::LEVEL_DEPARTMENT, 'requisition_type' => PurchaseRequisition::TYPE_INDIVIDUAL];
    $a = gpApproved([['Cutting Oil', 3], ['Cutting Blade', 4]], $dept + ['indent_section_id' => $cutting->id, 'requisition_no' => 'HAPL/CUTTING/2026/October/01']);
    $b = gpApproved([['Pipe Nipple', 2]], $dept + ['indent_section_id' => $maint->id, 'requisition_no' => 'HAPL/MAINTENANCE/2026/October/02']);
    $user = gpUser();

    // Grouped by requisition: one block per requisition, with its own "make CS" button.
    $html = $this->actingAs($user)->get(route('store.purchasing.queue', ['type' => 'individual']))->assertOk()->getContent();
    expect($html)->toContain('HAPL/CUTTING/2026/October/01')->toContain('HAPL/MAINTENANCE/2026/October/02')
        ->toContain('Make CS for this requisition only')
        ->and(substr_count($html, 'data-only="'))->toBe(2);

    // One section: only its requisition and items.
    $html = $this->actingAs($user)->get(route('store.purchasing.queue', ['type' => 'individual', 'section' => $cutting->id]))->assertOk()->getContent();
    expect($html)->toContain('Cutting Oil')->toContain('Cutting Blade')->not->toContain('data-name="Pipe Nipple"');

    // One requisition.
    $html = $this->actingAs($user)->get(route('store.purchasing.queue', ['requisition' => $b->id]))->assertOk()->getContent();
    expect($html)->toContain('Pipe Nipple')->not->toContain('data-name="Cutting Oil"');

    // The by-category view still works.
    $this->actingAs($user)->get(route('store.purchasing.queue', ['group' => 'category']))->assertOk()->assertSee('Make CS for')->assertSee('only');

    // Starting a CS from one requisition's lines carries just those lines.
    $this->actingAs(gpUser(['store.purchase_cs.create'], 'Maker'))
        ->post(route('store.purchasing.cs.start'), ['lines' => $a->items->pluck('id')->all()])
        ->assertRedirect(route('store.purchasing.cs.review'));
});

// ------------------------------------------------------------- Comparative Statement

it('makes a CS from queue lines, and takes the quantity off the queue', function () {
    $sheet = gpApproved([['T/N DPx5 FFG 18', 30], ['F/L UYx128 FFG 18', 20]]);
    $maker = gpUser();

    $this->actingAs($maker)->get(route('store.purchasing.cs.create', ['lines' => $sheet->items->pluck('id')->all()]))
        ->assertOk()->assertSee('T/N DPx5 FFG 18')->assertSee('CS-26-27/0001');

    $this->actingAs($maker)->post(route('store.purchasing.cs.store'), gpPayload($sheet->items, [[88, 85], [175, 168]]) + ['action' => 'draft'])
        ->assertSessionHasNoErrors();

    $cs = GsComparativeStatement::firstOrFail();
    expect($cs->cs_no)->toBe('CS-26-27/0001')
        ->and($cs->status)->toBe('draft')
        ->and($cs->form_code)->toBe('HAPL-03-0345')
        ->and($cs->items)->toHaveCount(2)
        ->and($cs->suppliers)->toHaveCount(2)
        ->and($cs->suppliers->firstWhere('name', 'KT Corporation')->is_recommended)->toBeTrue();

    $cs->load('items.quotes');
    expect($cs->chosenTotal())->toBe(5910.0)   // 30*85 + 20*168
        ->and($cs->totalFor($cs->suppliers->firstWhere('name', 'Banani Trading House')))->toBe(6140.0);

    $this->actingAs($maker)->get(route('store.purchasing.queue'))->assertOk()->assertDontSee('T/N DPx5 FFG 18');
});

it('refuses a CS line asking for more than the requisition has left', function () {
    $sheet = gpApproved([['Glue Stick', 10]]);
    $payload = gpPayload($sheet->items);
    $payload['lines'][0]['qty'] = '11';

    $this->actingAs(gpUser())->post(route('store.purchasing.cs.store'), $payload + ['action' => 'draft'])
        ->assertSessionHasErrors('lines.0.qty');

    expect(GsComparativeStatement::count())->toBe(0);
});

it('lets two statements split one requisition line, and no more than its quantity', function () {
    $sheet = gpApproved([['Marker Pen', 10]]);
    $line = $sheet->items->first();
    $maker = gpUser();

    $first = gpPayload($sheet->items);
    $first['lines'][0]['qty'] = '6';
    $this->actingAs($maker)->post(route('store.purchasing.cs.store'), $first + ['action' => 'draft'])->assertSessionHasNoErrors();

    $second = gpPayload($sheet->items);
    $second['lines'][0]['qty'] = '5';
    $this->actingAs($maker)->post(route('store.purchasing.cs.store'), $second + ['action' => 'draft'])
        ->assertSessionHasErrors('lines.0.qty');

    $second['lines'][0]['qty'] = '4';
    $this->actingAs($maker)->post(route('store.purchasing.cs.store'), $second + ['action' => 'draft'])->assertSessionHasNoErrors();

    expect(GsComparativeStatement::count())->toBe(2);
    $this->actingAs($maker)->get(route('store.purchasing.queue'))->assertDontSee('Marker Pen');
});

it('will not send a CS for checking with one supplier, or with a line that has no supplier chosen', function () {
    $sheet = gpApproved([['Duster', 4]]);
    $maker = gpUser();

    $oneSupplier = gpPayload($sheet->items);
    unset($oneSupplier['suppliers'][1], $oneSupplier['lines'][0]['quotes'][1]);
    $oneSupplier['lines'][0]['selected'] = '0';
    $oneSupplier['recommended_supplier'] = '0';

    $this->actingAs($maker)->post(route('store.purchasing.cs.store'), $oneSupplier + ['action' => 'submit'])
        ->assertSessionHasErrors('cs');

    // The draft is still saved; only the send was refused.
    $cs = GsComparativeStatement::firstOrFail();
    expect($cs->status)->toBe('draft');

    $unchosen = gpPayload($sheet->items);
    $unchosen['lines'][0]['selected'] = null;
    $this->actingAs($maker)->put(route('store.purchasing.cs.update', $cs), $unchosen + ['action' => 'submit'])
        ->assertSessionHasErrors('cs');

    expect($cs->fresh()->status)->toBe('draft');
});

it('keeps the maker, checker and approver apart, and walks the CS to Approved', function () {
    $sheet = gpApproved([['Cello Tape', 8]]);
    $maker = gpUser(['store.purchase_cs.approve'], 'Maker');

    $this->actingAs($maker)->post(route('store.purchasing.cs.store'), gpPayload($sheet->items) + ['action' => 'submit'])->assertSessionHasNoErrors();
    $cs = GsComparativeStatement::firstOrFail();
    expect($cs->status)->toBe('submitted')->and($cs->prepared_by)->toBe($maker->id);

    // Holding only the approve permission, the preparer cannot check it.
    $this->actingAs($maker)->post(route('store.purchasing.cs.check', $cs))->assertForbidden();

    // Someone without the permission cannot either.
    $this->actingAs(gpUser())->post(route('store.purchasing.cs.check', $cs))->assertForbidden();

    $checker = gpUser(['store.purchase_cs.review'], 'Checker');
    $this->actingAs($checker)->post(route('store.purchasing.cs.check', $cs))->assertSessionHasNoErrors();
    expect($cs->fresh()->status)->toBe('checked');

    // A checker without the approve permission cannot approve.
    $this->actingAs($checker)->post(route('store.purchasing.cs.approve', $cs))->assertForbidden();

    $approver = gpUser(['store.purchase_cs.approve'], 'Approver');
    $this->actingAs($approver)->post(route('store.purchasing.cs.approve', $cs), ['approver_note' => 'Take approval from internal audit first.'])
        ->assertSessionHasNoErrors();

    $cs->refresh();
    expect($cs->status)->toBe('approved')
        ->and($cs->checked_by)->toBe($checker->id)
        ->and($cs->approved_by)->toBe($approver->id)
        ->and($cs->approver_note)->toBe('Take approval from internal audit first.');
});

it('sends a CS back with a note and lets the preparer correct it', function () {
    $sheet = gpApproved([['Staple Remover', 3]]);
    $maker = gpUser();
    $this->actingAs($maker)->post(route('store.purchasing.cs.store'), gpPayload($sheet->items) + ['action' => 'submit']);
    $cs = GsComparativeStatement::firstOrFail();
    $checker = gpUser(['store.purchase_cs.review']);

    $this->actingAs($checker)->post(route('store.purchasing.cs.send-back', $cs), ['note' => ''])->assertSessionHasErrors('note');
    $this->actingAs($checker)->post(route('store.purchasing.cs.send-back', $cs), ['note' => 'Add a third quotation.'])->assertSessionHasNoErrors();

    $cs->refresh();
    expect($cs->status)->toBe('draft')->and($cs->return_note)->toBe('Add a third quotation.');

    $this->actingAs($maker)->get(route('store.purchasing.cs.edit', $cs))->assertOk()->assertSee('Add a third quotation.');
});

it('cancels a CS and gives its quantity back to the queue, unless a PO exists', function () {
    $sheet = gpApproved([['Paper Clip', 50]]);
    $maker = gpUser(['store.purchase_cs.review', 'store.purchase_cs.approve']);
    $this->actingAs($maker)->post(route('store.purchasing.cs.store'), gpPayload($sheet->items) + ['action' => 'draft']);
    $cs = GsComparativeStatement::firstOrFail();

    $this->actingAs($maker)->get(route('store.purchasing.queue'))->assertDontSee('Paper Clip');
    $this->actingAs($maker)->post(route('store.purchasing.cs.cancel', $cs), ['reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($maker)->post(route('store.purchasing.cs.cancel', $cs), ['reason' => 'Requirement withdrawn'])->assertSessionHasNoErrors();

    expect($cs->fresh()->status)->toBe('cancelled');
    $this->actingAs($maker)->get(route('store.purchasing.queue'))->assertSee('Paper Clip');
});

it('renders the CS screens and prints the CS as a PDF', function () {
    $cs = gpApprovedCs();
    $user = gpUser();

    $this->actingAs($user)->get(route('store.purchasing.cs.index'))->assertOk()->assertSee($cs->cs_no);
    $this->actingAs($user)->get(route('store.purchasing.cs.show', $cs))->assertOk()
        ->assertSee('Comparative Statement &amp; PO Approval Form', false)->assertSee('HAPL-03-0345')
        ->assertSee('KT Corporation')->assertSee('Banani Trading House');

    $pdf = $this->actingAs($user)->get(route('store.purchasing.cs.pdf', $cs))->assertOk();
    expect($pdf->headers->get('content-type'))->toContain('application/pdf');
});

// ------------------------------------------------------------------ Internal PO

it('makes one draft PO per chosen supplier from an approved CS, with the CS rates', function () {
    $sheet = gpApproved([['T/N DPx5 FFG 18', 30], ['B/S DPX17 R-18', 10]]);
    $maker = gpUser(['store.purchase_cs.create'], 'Maker');

    // Line 0 is cheaper at supplier 1, line 1 at supplier 0: two suppliers, two POs.
    $this->actingAs($maker)->post(route('store.purchasing.cs.store'), gpPayload($sheet->items, [[88, 85], [119, 120]]) + ['action' => 'submit']);
    $cs = GsComparativeStatement::firstOrFail();

    // Not before approval.
    $this->actingAs($maker)->post(route('store.purchasing.po.store', $cs))->assertSessionHasErrors('cs');

    $this->actingAs(gpUser(['store.purchase_cs.review']))->post(route('store.purchasing.cs.check', $cs));
    $this->actingAs(gpUser(['store.purchase_cs.approve']))->post(route('store.purchasing.cs.approve', $cs));

    $this->actingAs($maker)->post(route('store.purchasing.po.store', $cs))->assertSessionHasNoErrors();

    $orders = GsPurchaseOrder::with('items')->orderBy('id')->get();
    expect($orders)->toHaveCount(2)
        ->and($orders->pluck('po_no')->all())->toBe(['OCT-26-KC-MA-001', 'OCT-26-BTH-MA-002'])
        ->and($orders->pluck('status')->unique()->all())->toBe(['draft']);

    $kt = $orders->firstWhere('supplier_name', 'KT Corporation');
    expect($kt->items)->toHaveCount(1)
        ->and((float) $kt->items[0]->rate)->toBe(85.0)
        ->and((float) $kt->items[0]->qty)->toBe(30.0)
        ->and((float) $kt->total_amount)->toBe(2550.0)
        ->and($kt->destination)->toBe('Momin Nagor, Gorai, Tangail');

    // Making them again finds nothing left.
    $this->actingAs($maker)->post(route('store.purchasing.po.store', $cs))->assertSessionHasErrors('cs');
    expect(GsPurchaseOrder::count())->toBe(2);
});

it('checks then authorises a PO by two different people, then marks the requisition purchase-action-taken', function () {
    $sheet = gpApproved([['Bin Liner', 40]]);
    $cs = gpApprovedCs($cs, $sheet);
    $maker = gpUser(['store.purchase_po.approve'], 'PO Maker');

    $this->actingAs($maker)->post(route('store.purchasing.po.store', $cs))->assertSessionHasNoErrors();
    $po = GsPurchaseOrder::firstOrFail();

    // The standard number carries no reference: the maker types the supplier's.
    expect($po->reference_no)->toBeNull();

    // Nobody can authorise a PO that has not been checked.
    $this->actingAs(gpUser(['store.purchase_po.approve'], 'Early'))->post(route('store.purchasing.po.authorise', $po))->assertForbidden();

    // Approval 1: the maker cannot check their own PO, nor can someone without the permission.
    $maker->givePermissionTo('store.purchase_po.review');
    $this->actingAs($maker)->post(route('store.purchasing.po.check', $po))->assertForbidden();
    $this->actingAs(gpUser())->post(route('store.purchasing.po.check', $po))->assertForbidden();
    $checker = gpUser(['store.purchase_po.review', 'store.purchase_po.approve'], 'PO Checker');
    $this->actingAs($checker)->post(route('store.purchasing.po.check', $po))->assertSessionHasNoErrors();
    expect($po->fresh()->status)->toBe('checked')->and($po->fresh()->checked_by)->toBe($checker->id);

    // Approval 2: neither the maker nor the checker may authorise; nor may someone without the permission.
    $this->actingAs($maker)->post(route('store.purchasing.po.authorise', $po))->assertForbidden();
    $this->actingAs($checker)->post(route('store.purchasing.po.authorise', $po))->assertForbidden();
    $this->actingAs(gpUser())->post(route('store.purchasing.po.authorise', $po))->assertForbidden();

    // Checked but not yet issued: Store cannot receive and the requisition has not moved.
    expect($sheet->fresh()->status)->toBe(PurchaseRequisition::STATUS_APPROVED);
    expect(GsPurchaseOrder::receivable()->count())->toBe(0);

    $authoriser = gpUser(['store.purchase_po.approve'], 'Authoriser');
    $this->actingAs($authoriser)->post(route('store.purchasing.po.authorise', $po))->assertSessionHasNoErrors();

    $po->refresh();
    expect($po->status)->toBe('issued')->and($po->authorised_by)->toBe($authoriser->id)
        ->and($sheet->fresh()->status)->toBe(PurchaseRequisition::STATUS_PURCHASE_ACTION_TAKEN);

    // Cancelling the PO brings the requisition back to Approved.
    $this->actingAs($maker)->post(route('store.purchasing.po.cancel', $po), ['reason' => 'Supplier withdrew'])->assertSessionHasNoErrors();
    expect($po->fresh()->status)->toBe('cancelled')
        ->and($sheet->fresh()->status)->toBe(PurchaseRequisition::STATUS_APPROVED);
});

it('sends a PO straight to Authorise when its maker is a designated PO Checker, but not for Admin or other makers', function () {
    $cs = gpApprovedCs();
    $checkerMaker = gpUser(['store.purchase_po.review'], 'Checker Maker');
    $this->actingAs($checkerMaker)->post(route('store.purchasing.po.store', $cs))->assertSessionHasNoErrors();
    $po = GsPurchaseOrder::firstOrFail();

    expect($po->status)->toBe('checked')->and($po->checked_by)->toBe($checkerMaker->id);

    // The maker cannot also authorise it; a different authoriser can.
    $this->actingAs($checkerMaker)->post(route('store.purchasing.po.authorise', $po))->assertForbidden();
    $this->actingAs(gpUser(['store.purchase_po.approve'], 'Authoriser'))->post(route('store.purchasing.po.authorise', $po))->assertSessionHasNoErrors();
    expect($po->fresh()->status)->toBe('issued');

    // Admin, and a maker without the Check grant, still leave the PO as a Draft.
    $cs2 = gpApprovedCs();
    $this->actingAs(gpAdmin())->post(route('store.purchasing.po.store', $cs2))->assertSessionHasNoErrors();
    expect(GsPurchaseOrder::where('gs_comparative_statement_id', $cs2->id)->first()->status)->toBe('draft');
});

it('prints the designated Checker and Authoriser in the PO signature boxes, never Admin', function () {
    $cs = gpApprovedCs();
    $checker = gpUser(['store.purchase_po.review'], 'Hriday Checker');
    $authoriser = gpUser(['store.purchase_po.approve'], 'Shib Authoriser');
    $this->actingAs(gpAdmin())->post(route('store.purchasing.po.store', $cs))->assertSessionHasNoErrors();
    $po = GsPurchaseOrder::firstOrFail();

    $admin = gpAdmin();
    $this->actingAs($admin)->post(route('store.purchasing.po.check', $po));
    $po->refresh();
    expect($po->checked_by)->toBe($admin->id)
        ->and($po->signerName('check'))->toBe('Hriday Checker')
        ->and($po->signerName('authorise'))->toBe('Shib Authoriser');
});

it('edits only the header of a draft PO, never its items, rate, quantity or BIN', function () {
    $cs = gpApprovedCs();
    $maker = gpUser();
    $this->actingAs($maker)->post(route('store.purchasing.po.store', $cs));
    $po = GsPurchaseOrder::with('items')->firstOrFail();
    $line = $po->items->first();

    $this->actingAs($maker)->get(route('store.purchasing.po.edit', $po))->assertOk();

    $this->actingAs($maker)->put(route('store.purchasing.po.update', $po), [
        'po_date' => '2026-10-25',
        'reference_no' => 'REF-9',
        'bin_number' => '1111',
        'lines' => [$line->id => ['due_on' => '30-Oct-26', 'remarks' => 'Urgent', 'qty' => '999', 'rate' => '1']],
    ])->assertSessionHasNoErrors();

    $line->refresh();
    $po->refresh();
    expect($po->reference_no)->toBe('REF-9')
        ->and($po->bin_number)->toBe('0056353810406')
        ->and($line->due_on)->not->toBe('30-Oct-26')
        ->and($line->remarks)->not->toBe('Urgent')
        ->and((float) $line->qty)->not->toBe(999.0)
        ->and((float) $line->rate)->not->toBe(1.0);
});

it('renders the PO list and screen and prints the PO as a PDF', function () {
    $cs = gpApprovedCs();
    $this->actingAs(gpUser())->post(route('store.purchasing.po.store', $cs));
    $po = GsPurchaseOrder::firstOrFail();
    $user = gpUser();

    $this->actingAs($user)->get(route('store.purchasing.po.index'))->assertOk()->assertSee($po->po_no);
    $this->actingAs($user)->get(route('store.purchasing.po.show', $po))->assertOk()
        ->assertSee('PURCHASE ORDER')->assertSee('Five thousand nine hundred ten Taka Only.', false);

    $pdf = $this->actingAs($user)->get(route('store.purchasing.po.pdf', $po))->assertOk();
    expect($pdf->headers->get('content-type'))->toContain('application/pdf');
});

// -------------------------------------------------------- Store receiving by PO

/** An issued PO for KT Corporation with two lines (30 and 20), and its supplier record. */
function gpIssuedPo(): array
{
    $supplier = GeneralStockSupplier::create(['name' => 'KT Corporation', 'is_active' => true]);
    $sheet = gpApproved([['T/N DPx5 FFG 18', 30], ['F/L UYx128 FFG 18', 20]]);
    $maker = gpUser(['store.purchase_cs.create'], 'Maker');

    $payload = gpPayload($sheet->items, [[88, 85], [175, 168]]);
    $payload['suppliers'][1]['general_stock_supplier_id'] = $supplier->id;

    test()->actingAs($maker)->post(route('store.purchasing.cs.store'), $payload + ['action' => 'submit'])->assertSessionHasNoErrors();
    $cs = GsComparativeStatement::latest('id')->firstOrFail();
    test()->actingAs(gpUser(['store.purchase_cs.review']))->post(route('store.purchasing.cs.check', $cs));
    test()->actingAs(gpUser(['store.purchase_cs.approve']))->post(route('store.purchasing.cs.approve', $cs));
    test()->actingAs($maker)->post(route('store.purchasing.po.store', $cs))->assertSessionHasNoErrors();

    // Line 0 of the CS goes to supplier 1 (KT), line 1 as well: one PO.
    $po = GsPurchaseOrder::with('items')->latest('id')->firstOrFail();
    test()->actingAs(gpUser(['store.purchase_po.review']))->post(route('store.purchasing.po.check', $po))->assertSessionHasNoErrors();
    test()->actingAs(gpUser(['store.purchase_po.approve']))->post(route('store.purchasing.po.authorise', $po))->assertSessionHasNoErrors();

    return [$po->fresh('items'), $supplier];
}

function gpStoreUser(): User
{
    return User::factory()->create()->assignRole(Role::findOrCreate('store', 'web'));
}

function gpReceive(User $store, GsPurchaseOrder $po, GeneralStockSupplier $supplier, array $qtyByLine, array $over = [])
{
    $items = [];

    foreach ($qtyByLine as $i => $qty) {
        $line = $po->items[$i];
        $items[] = [
            'stock_item_id' => $line->stock_item_id, 'qty' => $qty, 'unit_price' => (string) $line->rate,
            'gs_purchase_order_item_id' => $line->id,
        ];
    }

    return test()->actingAs($store)->post(route('store.stock.purchases.store'), array_replace([
        'purchase_date' => '2026-10-26', 'rcv_date' => '2026-10-27', 'challan_no' => 'CH-'.uniqid(),
        'general_stock_supplier_id' => $supplier->id, 'gs_purchase_order_id' => $po->id, 'items' => $items,
    ], $over));
}

it('lets Store find an issued PO and load what is still to come', function () {
    [$po] = gpIssuedPo();
    $store = gpStoreUser();

    $this->actingAs($store)->getJson(route('store.stock.purchases.po-search', ['q' => '-001']))
        ->assertOk()->assertJsonPath('0.po_no', $po->po_no);

    $this->actingAs($store)->getJson(route('store.stock.purchases.po-lines', $po))
        ->assertOk()->assertJsonCount(2, 'lines')->assertJsonPath('lines.0.remaining', 30)->assertJsonPath('supplier', 'KT Corporation');

    // A draft PO is not open for receiving.
    $draft = GsPurchaseOrder::create(['po_no' => 'PO-26-27/T-999', 'po_date' => '2026-10-24', 'supplier_name' => 'X', 'status' => 'draft']);
    $this->actingAs($store)->getJson(route('store.stock.purchases.po-lines', $draft))->assertNotFound();
});

it('records goods against a PO, moves it to Partly Received then Received, and refuses over-receiving', function () {
    [$po, $supplier] = gpIssuedPo();
    $store = gpStoreUser();

    gpReceive($store, $po, $supplier, [10])->assertSessionHasNoErrors();

    $row = StockPurchase::firstOrFail();
    expect($row->gs_purchase_order_id)->toBe($po->id)->and($row->gs_purchase_order_item_id)->toBe($po->items[0]->id)
        ->and($po->fresh()->status)->toBe('partially_received');

    // 20 more of line 0 is the 30 ordered; 21 is one too many.
    gpReceive($store, $po, $supplier, [21])->assertSessionHasErrors('items.0.qty');
    expect(StockPurchase::count())->toBe(1);

    gpReceive($store, $po, $supplier, [20, 20])->assertSessionHasNoErrors();
    expect(StockPurchase::count())->toBe(3)->and($po->fresh()->status)->toBe('received');

    // Fully received: no longer offered to Store.
    $this->actingAs($store)->getJson(route('store.stock.purchases.po-search'))->assertOk()->assertJsonCount(0);
    $this->actingAs($store)->getJson(route('store.stock.purchases.po-lines', $po))->assertNotFound();
});

it('refuses receiving against a PO from the wrong supplier or for an item not on it', function () {
    [$po, $supplier] = gpIssuedPo();
    $store = gpStoreUser();
    $other = GeneralStockSupplier::create(['name' => 'Someone Else', 'is_active' => true]);

    gpReceive($store, $po, $other, [5])->assertSessionHasErrors('general_stock_supplier_id');

    $stranger = StockItem::create(['name' => 'Not On The PO', 'uom' => 'Pcs', 'is_active' => true]);
    gpReceive($store, $po, $supplier, [5], ['items' => [[
        'stock_item_id' => $stranger->id, 'qty' => 1, 'unit_price' => '10', 'gs_purchase_order_item_id' => $po->items[0]->id,
    ]]])->assertSessionHasErrors('items.0.stock_item_id');

    gpReceive($store, $po, $supplier, [5], ['items' => [[
        'stock_item_id' => $po->items[0]->stock_item_id, 'qty' => 1, 'unit_price' => '10', 'gs_purchase_order_item_id' => 999999,
    ]]])->assertSessionHasErrors('items.0.stock_item_id');

    expect(StockPurchase::count())->toBe(0);
});

it('records goods with no PO, with the reason', function () {
    $supplier = GeneralStockSupplier::create(['name' => 'Walk-in Vendor', 'is_active' => true]);
    $item = StockItem::create(['name' => 'Loose Item', 'uom' => 'Pcs', 'is_active' => true]);

    $this->actingAs(gpStoreUser())->post(route('store.stock.purchases.store'), [
        'purchase_date' => '2026-10-26', 'rcv_date' => '2026-10-27', 'challan_no' => 'CH-1',
        'general_stock_supplier_id' => $supplier->id,
        'gs_purchase_order_id' => 'none', 'no_po_reason' => 'Cash purchase',
        'items' => [['stock_item_id' => $item->id, 'qty' => 4, 'unit_price' => '12']],
    ])->assertSessionHasNoErrors();

    $row = StockPurchase::firstOrFail();
    expect($row->gs_purchase_order_id)->toBeNull()->and($row->gs_purchase_order_item_id)->toBeNull()
        ->and($row->no_po_reason)->toBe('Cash purchase');
});

it('puts Against PO on the Record Receiving form', function () {
    [$po] = gpIssuedPo();

    $html = $this->actingAs(gpStoreUser())->get(route('store.stock.purchases.index'))->assertOk()->getContent();

    expect($html)->toContain('id="poSelect"')->toContain($po->po_no)->toContain('gs_purchase_order_item_id');
});

// ------------------------------------------------- long monthly lists: categories, bulk entry

/** An approved sheet whose items sit in the given categories: [name, qty, category]. */
function gpApprovedWithCategories(array $lines): PurchaseRequisition
{
    $sheet = gpApproved(array_map(fn ($l) => [$l[0], $l[1]], $lines));

    foreach ($lines as [$name, , $category]) {
        StockItem::where('name', $name)->update(['category' => $category]);
    }

    return $sheet;
}

it('groups the To Purchase queue by category, filters by one, and counts the categories', function () {
    gpApprovedWithCategories([['Bin Liner', 40, 'Cleaning'], ['Floor Wiper', 5, 'Cleaning'], ['Ball Pen', 60, 'Stationery'], ['Mystery', 1, '']]);
    $user = gpUser();

    $this->actingAs($user)->get(route('store.purchasing.queue'))->assertOk()
        ->assertSee('Cleaning')->assertSee('Stationery')->assertSee('Uncategorised')
        ->assertSee('Make CS for Cleaning only');

    $this->actingAs($user)->get(route('store.purchasing.queue', ['category' => 'Stationery']))->assertOk()
        ->assertSee('data-name="Ball Pen"', false)->assertDontSee('data-name="Bin Liner"', false)
        // The category list still offers the others, so the user can switch.
        ->assertSee('Cleaning (2)', false);
});

it('starts a CS from many ticked items by POST, in category order, with the category kept', function () {
    $sheet = gpApprovedWithCategories([['Ball Pen', 60, 'Stationery'], ['Bin Liner', 40, 'Cleaning']]);
    $user = gpUser();

    $this->actingAs($user)->post(route('store.purchasing.cs.start'), ['lines' => $sheet->items->pluck('id')->all()])
        ->assertRedirect(route('store.purchasing.cs.review'));

    $html = $this->actingAs($user)->get(route('store.purchasing.cs.create'))->assertOk()->getContent();
    expect(strpos($html, 'Bin Liner'))->toBeLessThan(strpos($html, 'Ball Pen')) // Cleaning before Stationery
        ->and($html)->toContain('id="rowSearch"')->toContain('name="lines_json"');

    $this->actingAs($user)->post(route('store.purchasing.cs.start'), [])->assertSessionHasErrors('lines');
});

it('shows the ticked items on a review page first, lets one be removed, then makes the CS', function () {
    $sheet = gpApprovedWithCategories([['Ball Pen', 60, 'Stationery'], ['Bin Liner', 40, 'Cleaning'], ['Stapler Pin', 10, 'Stationery']]);
    $user = gpUser();
    $ids = $sheet->items->pluck('id')->all();

    $this->actingAs($user)->post(route('store.purchasing.cs.start'), ['lines' => $ids])->assertRedirect(route('store.purchasing.cs.review'));

    $this->actingAs($user)->get(route('store.purchasing.cs.review'))->assertOk()
        ->assertSee('Review Selected Items')->assertSee('Ball Pen')->assertSee('Bin Liner')->assertSee('Stapler Pin')->assertSee('Make Comparative Statement');

    $this->actingAs($user)->post(route('store.purchasing.cs.review.remove'), ['line' => $sheet->items->firstWhere('custom_item_name', 'Bin Liner')?->id ?? $ids[1]])
        ->assertRedirect(route('store.purchasing.cs.review'));

    $html = $this->actingAs($user)->get(route('store.purchasing.cs.create'))->assertOk()->getContent();
    expect(count(session('cs_start_lines')))->toBe(2);
});

it('sends the review page back to the list when nothing is selected, and keeps it to those who can make a CS', function () {
    $this->actingAs(gpUser())->get(route('store.purchasing.cs.review'))->assertRedirect(route('store.purchasing.queue'));
    $viewer = \App\Models\User::factory()->create();
    $viewer->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('store.purchase_cs.view', 'web'));
    $this->actingAs($viewer)->get(route('store.purchasing.cs.review'))->assertForbidden();
});

it('finds items for several comma-separated words on the To Purchase list', function () {
    gpApprovedWithCategories([['Ball Pen', 60, 'Stationery'], ['Bin Liner', 40, 'Cleaning'], ['Stapler Pin', 10, 'Stationery']]);

    $html = $this->actingAs(gpUser())->get(route('store.purchasing.queue', ['q' => 'liner, stapler']))->assertOk()->getContent();
    expect($html)->toContain('data-name="Bin Liner"')->toContain('data-name="Stapler Pin"')->not->toContain('data-name="Ball Pen"');
});

it('saves a 600-item statement sent as one JSON field, with the categories', function () {
    $names = [];
    for ($n = 1; $n <= 600; $n++) {
        $names[] = ['Item '.str_pad((string) $n, 3, '0', STR_PAD_LEFT), 2, $n % 2 ? 'Electrical' : 'Hardware'];
    }
    $sheet = gpApprovedWithCategories($names);
    $maker = gpUser();

    $payload = gpPayload($sheet->items, array_fill(0, 600, [10, 9]));
    $lines = $payload['lines'];
    foreach ($lines as $i => &$l) { $l['category'] = $names[$i][2]; }
    unset($l);
    $payload['lines_json'] = json_encode(array_values($lines));
    unset($payload['lines']);

    $this->actingAs($maker)->post(route('store.purchasing.cs.store'), $payload + ['action' => 'draft'])->assertSessionHasNoErrors();

    $cs = GsComparativeStatement::with('items.quotes')->firstOrFail();
    expect($cs->items)->toHaveCount(600)
        ->and($cs->items->first()->category)->toBe('Electrical')
        ->and($cs->items->first()->quotes)->toHaveCount(2)
        ->and($cs->chosenTotal())->toBe(600 * 2 * 9.0);

    // Shown on the screen and the PDF, grouped under its category heading.
    $this->actingAs($maker)->get(route('store.purchasing.cs.show', $cs))->assertOk()->assertSee('Electrical');
    $this->actingAs($maker)->get(route('store.purchasing.cs.pdf', $cs))->assertOk();
});

// ------------------------------------------------------------------- dashboard

it('shows the purchasing panel on the General Stock dashboard, with real figures, only to purchasing users', function () {
    $sheet = gpApprovedWithCategories([['Bin Liner', 40, 'Cleaning'], ['Ball Pen', 60, 'Stationery']]);
    $desk = gpUser(['store.requisition.view'], 'Desk');

    $this->actingAs($desk)->get(route('store.dashboard'))->assertOk()
        ->assertSee('Items waiting to be purchased')->assertSee('Waiting to purchase, by category')
        ->assertSee('Cleaning')->assertSee('Ordered value per month');

    $summary = app(\App\Services\PurchasingDashboardService::class)->summary();
    expect($summary['waiting_items'])->toBe(2)->and($summary['trend'])->toHaveCount(6);

    // A plain stock user without purchasing rights does not get the panel.
    $store = gpStoreUser();
    $this->actingAs($store)->get(route('store.dashboard'))->assertOk()->assertDontSee('Items waiting to be purchased');
});

it('counts an authorised PO in this month on the dashboard trend', function () {
    [$po] = gpIssuedPo();
    $summary = app(\App\Services\PurchasingDashboardService::class)->summary();

    expect($summary['po']['issued'])->toBe(1)->and($summary['recent_orders'])->toHaveCount(1);
});

// ------------------------------------------------- view-only Receiving (checkers)

it('shows a view-only Receiving user the history but not the entry form, import or drafts', function () {
    StockItem::create(['name' => 'Bin Liner', 'uom' => 'Pkt', 'is_active' => true]);

    $viewer = User::factory()->create();
    $viewer->givePermissionTo(Permission::findOrCreate('store.receiving.view', 'web'));

    $this->actingAs($viewer)->get(route('store.stock.purchases.index'))->assertOk()
        ->assertSee('Purchase History')->assertSee('Receiving summary')
        ->assertDontSee('>Record Receiving</h5>', false)->assertDontSee('id="purchaseForm"', false)
        ->assertDontSee('importReceivingModal', false)->assertDontSee('purchases.drafts', false);

    // They cannot post one either.
    $this->actingAs($viewer)->post(route('store.stock.purchases.store'), [])->assertForbidden();

    // Whoever may enter receiving still gets the form.
    $entry = User::factory()->create();
    $entry->givePermissionTo(Permission::findOrCreate('store.receiving.view', 'web'), Permission::findOrCreate('store.receiving.create', 'web'));
    $this->actingAs($entry)->get(route('store.stock.purchases.index'))->assertOk()
        ->assertSee('>Record Receiving</h5>', false)->assertSee('id="purchaseForm"', false)->assertSee('importReceivingModal', false)
        ->assertDontSee('Receiving summary');
});

it('alerts the checker, then the approver, then the maker as a CS moves along', function () {
    $sheet = gpApproved([['T/N DPx5 FFG 18', 30]]);
    $maker = gpUser(['store.purchase_cs.create'], 'Maker');
    $checker = gpUser(['store.purchase_cs.review'], 'Checker');
    $approver = gpUser(['store.purchase_cs.approve'], 'Approver');

    test()->actingAs($maker)->post(route('store.purchasing.cs.store'), gpPayload($sheet->items, [[88, 85]]) + ['action' => 'submit'])->assertSessionHasNoErrors();
    $cs = GsComparativeStatement::latest('id')->firstOrFail();

    expect(\App\Models\AppNotification::where('user_id', $checker->id)->where('type', 'purchase_cs')->count())->toBe(1)
        ->and(\App\Models\AppNotification::where('user_id', $approver->id)->count())->toBe(0);

    test()->actingAs($checker)->post(route('store.purchasing.cs.check', $cs))->assertSessionHasNoErrors();
    expect(\App\Models\AppNotification::where('user_id', $approver->id)->where('type', 'purchase_cs')->count())->toBe(1);

    test()->actingAs($approver)->post(route('store.purchasing.cs.approve', $cs))->assertSessionHasNoErrors();
    expect(\App\Models\AppNotification::where('user_id', $maker->id)->where('type', 'purchase_cs')->count())->toBe(2);
});

// ------------------------------------------------- price comparison and PO by supplier

/** A submitted CS of three machine needles: KT is cheaper on every line, yet $selected is chosen on all of them. */
function gpNeedleCs(string $selected = '0'): GsComparativeStatement
{
    $sheet = gpApproved([['P/M Needle DBX1-FFG-16', 200], ['O/L Needle DCX27-FFG-16', 300], ['F/L Needle UYX128 GAS-FFG-16', 200]]);
    $payload = gpPayload($sheet->items, [[88, 85], [149, 145], [175, 168]]);
    foreach ($payload['lines'] as $i => $line) {
        $payload['lines'][$i]['selected'] = $selected;
    }

    test()->actingAs(gpUser(['store.purchase_cs.create'], 'Maker'))->post(route('store.purchasing.cs.store'), $payload + ['action' => 'submit'])->assertSessionHasNoErrors();

    return GsComparativeStatement::latest('id')->firstOrFail()->load(['items.quotes', 'suppliers']);
}

it('compares what was chosen with the lowest price on every line, and says which lines cost more', function () {
    $cs = gpNeedleCs('0');                                   // Banani chosen everywhere
    $c = app(\App\Services\CsComparison::class)->for($cs);

    expect($c['chosen_total'])->toBe(97300.0)                // 200x88 + 300x149 + 200x175
        ->and($c['lowest_total'])->toBe(94100.0)             // 200x85 + 300x145 + 200x168
        ->and($c['extra'])->toBe(3200.0)->and($c['extra_pct'])->toBe(3.4)
        ->and($c['not_lowest'])->toHaveCount(3)->and($c['not_lowest'][1]['extra'])->toBe(1200.0)
        ->and($c['not_lowest'][0]['lowest_name'])->toBe('KT Corporation')->and($c['unchosen'])->toBe(0);

    $kt = collect($c['suppliers'])->first(fn ($r) => $r['supplier']->name === 'KT Corporation');
    expect($kt)->toMatchArray(['quoted' => 3, 'total' => 94100.0, 'complete' => true, 'lowest_on' => 3, 'chosen_on' => 0])
        ->and($c['best_single']['supplier']->name)->toBe('KT Corporation');

    $this->actingAs(gpUser())->get(route('store.purchasing.cs.show', $cs))->assertOk()
        ->assertSee('Price comparison')->assertSee('lowest full quote')->assertSee('more.', false)->assertSee('O/L Needle DCX27-FFG-16')->assertSee('+1,200.00');
});

it('is satisfied when the lowest price is chosen, and keeps the comparison off the printed form', function () {
    $cs = gpNeedleCs('1');                                   // KT chosen everywhere
    $c = app(\App\Services\CsComparison::class)->for($cs);
    expect($c['extra'])->toBe(0.0)->and($c['not_lowest'])->toBe([])->and($c['chosen_total'])->toBe(94100.0);

    $this->actingAs(gpUser())->get(route('store.purchasing.cs.show', $cs))->assertOk()->assertSee('The chosen supplier is the lowest price on every line');

    $sheet = view('store.purchasing._cs-sheet', ['cs' => $cs])->render();
    expect($sheet)->not->toContain('Price comparison')->not->toContain('lowest full quote');
});

it('makes the purchase orders one supplier at a time, or all together', function () {
    $sheet = gpApproved([['T/N DPx5 FFG 18', 30], ['B/S DPX17 R-18', 10], ['F/L UYx128 FFG 18', 5]]);
    $maker = gpUser(['store.purchase_cs.create'], 'Maker');
    // Lines 0 and 2 are cheaper at KT (supplier 1), line 1 at Banani (supplier 0).
    $this->actingAs($maker)->post(route('store.purchasing.cs.store'), gpPayload($sheet->items, [[88, 85], [119, 120], [175, 168]]) + ['action' => 'submit']);
    $cs = GsComparativeStatement::firstOrFail();
    $this->actingAs(gpUser(['store.purchase_cs.review']))->post(route('store.purchasing.cs.check', $cs));
    $this->actingAs(gpUser(['store.purchase_cs.approve']))->post(route('store.purchasing.cs.approve', $cs));
    $cs->load('suppliers');
    $banani = $cs->suppliers->firstWhere('name', 'Banani Trading House');
    $kt = $cs->suppliers->firstWhere('name', 'KT Corporation');

    $plan = app(\App\Services\PurchaseOrderService::class)->plan($cs->fresh());
    expect($plan)->toHaveCount(2)->and($plan->firstWhere('supplier.id', $kt->id)['items'])->toBe(2)->and($plan->firstWhere('supplier.id', $banani->id)['items'])->toBe(1);

    $this->actingAs($maker)->get(route('store.purchasing.cs.show', $cs))->assertOk()
        ->assertSee('Purchase orders by supplier')->assertSee('Select items of KT Corporation')->assertSee('Items to order');

    // One supplier now.
    $this->actingAs($maker)->post(route('store.purchasing.po.store', $cs), ['supplier' => $kt->id])->assertSessionHasNoErrors();
    $orders = GsPurchaseOrder::with('items')->get();
    expect($orders)->toHaveCount(1)->and($orders[0]->supplier_name)->toBe('KT Corporation')->and($orders[0]->items)->toHaveCount(2)->and((float) $orders[0]->total_amount)->toBe(30 * 85.0 + 5 * 168.0);

    // The same supplier again has nothing left; an unknown supplier is refused; the other one still works.
    $this->actingAs($maker)->post(route('store.purchasing.po.store', $cs), ['supplier' => $kt->id])->assertSessionHasErrors('cs');
    $this->post(route('store.purchasing.po.store', $cs), ['supplier' => 999999])->assertSessionHasErrors('cs');
    $page = $this->get(route('store.purchasing.cs.show', $cs))->assertOk();
    $page->assertSee('All ordered')->assertSee('Select items of Banani Trading House')->assertDontSee('Select items of KT Corporation');

    $this->post(route('store.purchasing.po.store', $cs))->assertSessionHasNoErrors();      // "all" now makes the remaining one
    expect(GsPurchaseOrder::count())->toBe(2)->and(GsPurchaseOrder::where('supplier_name', 'Banani Trading House')->count())->toBe(1);

    $this->post(route('store.purchasing.po.store', $cs))->assertSessionHasErrors('cs');
    $this->post(route('store.purchasing.po.store', $cs), ['supplier' => $banani->id])->assertSessionHasErrors('cs');
});

it('keeps making a PO from a CS to people who may create POs, supplier by supplier too', function () {
    $cs = gpApprovedCs();
    $viewer = gpUser();   // supply_chain_general holds po.create; take it away to check the per-supplier button is hidden
    $viewer->revokePermissionTo('store.purchase_po.create');
    $viewer->roles()->detach();
    $viewer->givePermissionTo(Permission::findOrCreate('store.purchase_cs.view', 'web'));

    $this->actingAs($viewer)->post(route('store.purchasing.po.store', $cs), ['supplier' => $cs->suppliers->first()->id])->assertForbidden();
});

it('prints the standard three signature boxes when none were set', function () {
    $cs = gpApprovedCs();
    $html = view('store.purchasing._cs-sheet', ['cs' => $cs->fresh()->load(['preparedBy', 'checkedBy', 'approvedBy'])])->render();

    expect($html)->toContain('Jr. Executive - SCM')->toContain('Manager - SCM')->toContain('Approved By');
});

it('lets the maker choose the signature boxes, and fills names from the workflow', function () {
    $sheet = gpApproved([['P/M Needle DBX1', 10]]);
    $maker = gpUser(['store.purchase_cs.create'], 'Maker One');
    $payload = gpPayload($sheet->items, [[88, 85]], ['signatories' => [
        ['label' => 'Merchandiser', 'role' => 'prepared'],
        ['label' => 'Head of SCM', 'role' => 'checked'],
        ['label' => 'Director', 'role' => 'blank'],
        ['label' => 'MD', 'role' => 'approved'],
        ['label' => '', 'role' => 'blank'],
    ]]);

    $this->actingAs($maker)->post(route('store.purchasing.cs.store'), $payload + ['action' => 'draft'])->assertSessionHasNoErrors();
    $cs = GsComparativeStatement::latest('id')->firstOrFail();

    expect($cs->signBoxes())->toHaveCount(4)->and($cs->signBoxes()[2])->toBe(['label' => 'Director', 'role' => 'blank']);

    $cs->update(['prepared_by' => $maker->id, 'prepared_at' => now()]);   // as if submitted
    $html = view('store.purchasing._cs-sheet', ['cs' => $cs->fresh()->load(['preparedBy', 'checkedBy', 'approvedBy'])])->render();
    expect($html)->toContain('Merchandiser')->toContain('Head of SCM')->toContain('Director')->toContain('>MD<')
        ->not->toContain('Jr. Executive - SCM')->toContain('Maker One');

    $this->actingAs($maker)->get(route('store.purchasing.cs.edit', $cs))->assertOk()->assertSee('Signature boxes on the printed form')->assertSee('Head of SCM');
});

it('highlights only the lowest unit price cell, and prints a supplier comment above the details', function () {
    $sheet = gpApproved([['P/M Needle DBX1-FFG-16', 200], ['O/L Needle DCX27-FFG-16', 300]]);
    $payload = gpPayload($sheet->items, [[88, 85], [140, 145]]);
    $payload['suppliers'][0]['comment'] = 'N.B. The model offered does not match the sample.';

    test()->actingAs(gpUser(['store.purchase_cs.create'], 'Maker'))->post(route('store.purchasing.cs.store'), $payload + ['action' => 'submit'])->assertSessionHasNoErrors();
    $cs = GsComparativeStatement::latest('id')->firstOrFail()->load(['items.quotes', 'suppliers']);

    expect($cs->suppliers[0]->comment)->toBe('N.B. The model offered does not match the sample.')
        ->and($cs->suppliers[1]->comment)->toBeNull();

    $html = view('store.purchasing._cs-sheet', ['cs' => $cs])->render();
    // One lowest cell per line: 85 (KT) on line 1, 140 (Banani) on line 2; no whole-column highlight.
    expect(substr_count($html, 'class="num lowest"'))->toBe(2)
        ->and($html)->toContain('class="num lowest">85<')->toContain('class="num lowest">140<')
        ->not->toContain('class="chosen"')
        ->toContain('class="terms note">N.B. The model offered does not match the sample.</td>');
});

it('highlights the chosen supplier: one cell on a tie, and the manual pick when it is not the lowest', function () {
    $sheet = gpApproved([['P/M Needle DBX1-FFG-16', 200], ['O/L Needle DCX27-FFG-16', 300]]);
    $payload = gpPayload($sheet->items, [[88, 88], [140, 145]]);

    test()->actingAs(gpUser(['store.purchase_cs.create'], 'Maker'))->post(route('store.purchasing.cs.store'), $payload + ['action' => 'submit'])->assertSessionHasNoErrors();
    $cs = GsComparativeStatement::latest('id')->firstOrFail()->load(['items.quotes', 'suppliers']);

    // Line 1 ties at 88: only the chosen supplier's cell is green.
    $cs->items[0]->update(['selected_supplier_id' => $cs->suppliers[1]->id]);
    // Line 2: the committee picks the dearer supplier (145) by hand.
    $cs->items[1]->update(['selected_supplier_id' => $cs->suppliers[1]->id]);

    $html = view('store.purchasing._cs-sheet', ['cs' => $cs->fresh(['items.quotes', 'suppliers'])])->render();
    expect(substr_count($html, 'class="num lowest"'))->toBe(2)
        ->and($html)->toContain('class="num lowest">145<')->not->toContain('class="num lowest">140<')
        ->not->toContain('Chosen manually');
});

it('saves Terms of Delivery (up to 5 lines) and Remarks one line per box, and prints them in their boxes', function () {
    $cs = gpApprovedCs();
    $maker = gpUser();
    $this->actingAs($maker)->post(route('store.purchasing.po.store', $cs));
    $po = GsPurchaseOrder::firstOrFail();

    $this->actingAs($maker)->get(route('store.purchasing.po.edit', $po))->assertOk()
        ->assertSee('Add Line')->assertSee('Add Remark');

    $this->actingAs($maker)->put(route('store.purchasing.po.update', $po), [
        'po_date' => '2026-10-25',
        'delivery_lines' => ['Line 1', 'Line 2', 'Line 3', 'Line 4', 'Line 5', 'Line 6'],
    ])->assertSessionHasErrors(['delivery_terms' => 'Terms of delivery can have up to 5 lines.']);

    $this->actingAs($maker)->put(route('store.purchasing.po.update', $po), [
        'po_date' => '2026-10-25',
        'delivery_lines' => ['100% quality passed before delivery', '', 'Quantity has to be ensured accurately'],
        'remark_lines' => ['Supply to be completed as soon as possible.', 'Price is excluding VAT.'],
    ])->assertSessionHasNoErrors();

    $po->refresh();
    expect($po->delivery_terms)->toBe("100% quality passed before delivery\nQuantity has to be ensured accurately")
        ->and($po->remarks)->toBe("Supply to be completed as soon as possible.\nPrice is excluding VAT.");

    $html = view('store.purchasing._po-sheet', ['order' => $po->load('items')])->render();
    expect($html)->toContain('class="terms-pair"')
        ->toContain('1. Supply to be completed as soon as possible.<br>2. Price is excluding VAT.<br>')
        ->toContain('<div class="line">Checked By</div>')->toContain('<div class="line">Authorised Signatory</div>');
});

it('lets the Reference No. be changed after the PO is checked, but not once cancelled, and prints the Consignee under the logo', function () {
    $cs = gpApprovedCs();
    $maker = gpUser();
    $this->actingAs($maker)->post(route('store.purchasing.po.store', $cs));
    $po = GsPurchaseOrder::firstOrFail();
    $po->forceFill(['status' => GsPurchaseOrder::STATUS_CHECKED])->save();

    $this->actingAs($maker)->get(route('store.purchasing.po.show', $po))->assertOk()->assertSee('Save Reference');
    $this->actingAs($maker)->post(route('store.purchasing.po.reference', $po), ['reference_no' => 'QTN-2026-118'])->assertSessionHasNoErrors();
    expect($po->fresh()->reference_no)->toBe('QTN-2026-118');

    $po->forceFill(['status' => GsPurchaseOrder::STATUS_CANCELLED])->save();
    $this->actingAs($maker)->post(route('store.purchasing.po.reference', $po), ['reference_no' => 'X'])->assertForbidden();

    $html = view('store.purchasing._po-sheet', ['order' => $po->fresh('items')])->render();
    // Consignee under the logo; Payment beside the Supplier, once.
    expect($html)->toContain('class="lh"')->toContain('Consignee (Ship to)')
        ->not->toContain('NOT YET CHECKED')->not->toContain('class="banner')
        ->and(substr_count($html, 'Mode / Terms of Payment'))->toBe(1)
        ->and($html)->not->toContain('#1e3a5f');
});

it('prints the PO total inside the items table, under the Amount column', function () {
    $cs = gpApprovedCs();
    $this->actingAs(gpUser())->post(route('store.purchasing.po.store', $cs));
    $po = GsPurchaseOrder::firstOrFail()->load('items');

    $html = view('store.purchasing._po-sheet', ['order' => $po])->render();
    // 4 + 2 + Amount + Remarks = the 8 item columns.
    expect($html)->toContain('<tr class="total-row">')->not->toContain('class="totals"')
        ->and(preg_match('/<tr class="total-row">\s*<td colspan="4" class="blank"><\/td>\s*<td colspan="2" class="grand"[^>]*>TOTAL \(Tk\)<\/td>\s*<td class="grand num">[^<]+<\/td>\s*<td><\/td>/', $html))->toBe(1);
});

// ------------------------------------------------------------- Admin: delete test documents

function gpAdmin(): User
{
    return User::factory()->create(['name' => 'Admin'])->assignRole(Role::findOrCreate('admin', 'web'));
}

it('lets only Admin delete a PO and a CS, and shows the button only to Admin', function () {
    $sheet = gpApproved([['Bin Liner', 40]]);
    $cs = gpApprovedCs($cs, $sheet);
    $maker = gpUser(['store.purchase_po.approve', 'store.purchase_cs.approve'], 'PO Maker');
    $this->actingAs($maker)->post(route('store.purchasing.po.store', $cs))->assertSessionHasNoErrors();
    $po = GsPurchaseOrder::firstOrFail();

    // A purchasing user, even one holding every purchasing permission, cannot delete.
    $this->actingAs($maker)->delete(route('store.purchasing.po.destroy', $po))->assertForbidden();
    $this->actingAs($maker)->delete(route('store.purchasing.cs.destroy', $cs))->assertForbidden();
    $this->actingAs($maker)->get(route('store.purchasing.po.index'))->assertOk()->assertDontSee('deletePo'.$po->id, false);

    $admin = gpAdmin();
    $this->actingAs($admin)->get(route('store.purchasing.po.index'))->assertOk()->assertSee('deletePo'.$po->id, false);
    $this->actingAs($admin)->get(route('store.purchasing.cs.index'))->assertOk()->assertSee('deleteCs'.$cs->id, false);

    // The CS cannot go while a PO points at it.
    $this->actingAs($admin)->delete(route('store.purchasing.cs.destroy', $cs))->assertSessionHasErrors('cs');
    expect(GsComparativeStatement::count())->toBe(1);

    // Delete the PO, then the CS; the items are back on the queue.
    $this->actingAs($admin)->delete(route('store.purchasing.po.destroy', $po))->assertSessionHasNoErrors()->assertRedirect(route('store.purchasing.po.index'));
    expect(GsPurchaseOrder::count())->toBe(0)->and(\App\Models\GsPurchaseOrderItem::count())->toBe(0);

    $this->actingAs($admin)->delete(route('store.purchasing.cs.destroy', $cs))->assertSessionHasNoErrors()->assertRedirect(route('store.purchasing.cs.index'));
    expect(GsComparativeStatement::count())->toBe(0);
    $this->actingAs(gpUser())->get(route('store.purchasing.queue'))->assertOk()->assertSee('Bin Liner');
});

it('puts a requisition back to Approved when the PO that covered it is deleted', function () {
    $sheet = gpApproved([['Bin Liner', 40]]);
    $cs = gpApprovedCs($cs, $sheet);
    $maker = gpUser(['store.purchase_po.approve', 'store.purchase_po.review'], 'PO Maker');
    $this->actingAs($maker)->post(route('store.purchasing.po.store', $cs));
    $po = GsPurchaseOrder::firstOrFail();
    $po->forceFill(['status' => GsPurchaseOrder::STATUS_ISSUED])->save();
    app(\App\Services\PurchaseOrderService::class)->syncRequisitions($po);
    expect($sheet->fresh()->status)->toBe(PurchaseRequisition::STATUS_PURCHASE_ACTION_TAKEN);

    $this->actingAs(gpAdmin())->delete(route('store.purchasing.po.destroy', $po))->assertSessionHasNoErrors();

    expect($sheet->fresh()->status)->toBe(PurchaseRequisition::STATUS_APPROVED);
});

it('refuses to delete a PO that already has goods received against it', function () {
    $sheet = gpApproved([['Bin Liner', 40]]);
    $cs = gpApprovedCs($cs, $sheet);
    $this->actingAs(gpUser(['store.purchase_po.approve']))->post(route('store.purchasing.po.store', $cs));
    $po = GsPurchaseOrder::with('items')->firstOrFail();
    $item = StockItem::firstWhere('name', 'Bin Liner');

    \App\Models\StockPurchase::create([
        'stock_item_id' => $item->id, 'purchase_date' => now()->toDateString(), 'rcv_date' => now()->toDateString(),
        'qty' => 5, 'unit_price' => 10, 'gs_purchase_order_id' => $po->id, 'gs_purchase_order_item_id' => $po->items[0]->id,
    ]);

    $this->actingAs(gpAdmin())->delete(route('store.purchasing.po.destroy', $po))->assertSessionHasErrors('po');
    expect(GsPurchaseOrder::count())->toBe(1);
});


it('sends a manager\'s CS straight to approval and prints the default preparer in the Prepared box', function () {
    $sheet = gpApproved([['Cello Tape', 8]]);
    $junior = gpUser(['store.purchase_cs.create'], 'Default Junior');
    $manager = gpUser(['store.purchase_cs.create', 'store.purchase_cs.review'], 'SCM Manager');
    $approver = gpUser(['store.purchase_cs.approve'], 'Approver');
    \App\Support\PurchasingSettings::saveCsDefaultPreparer($junior->id);

    $this->actingAs($manager)->post(route('store.purchasing.cs.store'), gpPayload($sheet->items) + ['action' => 'submit'])->assertSessionHasNoErrors();
    $cs = GsComparativeStatement::latest('id')->firstOrFail();

    // No check step for the manager's own sheet: it waits for approval, the manager is the checker.
    expect($cs->status)->toBe('checked')
        ->and($cs->prepared_by)->toBe($manager->id)
        ->and($cs->prepared_as_id)->toBe($junior->id)
        ->and($cs->checked_by)->toBe($manager->id)
        ->and(\App\Models\AppNotification::where('user_id', $approver->id)->where('type', 'purchase_cs')->count())->toBe(1);

    $this->actingAs($manager)->post(route('store.purchasing.cs.approve', $cs))->assertForbidden();
    $this->actingAs($approver)->post(route('store.purchasing.cs.approve', $cs))->assertSessionHasNoErrors();

    $html = view('store.purchasing._cs-sheet', ['cs' => $cs->fresh()->load(['preparedBy', 'preparedAs', 'checkedBy', 'approvedBy'])])->render();
    expect($html)->toContain('Default Junior')->toContain('SCM Manager')->toContain('Approver');
});

it('prints the manager\'s own name when no default preparer is set, and a junior\'s sheet still goes to the checker', function () {
    $sheet = gpApproved([['Cello Tape', 8]]);
    $manager = gpUser(['store.purchase_cs.create', 'store.purchase_cs.review'], 'SCM Manager');

    $this->actingAs($manager)->post(route('store.purchasing.cs.store'), gpPayload($sheet->items) + ['action' => 'submit'])->assertSessionHasNoErrors();
    $cs = GsComparativeStatement::latest('id')->firstOrFail();
    expect($cs->prepared_as_id)->toBeNull()->and($cs->preparerShown()->id)->toBe($manager->id);

    $junior = gpUser(['store.purchase_cs.create'], 'Plain Junior');
    $sheet2 = gpApproved([['Stapler', 3]]);
    $this->actingAs($junior)->post(route('store.purchasing.cs.store'), gpPayload($sheet2->items) + ['action' => 'submit'])->assertSessionHasNoErrors();
    expect(GsComparativeStatement::latest('id')->firstOrFail()->status)->toBe('submitted');
});

it('saves the default CS preparer on Purchase Setup and shows it in the list', function () {
    $admin = User::factory()->create()->assignRole(Role::findOrCreate('admin', 'web'));
    $junior = gpUser([], 'Default Junior');

    $this->actingAs($admin)->get(route('store.purchasing.po.settings'))->assertOk()->assertSee('Default preparer');
    $this->actingAs($admin)->post(route('store.purchasing.po.settings.approvers'), ['cs_default_preparer' => $junior->id])->assertSessionHasNoErrors();

    expect(\App\Support\PurchasingSettings::csDefaultPreparer()?->id)->toBe($junior->id);
});

it('makes sheets already saved follow a changed Admin signature setting, unless the maker changed that sheet', function () {
    $sheet = gpApproved([['P/M Needle DBX1', 10]]);
    $maker = gpUser(['store.purchase_cs.create'], 'Maker One');

    $this->actingAs($maker)->post(route('store.purchasing.cs.store'), gpPayload($sheet->items, [[88, 85]]) + ['action' => 'draft'])->assertSessionHasNoErrors();
    $cs = GsComparativeStatement::latest('id')->firstOrFail();
    // As a sheet saved before this rule: boxes stored under an old setting, no custom flag.
    $cs->forceFill(['signatories' => [['label' => 'Old Prep', 'role' => 'approved']], 'signatories_custom' => false])->save();

    \App\Models\AppSetting::put(GsComparativeStatement::SIGN_SETTING, json_encode([
        ['label' => 'Jr. Executive - SCM', 'role' => 'prepared'],
        ['label' => 'Manager - SCM', 'role' => 'checked'],
        ['label' => 'Approved By', 'role' => 'approved'],
    ]));

    expect($cs->fresh()->signBoxes()[0])->toBe(['label' => 'Jr. Executive - SCM', 'role' => 'prepared'])
        ->and($cs->fresh()->signBoxes()[2]['role'])->toBe('approved');

    $cs->forceFill(['signatories' => [['label' => 'Director', 'role' => 'blank']], 'signatories_custom' => true])->save();
    expect($cs->fresh()->signBoxes())->toBe([['label' => 'Director', 'role' => 'blank']]);
});

it('prints the default preparer as Prepared and the manager as Manager - SCM, also on a sheet checked the old way', function () {
    $sheet = gpApproved([['Cello Tape', 8]]);
    $default = gpUser(['store.purchase_cs.create', 'store.purchase_cs.review'], 'Default Preparer');
    $manager = gpUser(['store.purchase_cs.create', 'store.purchase_cs.review'], 'Hriday Manager');
    $other = gpUser(['store.purchase_cs.review'], 'Old Checker');
    \App\Support\PurchasingSettings::saveCsDefaultPreparer($default->id);

    $this->actingAs($manager)->post(route('store.purchasing.cs.store'), gpPayload($sheet->items) + ['action' => 'draft'])->assertSessionHasNoErrors();
    $cs = GsComparativeStatement::latest('id')->firstOrFail();
    // Made the old way: the manager submitted it and someone else clicked Check.
    $cs->forceFill(['status' => 'checked', 'prepared_by' => $manager->id, 'prepared_at' => now(), 'prepared_as_id' => null,
        'checked_by' => $other->id, 'checked_at' => now()])->save();

    $cs = $cs->fresh();
    expect($cs->preparerShown()->id)->toBe($default->id)
        ->and($cs->checkerShown()->id)->toBe($manager->id);

    // A plain junior's sheet is untouched: the junior is Prepared, the checker is Manager - SCM.
    $junior = gpUser(['store.purchase_cs.create'], 'Plain Junior');
    $cs->forceFill(['prepared_by' => $junior->id])->save();
    $cs = $cs->fresh();
    expect($cs->preparerShown()->id)->toBe($junior->id)->and($cs->checkerShown()->id)->toBe($other->id);
});

it('builds the PO number from a saved pattern with date, year, supplier and creator, and keeps the serial unique', function () {
    $gen = app(\App\Services\GsDocumentNumberGenerator::class);
    $on = Carbon::parse('2026-11-28');

    expect($gen::initials('K.T. Corporation'))->toBe('KTC')->and($gen::initials('Nusrat'))->toBe('NUS')->and($gen::initials(null))->toBe('X');

    \App\Support\PurchasingSettings::savePoNumberPattern('{PO}-{FY}/{SUP}-{USER}-{DATE}-{SEQ}');
    DB::transaction(function () use ($gen, $on) {
        expect($gen->nextPo($on, ['supplier' => 'K.T. Corporation', 'user' => 'Shib Shankar Shaha']))->toBe('PO-26-27/KTC-SS-281126-001')
            ->and($gen->nextPo($on, ['supplier' => 'Nusrat', 'user' => 'SCM User']))->toBe('PO-26-27/NUS-SU-281126-002');
    });

    \App\Support\PurchasingSettings::savePoNumberPattern('');
    // Empty setting = the standard format.
    expect($gen->previewPo($on, ['supplier' => 'K.T. Corporation', 'user' => 'Shib Shankar Shaha']))->toBe('NOV-26-KTC-SS-003');

    // The older style is still one pattern away.
    \App\Support\PurchasingSettings::savePoNumberPattern('{PO}-{FY}/{UNIT}-{SEQ}');
    expect($gen->previewPo($on))->toBe('PO-26-27/T-003');
});

it('refuses a PO number pattern with no serial or an unknown part', function () {
    $admin = User::factory()->create()->assignRole(Role::findOrCreate('admin', 'web'));

    $this->actingAs($admin)->post(route('store.purchasing.po.settings.format'), ['po_number_pattern' => '{PO}-{FY}'])->assertSessionHasErrors('po_number_pattern');
    $this->actingAs($admin)->post(route('store.purchasing.po.settings.format'), ['po_number_pattern' => '{PO}-{BOGUS}-{SEQ}'])->assertSessionHasErrors('po_number_pattern');
    $this->actingAs($admin)->post(route('store.purchasing.po.settings.format'), ['po_number_pattern' => '{PO}-{DATE}-{SEQ}'])->assertSessionHasNoErrors();

    expect(\App\Support\PurchasingSettings::poNumberPattern())->toBe('{PO}-{DATE}-{SEQ}');
});

it('saves a supplier typed on a Comparative Statement to the supplier list, and reuses a name already there', function () {
    GeneralStockSupplier::create(['name' => 'KT Corporation', 'is_active' => true]);
    $sheet = gpApproved([['Cable Tie', 10]]);

    $this->actingAs(gpUser())->post(route('store.purchasing.cs.store'), gpPayload($sheet->items, [[100, 90]], [
        'suppliers' => [
            0 => ['key' => '0', 'name' => 'Banani  Trading House', 'phone' => '01711-696211', 'address' => 'Banani, Dhaka'],
            1 => ['key' => '1', 'name' => 'kt corporation', 'phone' => '01329-267052'],
        ],
    ]) + ['action' => 'draft'])->assertSessionHasNoErrors();

    $new = GeneralStockSupplier::where('name', 'Banani Trading House')->first();
    expect($new)->not->toBeNull()->and($new->phone)->toBe('01711-696211')->and($new->address)->toBe('Banani, Dhaka');

    // The existing KT row is reused (not duplicated); its empty phone is filled.
    expect(GeneralStockSupplier::whereRaw('LOWER(name) = ?', ['kt corporation'])->count())->toBe(1)
        ->and(GeneralStockSupplier::where('name', 'KT Corporation')->value('phone'))->toBe('01329-267052');

    $cs = GsComparativeStatement::latest('id')->first();
    expect($cs->suppliers->pluck('general_stock_supplier_id')->filter()->count())->toBe(2);
});

it('lets the purchasing desk add and edit suppliers', function () {
    $scm = gpUser();

    $this->actingAs($scm)->get(route('store.purchasing.suppliers.index'))->assertOk()->assertSee('Add Supplier');

    $this->actingAs($scm)->post(route('store.purchasing.suppliers.store'), ['name' => 'Rahim Traders', 'phone' => '017', 'address' => 'Mirpur'])
        ->assertSessionHasNoErrors();
    $s = GeneralStockSupplier::where('name', 'Rahim Traders')->firstOrFail();

    // The same name, in another case, is refused.
    $this->actingAs($scm)->post(route('store.purchasing.suppliers.store'), ['name' => 'rahim traders'])->assertSessionHasErrors('name');

    $this->actingAs($scm)->put(route('store.purchasing.suppliers.update', $s), ['name' => 'Rahim Traders Ltd', 'phone' => '018', 'is_active' => '0'])
        ->assertSessionHasNoErrors();
    expect($s->fresh()->name)->toBe('Rahim Traders Ltd')->and($s->fresh()->phone)->toBe('018')->and($s->fresh()->is_active)->toBeFalse();

    // Store has no purchasing right here.
    $this->actingAs(gpStoreUser())->get(route('store.purchasing.suppliers.index'))->assertForbidden();
});

it('prints a signer\'s saved signature on the CS once they acted, and Admin can switch it off', function () {
    \Illuminate\Support\Facades\Storage::fake('public');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
    \Illuminate\Support\Facades\Storage::disk('public')->put('signatures/approver.png', $png);

    $cs = gpApprovedCs($cs);
    $cs->approvedBy->forceFill(['signature_path' => 'signatures/approver.png'])->save();
    $admin = gpAdmin();

    // On by default: the approver's image prints above the name.
    $this->actingAs($admin)->get(route('store.purchasing.cs.show', $cs))->assertOk()->assertSee('approver.png', false);

    // The PDF embeds it.
    expect($cs->fresh()->signatureSrc($cs->approvedBy, true))->toStartWith('data:image/png;base64,');

    // Admin turns it off: the name and date still print, the image does not.
    $this->actingAs($admin)->post(route('admin.cs-signatures.update'), ['show_signature' => '0'])->assertSessionHasNoErrors();
    $this->actingAs($admin)->get(route('store.purchasing.cs.show', $cs))->assertOk()
        ->assertDontSee('signatures/approver.png', false)->assertSee('Approver');

    // A person with no saved signature prints as before, and a draft never shows one.
    \App\Support\PurchasingSettings::saveCsShowSignature(true);
    expect($cs->fresh()->signatureSrc($cs->preparedBy))->toBeNull();
    $cs->forceFill(['status' => GsComparativeStatement::STATUS_DRAFT])->save();
    expect($cs->fresh()->signatureSrc($cs->approvedBy))->toBeNull();
});

it('lists CS Signatures under Requisition Setup in the Admin menu', function () {
    $html = $this->actingAs(gpAdmin())->get(route('admin.dashboard'))->assertOk()->getContent();
    $setup = substr($html, strpos($html, 'Requisition Setup'));

    expect(substr_count($setup, route('admin.cs-signatures.edit')))->toBeGreaterThanOrEqual(1)
        ->and(strpos($setup, route('admin.cs-signatures.edit')))->toBeLessThan(strpos($setup, route('store.stock.requisitions.window.edit')));
});

it('downloads the Comparative Statement as Excel, with the chosen price shaded and totals as numbers', function () {
    $sheet = gpApproved([['P/M Needle DBX1-FFG-16', 200], ['O/L Needle DCX27-FFG-16', 300]]);
    $payload = gpPayload($sheet->items, [[88, 85], [140, 145]]);

    test()->actingAs(gpUser(['store.purchase_cs.create'], 'Maker'))->post(route('store.purchasing.cs.store'), $payload + ['action' => 'submit'])->assertSessionHasNoErrors();
    $cs = GsComparativeStatement::latest('id')->firstOrFail();

    $response = test()->actingAs(gpAdmin())->get(route('store.purchasing.cs.excel', $cs))->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('.xlsx');

    ob_start();
    $response->sendContent();
    $bytes = ob_get_clean();
    $file = tempnam(sys_get_temp_dir(), 'cs').'.xlsx';
    file_put_contents($file, $bytes);
    $ws = \PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getActiveSheet();
    unlink($file);

    expect($ws->getCell('B8')->getValue())->toBe('P/M Needle DBX1-FFG-16')
        ->and((float) $ws->getCell('D8')->getValue())->toBe(200.0)
        ->and((float) $ws->getCell('H8')->getValue())->toBe(88.0)
        ->and((float) $ws->getCell('I8')->getValue())->toBe(17600.0);
});

it('gives Store a read-only PO List of issued POs, with items but no edit or delete', function () {
    [$po] = gpIssuedPo();
    $draftCs = gpApprovedCs();
    $this->actingAs(gpUser())->post(route('store.purchasing.po.store', $draftCs));
    $draft = GsPurchaseOrder::where('status', 'draft')->firstOrFail();

    $store = gpStoreUser();

    $this->actingAs($store)->get(route('store.stock.pos.index'))
        ->assertOk()
        ->assertSee($po->po_no)
        ->assertViewHas('orders', fn ($orders) => $orders->pluck('po_no')->all() === [$po->po_no])
        ->assertDontSee('value="DELETE"', false)
        ->assertDontSee('btn-outline-danger', false);

    $this->actingAs($store)->get(route('store.stock.pos.show', $po))
        ->assertOk()
        ->assertSee('T/N DPx5 FFG 18')
        ->assertDontSee('Cancel PO')
        ->assertDontSee('Authorise PO')
        ->assertDontSee('value="DELETE"', false)
        ->assertDontSee('/edit', false);

    $this->actingAs($store)->get(route('store.stock.pos.pdf', $po))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($store)->get(route('store.stock.pos.excel', $po))->assertOk();
    $this->actingAs($store)->get(route('store.stock.pos.pdf', $draft))->assertNotFound();

    // A draft is not an order yet; a user without a Store grant is refused.
    $this->actingAs($store)->get(route('store.stock.pos.show', $draft))->assertNotFound();
    $this->actingAs(User::factory()->create())->get(route('store.stock.pos.index'))->assertForbidden();
});

it('saves PO wordings once, offers them as a dropdown, and starts new POs from the default', function () {
    $maker = gpUser();

    // Save, then mark the second one as default; each kind keeps its own default.
    $a = $this->actingAs($maker)->postJson(route('store.purchasing.po.presets.store'), ['kind' => 'payment', 'body' => "Excluding VAT.\n100% cash"])->assertOk()->json();
    $this->actingAs($maker)->postJson(route('store.purchasing.po.presets.store'), ['kind' => 'payment', 'body' => "Excluding VAT.\nOne month credit"], ['make_default' => true]);
    $b = $this->actingAs($maker)->postJson(route('store.purchasing.po.presets.store'), ['kind' => 'payment', 'body' => 'LC at sight', 'make_default' => true])->assertOk()->json();
    expect($b['presets'])->toHaveCount(3)->and(collect($b['presets'])->where('is_default', true))->toHaveCount(1);

    // The same wording twice is not stored twice; too many lines are refused.
    $this->actingAs($maker)->postJson(route('store.purchasing.po.presets.store'), ['kind' => 'payment', 'body' => 'LC at sight'])->assertOk();
    expect(\App\Models\GsPoTermPreset::where('kind', 'payment')->count())->toBe(3);
    $this->actingAs($maker)->postJson(route('store.purchasing.po.presets.store'), ['kind' => 'delivery', 'body' => "1\n2\n3\n4\n5\n6"])->assertStatus(422);

    // The edit screen offers them; a new PO starts from the default. (A supplier's own payment
    // terms still win for payment, so the default is checked on delivery.)
    $this->actingAs($maker)->postJson(route('store.purchasing.po.presets.store'), ['kind' => 'delivery', 'body' => "Deliver within 7 days\nGoods must match the sample", 'make_default' => true])->assertOk();
    $cs = gpApprovedCs();
    $this->actingAs($maker)->post(route('store.purchasing.po.store', $cs))->assertSessionHasNoErrors();
    $po = GsPurchaseOrder::latest('id')->firstOrFail();
    expect($po->delivery_terms)->toBe("Deliver within 7 days\nGoods must match the sample");
    $this->actingAs($maker)->get(route('store.purchasing.po.edit', $po))->assertOk()->assertSee('data-preset-select', false)->assertSee('LC at sight');

    // A user without PO rights cannot change the list; removing works for the maker.
    $this->actingAs(User::factory()->create())->postJson(route('store.purchasing.po.presets.store'), ['kind' => 'payment', 'body' => 'x'])->assertForbidden();
    $this->actingAs($maker)->deleteJson(route('store.purchasing.po.presets.destroy', $b['selected']))->assertOk();
    expect(\App\Models\GsPoTermPreset::where('kind', 'payment')->count())->toBe(2);
});


it('orders more than the requisition on a PO edit only when Allow more than the requisition is ticked', function () {
    $cs = gpApprovedCs();
    $maker = gpUser();
    $this->actingAs($maker)->post(route('store.purchasing.po.store', $cs));
    $po = GsPurchaseOrder::with('items')->firstOrFail();
    $line = $po->items->first();
    $over = (string) ((float) $line->qty + 1);
    $payload = ['po_date' => '2026-10-25', 'lines' => [$line->id => ['qty' => $over, 'rate' => (string) $line->rate]]];

    $this->actingAs($maker)->get(route('store.purchasing.po.edit', $po))->assertOk()->assertSee('Allow more than the requisition');

    $this->actingAs($maker)->put(route('store.purchasing.po.update', $po), $payload)
        ->assertSessionHasErrors(['lines']);
    expect((float) $line->fresh()->qty)->toBe((float) $line->qty);

    $this->actingAs($maker)->put(route('store.purchasing.po.update', $po), $payload + ['allow_over' => '1'])
        ->assertSessionHasNoErrors();
    expect((float) $line->fresh()->qty)->toBe((float) $over);
});

it('orders only the selected items, keeps the balance of a part-ordered line, and stops when all is ordered', function () {
    $cs = gpApprovedCs();   // 30 and 20, both from KT Corporation
    [$a, $b] = $cs->items->sortBy('sort_order')->values()->all();
    $maker = gpUser();
    $store = route('store.purchasing.po.store', $cs);
    $show = route('store.purchasing.cs.show', $cs);

    // Nothing selected is refused, never read as "order everything".
    $this->actingAs($maker)->from($show)->post(route('store.purchasing.po.preview', $cs), ['selected_only' => 1])->assertSessionHasErrors('cs');
    $this->post($store, ['selected_only' => 1])->assertRedirect($show)->assertSessionHasErrors('cs');
    expect(GsPurchaseOrder::count())->toBe(0);

    // Preview 10 of the 30, then generate exactly that. The back link keeps the ticks.
    $pick = ['selected_only' => 1, 'basis' => 'chosen', 'qty' => [$a->id => '10']];
    $preview = $this->post(route('store.purchasing.po.preview', $cs), $pick)->assertOk()->assertSee($a->item_name)->assertDontSee($b->item_name);
    expect($this->get($show.'?pick=1')->assertOk()->viewData('picked'))->toBe([$a->id => '10']);
    $pick['stamp'] = $preview->viewData('carry')['stamp'];
    $this->post($store, $pick)->assertSessionHasNoErrors();

    $po = GsPurchaseOrder::with('items')->sole();
    expect($po->items)->toHaveCount(1)->and((float) $po->items[0]->qty)->toBe(10.0)->and((float) $po->total_amount)->toBe(850.0);

    // A second press of Generate does not order the balance.
    $this->post($store, $pick)->assertRedirect($show)->assertSessionHasErrors('cs');
    expect(GsPurchaseOrder::count())->toBe(1);

    $service = app(\App\Services\PurchaseOrderService::class);
    $left = $service->pendingLines($cs->fresh(), 'chosen')->pluck('remaining_qty', 'id')->all();
    expect($left)->toBe([$a->id => 20.0, $b->id => 20.0])->and($service->progress($cs->fresh())['done'])->toBe(0);
    $this->get($show)->assertOk()->assertSee('0 of 2 items ordered')->assertSee($po->po_no);

    // Not more than the balance; the balance itself is fine, on a second PO.
    $this->post($store, ['selected_only' => 1, 'qty' => [$a->id => '21']])->assertSessionHasErrors('cs');
    $this->post($store, ['selected_only' => 1, 'qty' => [$a->id => '20']])->assertSessionHasNoErrors();
    expect($service->progress($cs->fresh())['done'])->toBe(1);

    $this->post($store, ['selected_only' => 1, 'qty' => [$b->id => '20']])->assertSessionHasNoErrors();
    $this->get($show)->assertOk()->assertSee('2 of 2 items ordered')->assertDontSee('Preview Purchase Order');

    // Cancelling the first PO gives back only its 10.
    $service->cancel($po, 'Not needed');
    expect($service->pendingLines($cs->fresh(), 'chosen')->pluck('remaining_qty', 'id')->all())->toBe([$a->id => 10.0]);
});

it('removes an item from a draft PO and gives it back to the statement, but not the last item nor after check', function () {
    $cs = gpApprovedCs();
    $maker = gpUser();
    $this->actingAs($maker)->post(route('store.purchasing.po.store', $cs));
    $po = GsPurchaseOrder::with('items')->sole();
    [$one, $two] = $po->items->all();
    $row = fn ($l, $remove) => ['qty' => (string) (float) $l->qty, 'rate' => (string) (float) $l->rate, 'remove' => $remove];
    $url = route('store.purchasing.po.update', $po);

    $this->get(route('store.purchasing.po.edit', $po))->assertOk()->assertSee('Remove Item');
    $this->put($url, ['po_date' => '2026-10-25', 'lines' => [$one->id => $row($one, 1), $two->id => $row($two, 1)]])->assertSessionHasErrors('lines');
    expect($po->items()->count())->toBe(2);

    $this->put($url, ['po_date' => '2026-10-25', 'lines' => [$one->id => $row($one, 1), $two->id => $row($two, 0)]])->assertSessionHasNoErrors();
    $po->refresh()->load('items');
    expect($po->items->pluck('id')->all())->toBe([$two->id])->and((float) $po->total_amount)->toBe((float) $two->amount)
        ->and(app(\App\Services\PurchaseOrderService::class)->pendingLines($cs->fresh(), 'chosen')->pluck('id')->all())->toBe([$one->gs_cs_item_id]);

    // Reducing the other line leaves its balance pending; the statement itself is untouched.
    $was = (float) $two->qty;
    $this->put($url, ['po_date' => '2026-10-25', 'lines' => [$two->id => ['qty' => (string) ($was - 5), 'rate' => (string) (float) $two->rate]]])->assertSessionHasNoErrors();
    $service = app(\App\Services\PurchaseOrderService::class);
    expect($service->pendingLines($cs->fresh(), 'chosen')->firstWhere('id', $two->gs_cs_item_id)->remaining_qty)->toBe(5.0)
        ->and($service->approvedByLine($po->fresh('items'))[$two->id])->toBe(['qty' => $was, 'rate' => (float) $two->rate, 'room' => $was])
        ->and($cs->fresh()->status)->toBe('approved');
    $this->get(route('store.purchasing.po.edit', $po))->assertOk()->assertSee('Approved on CS')->assertDontSee('Pending items from');

    $po->forceFill(['status' => GsPurchaseOrder::STATUS_CHECKED])->save();
    $this->put($url, ['po_date' => '2026-10-25', 'amend_reason' => 'Try', 'lines' => [$two->id => $row($two, 1)]])->assertSessionHasErrors('lines');
    $this->get(route('store.purchasing.po.edit', $po))->assertOk()->assertDontSee('[remove]"', false);
});
