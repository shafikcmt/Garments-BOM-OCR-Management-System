<?php

use App\Models\IndentSection;
use App\Models\PurchaseRequisition;
use App\Models\RequisitionSignatureBlock;
use App\Models\StockItem;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Two kinds of requisition (owner, 2026-11-02):
 *
 *   Monthly     Prepared → Head → Received by Store → merged into the month's
 *               Final Requisition → Store Head → Finance → Operation Head.
 *   Individual  Prepared → Head → Received by Store → Finance & Commercial
 *               Head → Operation Head. Never merged.
 *
 * HR Audit is in neither chain.
 *
 * In-memory sqlite. No real record touched.
 */
beforeEach(function () {
    $this->approvers = requisitionApprovers();
});

function indUser(string $role, array $permissions = [], array $attributes = []): User
{
    $user = User::factory()->create($attributes)->assignRole(Role::findOrCreate($role, 'web'));

    foreach (array_merge(['store.requisition.view'], $permissions) as $p) {
        $user->givePermissionTo(Permission::findOrCreate($p, 'web'));
    }

    return $user;
}

/** @return array{0: User, 1: User} head and raiser of a production section */
function indRaiser(): array
{
    $head = indUser('production', [], ['name' => 'Cutting Head']);
    $section = IndentSection::create(['name' => 'Cutting', 'department_key' => 'production', 'head_user_id' => $head->id, 'is_active' => true]);

    return [$head, indUser('production', ['store.requisition.create'], ['name' => 'Cutting Raiser', 'requisition_section_id' => $section->id])];
}

function indRaise(User $user, string $type): PurchaseRequisition
{
    $item = StockItem::firstOrCreate(['name' => 'Machine Oil'], ['uom' => 'Ltr', 'is_active' => true]);

    test()->actingAs($user)->post(route('store.stock.requisitions.store'), [
        'action' => 'submit', 'mode' => PurchaseRequisition::MODE_MULTI, 'requisition_date' => '2026-10-05',
        'requisition_type' => $type,
        'items' => [['stock_item_id' => $item->id, 'qty_requested' => 5]],
    ])->assertSessionHasNoErrors()->assertRedirect();

    return PurchaseRequisition::latest('id')->firstOrFail();
}

function indApprove(User $user, PurchaseRequisition $sheet)
{
    return test()->actingAs($user)->post(route('store.stock.requisitions.stage-approve', $sheet));
}

it('has the Individual boxes: Prepared, Head, Store, Finance, Operation', function () {
    expect(RequisitionSignatureBlock::query()->forLevel('individual')->pluck('title')->all())
        ->toBe(['Requesting Department', 'Department Head', 'Store', 'Finance & Commercial Head', 'Operation Head'])
        ->and(RequisitionSignatureBlock::query()->forLevel('individual')->get()->last()->stamp_source)->toBe('approved');
});

it('takes an individual sheet through head, Received by Store, Finance and Operation — and never merges it', function () {
    [$head, $raiser] = indRaiser();
    $sheet = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);

    expect($sheet->isIndividual())->toBeTrue()
        ->and($sheet->stages()->orderBy('sequence')->pluck('assignee_type')->all())
        ->toBe(['requester', 'department_head', 'store_team', 'user', 'user']);

    indApprove($head, $sheet)->assertSessionHasNoErrors();

    // The Store's step is Received, by any Store user — and the sheet carries on.
    indApprove(indUser('store', [], ['name' => 'Store Clerk']), $sheet)->assertSessionHasNoErrors();
    $sheet->refresh();
    expect($sheet->status)->toBe(PurchaseRequisition::STATUS_STORE_REVIEWED)
        ->and($sheet->isReadyToMerge())->toBeFalse()
        ->and($sheet->progressLabel())->toBe('With Finance & Commercial Head')
        ->and(PurchaseRequisition::readyToMerge()->count())->toBe(0);

    indApprove($this->approvers['finance'], $sheet)->assertSessionHasNoErrors();
    expect($sheet->fresh()->status)->not->toBe(PurchaseRequisition::STATUS_APPROVED);

    indApprove($this->approvers['operation'], $sheet)->assertSessionHasNoErrors();
    $sheet->refresh();
    expect($sheet->status)->toBe(PurchaseRequisition::STATUS_APPROVED)
        ->and($sheet->merged_into_id)->toBeNull()
        ->and($sheet->progressLabel())->toBe('Approved');
});

it('refuses to merge an individual sheet', function () {
    [$head, $raiser] = indRaiser();
    $sheet = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);
    indApprove($head, $sheet);
    indApprove(indUser('store'), $sheet);

    $clerk = indUser('store', ['store.requisition.create']);
    $this->actingAs($clerk)->post(route('store.stock.requisitions.merge'), ['ids' => [$sheet->id]])
        ->assertSessionHasErrors('ids');
});

it('keeps a monthly sheet exactly as before: Received, then waits to be merged', function () {
    [$head, $raiser] = indRaiser();
    $sheet = indRaise($raiser, PurchaseRequisition::TYPE_MONTHLY);

    expect($sheet->isIndividual())->toBeFalse()
        ->and($sheet->stages()->count())->toBe(3);

    indApprove($head, $sheet);
    indApprove(indUser('store'), $sheet);

    expect($sheet->fresh()->isReadyToMerge())->toBeTrue();
});

it('shows stock figures on an individual or monthly sheet to the Store only', function () {
    [$head, $raiser] = indRaiser();
    $sheet = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);
    $sheet->items()->update(['stock_in_hand_snapshot' => 987, 'safety_stock_snapshot' => 12]);

    $this->actingAs($raiser)->get(route('store.stock.requisitions.show', $sheet))->assertOk()->assertDontSee('987');
    $this->actingAs($head)->get(route('store.stock.requisitions.show', $sheet))->assertOk()->assertDontSee('987');

    // Once it has reached the Store, the Store reads the stock.
    indApprove($head, $sheet)->assertSessionHasNoErrors();
    $store = indUser('store', [], ['name' => 'Store Clerk']);
    $this->actingAs($store)->get(route('store.stock.requisitions.show', $sheet))->assertOk()->assertSee('987');

    $monthly = indRaise($raiser, PurchaseRequisition::TYPE_MONTHLY);
    $monthly->items()->update(['stock_in_hand_snapshot' => 654]);
    $this->actingAs($raiser)->get(route('store.stock.requisitions.show', $monthly))->assertOk()->assertDontSee('654');
});

it('offers a department user both new-requisition buttons and opens the individual form', function () {
    [, $raiser] = indRaiser();

    $this->actingAs($raiser)->get(route('store.stock.requisitions.index'))
        ->assertOk()->assertSee('New Monthly Requisition')->assertSee('New Individual Requisition');

    $this->actingAs($raiser)->get(route('store.stock.requisitions.create', ['type' => 'individual']))
        ->assertOk()->assertSee('New Individual Requisition')->assertSee('value="individual"', false);
});

it('shows the kind on every department sheet and filters the list by it', function () {
    [, $raiser] = indRaiser();
    $monthly = indRaise($raiser, PurchaseRequisition::TYPE_MONTHLY);
    $individual = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);

    expect($monthly->requisition_type)->toBe('monthly')->and($individual->requisition_type)->toBe('individual');

    $this->actingAs($raiser)->get(route('store.stock.requisitions.index'))
        ->assertOk()->assertSee($monthly->requisition_no)->assertSee($individual->requisition_no)
        ->assertSee('Monthly')->assertSee('Individual');

    $this->actingAs($raiser)->get(route('store.stock.requisitions.index', ['type' => 'individual']))
        ->assertOk()->assertSee($individual->requisition_no)->assertDontSee($monthly->requisition_no);
});

it('splits the Category Summary into monthly and individual sheets', function () {
    $this->travelTo('2026-10-20');
    [$head, $raiser] = indRaiser();
    $monthly = indRaise($raiser, PurchaseRequisition::TYPE_MONTHLY);
    $individual = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);
    // Both are counted once their head has checked them.
    indApprove($head, $monthly);
    indApprove($head, $individual);
    $monthly->items()->update(['amount' => 100]);
    $individual->items()->update(['amount' => 40]);

    $kinds = app(\App\Services\CategorySummary::class)->build(\Illuminate\Support\Carbon::parse('2026-10-01'))['kinds'];
    expect($kinds['monthly']['requisitions'])->toBe(1)->and($kinds['monthly']['amount'])->toBe(100.0)
        ->and($kinds['individual']['requisitions'])->toBe(1)->and($kinds['individual']['amount'])->toBe(40.0);

    $admin = indUser('admin');
    $this->actingAs($admin)->get(route('store.stock.requisitions.category-summary', ['month' => '2026-10']))
        ->assertOk()->assertSee('Individual requisitions')->assertSee('Monthly requisitions');
    $this->actingAs($admin)->get(route('store.stock.requisitions.category-summary.excel', ['month' => '2026-10']))->assertOk();
    $this->actingAs($admin)->get(route('store.stock.requisitions.category-summary.pdf', ['month' => '2026-10']))->assertOk();
});

it('takes a requisition of over a hundred lines posted as one JSON field', function () {
    // PHP drops variables past max_input_vars (1000); the form packs the lines
    // so a Final-sized requisition (and the Submit button's value) always arrives.
    [, $raiser] = indRaiser();
    $lines = [];
    foreach (range(1, 150) as $n) {
        $item = StockItem::create(['name' => 'Item '.$n, 'uom' => 'Pcs', 'is_active' => true]);
        $lines[] = ['stock_item_id' => $item->id, 'qty_requested' => $n, 'remarks' => 'r'.$n];
    }

    $this->actingAs($raiser)->post(route('store.stock.requisitions.store'), [
        'action' => 'submit', 'mode' => PurchaseRequisition::MODE_MULTI, 'requisition_date' => '2026-10-05',
        'items_json' => json_encode($lines),
    ])->assertSessionHasNoErrors()->assertRedirect();

    $sheet = PurchaseRequisition::latest('id')->firstOrFail();
    expect($sheet->status)->toBe(PurchaseRequisition::STATUS_SUBMITTED)
        ->and($sheet->items()->count())->toBe(150)
        ->and((float) $sheet->items()->sum('qty_requested'))->toBe(11325.0);
});

it('lets the Store Head prepare a Final Requisition: their own Store Head step is approved at submit', function () {
    $plan = collect(app(\App\Services\RequisitionWorkflow::class)->plan('final', $this->approvers['store_head'], null, null));
    $storeHeadStage = $plan->first(fn ($s) => $s['assignee_type'] === 'store_head');

    expect($storeHeadStage['self_approved'])->toBeTrue()
        ->and($storeHeadStage['problem'])->toBeNull()
        // Finance and Operation still need someone else.
        ->and($plan->pluck('problem')->filter()->all())->toBe([]);

    // A different Store user preparing it: the Store Head still approves.
    $other = collect(app(\App\Services\RequisitionWorkflow::class)->plan('final', indUser('store'), null, null))
        ->first(fn ($s) => $s['assignee_type'] === 'store_head');
    expect($other['self_approved'])->toBeFalse();
});

it('splits the Requested queue and the main list into Monthly and Individual tabs', function () {
    [$head, $raiser] = indRaiser();
    $monthly = indRaise($raiser, PurchaseRequisition::TYPE_MONTHLY);
    $individual = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);
    // The Requested queue holds only what the head has sent on to the Store.
    indApprove($head, $monthly);
    indApprove($head, $individual);
    $clerk = indUser('store', ['store.requisition.create']);

    foreach (['store.stock.requisitions.requested', 'store.stock.requisitions.index'] as $route) {
        // All months: the Requested queue opens on the current month.
        $this->actingAs($clerk)->get(route($route, ['month' => '']))
            ->assertOk()->assertSee($monthly->requisition_no)->assertSee($individual->requisition_no)->assertSee('Individual');

        $this->actingAs($clerk)->get(route($route, ['type' => 'individual', 'month' => '']))
            ->assertOk()->assertSee($individual->requisition_no)->assertDontSee($monthly->requisition_no);

        $this->actingAs($clerk)->get(route($route, ['type' => 'monthly', 'month' => '']))
            ->assertOk()->assertSee($monthly->requisition_no)->assertDontSee($individual->requisition_no);
    }
});

it('does not add Safety Stock to To Be Procured on an Individual requisition', function () {
    [$head, $raiser] = indRaiser();
    StockItem::create(['name' => 'Machine Oil', 'uom' => 'Ltr', 'is_active' => true, 'safety_stock_qty' => 5]);

    $monthly = indRaise($raiser, PurchaseRequisition::TYPE_MONTHLY)->items()->firstOrFail();
    $individual = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL)->items()->firstOrFail();

    expect((float) $monthly->safety_stock_snapshot)->toBe(5.0)
        ->and((float) $monthly->to_be_procured_qty)->toBe(10.0)       // 5 requested + 5 safety
        ->and((float) $individual->safety_stock_snapshot)->toBe(5.0)  // still shown
        ->and((float) $individual->to_be_procured_qty)->toBe(5.0);    // but not added
});

it('offers a Print button that loads the same PDF inline', function () {
    [$head, $raiser] = indRaiser();
    $sheet = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);

    $this->actingAs($raiser)->get(route('store.stock.requisitions.show', $sheet))
        ->assertOk()->assertSee('data-print-pdf', false);

    $response = $this->actingAs($raiser)->get(route('store.stock.requisitions.pdf', $sheet))->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('inline');
});

it('opens the requisition PDF in a new tab instead of downloading it', function () {
    [$head, $raiser] = indRaiser();
    $sheet = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);
    $link = 'href="'.route('store.stock.requisitions.pdf', $sheet).'" target="_blank"';

    $this->actingAs($raiser)->get(route('store.stock.requisitions.show', $sheet))
        ->assertOk()->assertSee($link, false);

    $this->actingAs($head)->get(route('store.stock.requisitions.department-review'))
        ->assertOk()->assertSee($link, false);
});

it('lists Raised By (the account) first, then Requested By (the head)', function () {
    [$head, $raiser] = indRaiser();
    $sheet = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);

    expect($sheet->requestedByName())->toBe('Cutting Head');

    $this->actingAs($raiser)->get(route('store.stock.requisitions.index'))
        ->assertOk()
        ->assertSeeInOrder(['Raised By', 'Requested By', $sheet->requisition_no, 'Cutting Raiser', 'Cutting Head']);
});

it('updates Stock in Hand and To Be Procured when the Store receives the sheet', function () {
    [$head, $raiser] = indRaiser();
    $item = StockItem::create(['name' => 'Machine Oil', 'uom' => 'Ltr', 'is_active' => true]);
    \App\Models\StockPurchase::create(['stock_item_id' => $item->id, 'purchase_date' => now()->startOfMonth()->toDateString(),
        'rcv_date' => now()->startOfMonth()->toDateString(), 'qty' => 9, 'unit_price' => 100]);

    // Raised today with 9 on the shelf: 5 asked, nothing to buy.
    test()->actingAs($raiser)->post(route('store.stock.requisitions.store'), [
        'action' => 'submit', 'mode' => PurchaseRequisition::MODE_MULTI, 'requisition_date' => now()->toDateString(),
        'requisition_type' => 'individual',
        'items' => [['stock_item_id' => $item->id, 'qty_requested' => 5]],
    ])->assertSessionHasNoErrors();
    $sheet = PurchaseRequisition::latest('id')->firstOrFail();
    $line = $sheet->items()->firstOrFail();
    expect((float) $line->stock_in_hand_snapshot)->toBe(9.0)->and((float) $line->to_be_procured_qty)->toBe(0.0);

    // The stock is issued before the Store takes the sheet.
    \Illuminate\Support\Facades\DB::table('stock_issues')->insert([
        'stock_item_id' => $item->id, 'is_stock_item' => true, 'issue_date' => now()->toDateString(), 'qty' => 9,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    indApprove($head, $sheet)->assertSessionHasNoErrors();
    expect((float) $line->fresh()->stock_in_hand_snapshot)->toBe(9.0); // the head's step changes nothing

    indApprove(indUser('store', [], ['name' => 'Store Clerk']), $sheet)->assertSessionHasNoErrors();
    $line->refresh();
    expect((float) $line->stock_in_hand_snapshot)->toBe(0.0)
        ->and((float) $line->to_be_procured_qty)->toBe(5.0)
        ->and((float) $line->amount)->toBe(500.0);
});

it('merges individual requisitions of one section at the Store step into the oldest', function () {
    [$head, $raiser] = indRaiser();
    $oil = StockItem::create(['name' => 'Machine Oil', 'uom' => 'Ltr', 'is_active' => true]);
    $tape = StockItem::create(['name' => 'Tape', 'uom' => 'Roll', 'is_active' => true]);

    $raise = function (array $lines) use ($raiser) {
        test()->actingAs($raiser)->post(route('store.stock.requisitions.store'), [
            'action' => 'submit', 'mode' => PurchaseRequisition::MODE_MULTI, 'requisition_date' => '2026-10-05',
            'requisition_type' => 'individual', 'items' => $lines,
        ])->assertSessionHasNoErrors();

        return PurchaseRequisition::latest('id')->firstOrFail();
    };
    $first = $raise([['stock_item_id' => $oil->id, 'qty_requested' => 5]]);
    $second = $raise([['stock_item_id' => $oil->id, 'qty_requested' => 3], ['stock_item_id' => $tape->id, 'qty_requested' => 2]]);
    indApprove($head, $first);
    indApprove($head, $second);

    // A Store user without the merge right sees no merge, and is refused if they try.
    $clerk = indUser('store', [], ['name' => 'Store Clerk']);
    $this->actingAs($clerk)->get(route('store.stock.requisitions.my-approvals'))
        ->assertOk()->assertDontSee('mergeIndividualForm', false);
    $this->actingAs($clerk)->post(route('store.stock.requisitions.merge-individual'), ['ids' => [$first->id, $second->id]])
        ->assertSessionHasErrors(['ids' => 'Only a Store user who may merge requisitions can merge individual requisitions.']);

    // The Store Head (Admin > Departments) does.
    $store = $this->approvers['store_head']->assignRole(Role::findOrCreate('store', 'web'));
    $this->actingAs($store)->get(route('store.stock.requisitions.my-approvals'))
        ->assertOk()->assertSee('mergeIndividualForm', false)->assertSee('Merge Individual');

    $this->actingAs($store)->post(route('store.stock.requisitions.merge-individual'), ['ids' => [$first->id, $second->id]])
        ->assertSessionHasNoErrors()->assertRedirect(route('store.stock.requisitions.show', $first));

    $first->refresh();
    $second->refresh();
    expect($first->items()->orderBy('id')->get()->mapWithKeys(fn ($l) => [$l->stockItem->name => (float) $l->qty_requested])->all())
        ->toBe(['Machine Oil' => 8.0, 'Tape' => 2.0])
        ->and($second->merged_into_id)->toBe($first->id)
        ->and($second->progressLabel())->toBe('Merged')
        ->and($first->mergedSources->pluck('id')->all())->toBe([$second->id]);

    // Only the kept sheet still waits at the Store; it carries on as before.
    $waiting = app(\App\Services\RequisitionWorkflow::class)->waitingFor($store)->pluck('id')->all();
    expect($waiting)->toBe([$first->id]);
    indApprove($store, $first)->assertSessionHasNoErrors();
    expect($first->fresh()->progressLabel())->toBe('With Finance & Commercial Head');
});

it('merges individual requisitions of different sections, each line keeping its section', function () {
    [$head, $raiser] = indRaiser();
    $otherHead = indUser('production', [], ['name' => 'Sewing Head']);
    $sewing = IndentSection::create(['name' => 'Sewing', 'department_key' => 'production', 'head_user_id' => $otherHead->id, 'is_active' => true]);
    $sewer = indUser('production', ['store.requisition.create'], ['name' => 'Sewing Raiser', 'requisition_section_id' => $sewing->id]);

    $a = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);
    $b = indRaise($sewer, PurchaseRequisition::TYPE_INDIVIDUAL);
    indApprove($head, $a);
    indApprove($otherHead, $b);

    $store = $this->approvers['store_head']->assignRole(Role::findOrCreate('store', 'web'));
    $this->actingAs($store)->post(route('store.stock.requisitions.merge-individual'), ['ids' => [$a->id, $b->id]])
        ->assertSessionHasNoErrors();
    expect($b->fresh()->merged_into_id)->toBe($a->id)
        // One item asked by both sections: one line, both sections named.
        ->and($a->fresh()->items()->pluck('user_dept')->implode(' '))->toContain('Cutting')->toContain('Sewing');
});

it('lets a Store Admin (Department Admin on the Store) merge individual requisitions too', function () {
    [$head, $raiser] = indRaiser();
    $a = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);
    $b = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);
    indApprove($head, $a);
    indApprove($head, $b);

    $storeAdmin = indUser('store', [], ['name' => 'Store Admin', 'is_department_admin' => true]);
    expect(PurchaseRequisition::isStoreHead($storeAdmin))->toBeFalse()
        ->and(PurchaseRequisition::canMergeIndividual($storeAdmin))->toBeTrue();

    $this->actingAs($storeAdmin)->get(route('store.stock.requisitions.my-approvals'))
        ->assertOk()->assertSee('Merge Individual');
    $this->actingAs($storeAdmin)->post(route('store.stock.requisitions.merge-individual'), ['ids' => [$a->id, $b->id]])
        ->assertSessionHasNoErrors();

    expect($b->fresh()->merged_into_id)->toBe($a->id);
});

it('lists individual sheets under Ready to Merge on Requested, and merges them there', function () {
    [$head, $raiser] = indRaiser();
    $make = function () use ($raiser) {
        test()->actingAs($raiser)->post(route('store.stock.requisitions.store'), [
            'action' => 'submit', 'mode' => PurchaseRequisition::MODE_MULTI, 'requisition_date' => now()->toDateString(),
            'requisition_type' => 'individual',
            'items' => [['stock_item_id' => StockItem::firstOrCreate(['name' => 'Machine Oil'], ['uom' => 'Ltr', 'is_active' => true])->id, 'qty_requested' => 2]],
        ])->assertSessionHasNoErrors();

        return PurchaseRequisition::latest('id')->firstOrFail();
    };
    $a = $make();
    $b = $make();
    indApprove($head, $a);
    indApprove($head, $b);

    $storeHead = $this->approvers['store_head']->assignRole(Role::findOrCreate('store', 'web'));
    $this->actingAs($storeHead)->get(route('store.stock.requisitions.requested', ['ready' => 1]))
        ->assertOk()
        ->assertSee($a->requisition_no)->assertSee($b->requisition_no)
        ->assertSee('mergeIndividualForm', false)->assertSee('Merge Individual');

    $this->actingAs($storeHead)->post(route('store.stock.requisitions.merge-individual'), ['ids' => [$a->id, $b->id]])
        ->assertSessionHasNoErrors();
    expect($b->fresh()->merged_into_id)->toBe($a->id);
});

it('lets every merge user merge individual sheets, but only those waiting for them', function () {
    [$head, $raiser] = indRaiser();
    $a = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);
    $b = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);
    $clerk = indUser('store', ['store.requisition.create'], ['name' => 'Merge Clerk']);
    $ready = fn () => $this->actingAs($clerk)->get(route('store.stock.requisitions.my-approvals', ['ready' => 1]))->assertOk();

    // The tab is there with nothing in it, and says when something comes.
    $ready()->assertSee('Ready to Merge')->assertSee('Nothing is ready to merge')->assertSee('comes here by itself');
    $this->actingAs($clerk)->get(route('store.stock.requisitions.my-approvals', ['tab' => 'done']))->assertOk()->assertSee('Ready to Merge');

    // One alone has nothing to join.
    indApprove($head, $a);
    $ready()->assertDontSee('mergeIndividualForm', false)->assertSee('Nothing is ready to merge');

    indApprove($head, $b);
    $ready()->assertSee('mergeIndividualForm', false)->assertSee('Select all');
    $this->actingAs($clerk)->post(route('store.stock.requisitions.merge-individual'), ['ids' => [$a->id, $b->id]])->assertSessionHasNoErrors();
    expect($b->fresh()->merged_into_id)->toBe($a->id);

    // Received, it is with Finance: too late to merge.
    $c = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);
    indApprove($head, $c);
    indApprove($clerk, $a)->assertSessionHasNoErrors();
    $this->actingAs($clerk)->post(route('store.stock.requisitions.merge-individual'), ['ids' => [$a->id, $c->id]])->assertSessionHasErrors('ids');
});

it('opens the Requested queue on all months, so older work is not hidden, and the history view on the current month', function () {
    [$head, $raiser] = indRaiser();
    $old = indRaise($raiser, PurchaseRequisition::TYPE_MONTHLY);   // dated 2026-10-05
    indApprove($head, $old);
    $store = indUser('store');
    $row = 'text-slate-900">'.$old->requisition_no;

    // What still needs the Store (here: waiting for Received) is shown whatever month it is from.
    $this->actingAs($store)->get(route('store.stock.requisitions.requested'))
        ->assertOk()->assertSee($row, false)->assertSee('name="month" value=""', false);

    // Everything sent to Store opens on the current month; a month can be chosen.
    $this->actingAs($store)->get(route('store.stock.requisitions.requested', ['scope' => 'all']))
        ->assertOk()->assertDontSee($row, false)
        ->assertSee('name="month" value="'.now('Asia/Dhaka')->format('Y-m').'"', false);
    $this->actingAs($store)->get(route('store.stock.requisitions.requested', ['scope' => 'all', 'month' => '']))
        ->assertOk()->assertSee($row, false);
});

it('shows last month\'s received sheets under Ready to Merge and offers the merge, in the next month', function () {
    [$head, $raiser] = indRaiser();
    $sheet = indRaise($raiser, PurchaseRequisition::TYPE_MONTHLY);   // dated 2026-10-05
    indApprove($head, $sheet);
    $clerk = indUser('store', ['store.requisition.create', 'store.requisition.final'], ['name' => 'Store Clerk']);
    indApprove($clerk, $sheet)->assertSessionHasNoErrors();         // received: ready to merge
    expect($sheet->fresh()->isReadyToMerge())->toBeTrue();

    $row = 'text-slate-900">'.$sheet->requisition_no;

    foreach ([route('store.stock.requisitions.requested'), route('store.stock.requisitions.requested', ['ready' => 1])] as $url) {
        $this->actingAs($clerk)->get($url)->assertOk()
            ->assertSee($row, false)
            ->assertSee('data-merge-row', false)       // the tick box
            ->assertSee('Merge into Final Requisition');
    }
});

it('counts on the Requested badge only sheets waiting at the Store step', function () {
    [$head, $raiser] = indRaiser();
    $sheet = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);

    // Still with the department head: not the Store's yet.
    expect(PurchaseRequisition::awaitingStore()->count())->toBe(0);

    indApprove($head, $sheet)->assertSessionHasNoErrors();
    expect(PurchaseRequisition::awaitingStore()->count())->toBe(1);

    $store = indUser('store', ['store.requisition.create'], ['name' => 'Store Clerk']);
    $this->actingAs($store)->get(route('store.stock.requisitions.requested', ['month' => '']))
        ->assertOk()->assertSee('bg-primary-subtle text-primary ms-1">1<', false);

    indApprove($store, $sheet)->assertSessionHasNoErrors();
    expect(PurchaseRequisition::awaitingStore()->count())->toBe(0);
});

it('does not count a Final Requisition with a later approver on the Requested badge', function () {
    [$head, $raiser] = indRaiser();
    $sheet = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);
    indApprove($head, $sheet)->assertSessionHasNoErrors();

    // The same submitted sheet, but as a Final Requisition: not a request to the Store.
    $sheet->forceFill(['level' => PurchaseRequisition::LEVEL_FINAL])->save();

    expect(PurchaseRequisition::awaitingStore()->count())->toBe(0);
});

it('keeps Stock in Hand live on a sheet until the Store receives it', function () {
    [$head, $raiser] = indRaiser();
    $item = StockItem::create(['name' => 'Gel Pen', 'uom' => 'Piece', 'is_active' => true]);
    $day = now()->startOfMonth()->toDateString();
    \App\Models\StockPurchase::create(['stock_item_id' => $item->id, 'purchase_date' => $day, 'rcv_date' => $day, 'qty' => 34, 'unit_price' => 10]);

    test()->actingAs($raiser)->post(route('store.stock.requisitions.store'), [
        'action' => 'submit', 'mode' => PurchaseRequisition::MODE_MULTI, 'requisition_date' => now()->toDateString(),
        'requisition_type' => 'individual',
        'items' => [['stock_item_id' => $item->id, 'qty_requested' => 120]],
    ])->assertSessionHasNoErrors();
    $sheet = PurchaseRequisition::latest('id')->firstOrFail();
    $line = $sheet->items()->firstOrFail();
    expect((float) $line->stock_in_hand_snapshot)->toBe(34.0)->and((float) $line->to_be_procured_qty)->toBe(86.0);

    // Issued while the sheet waits for its head: the sheet follows the shelf.
    $issue = \App\Models\StockIssue::create(['stock_item_id' => $item->id, 'issue_date' => now()->toDateString(), 'qty' => 8]);
    $line->refresh();
    expect((float) $line->stock_in_hand_snapshot)->toBe(26.0)
        ->and((float) $line->to_be_procured_qty)->toBe(94.0)
        ->and((float) $line->amount)->toBe(94.0 * (float) $line->rate_appx);

    // Received in, then the issue corrected: still live before the Store step.
    \App\Models\StockPurchase::create(['stock_item_id' => $item->id, 'purchase_date' => $day, 'rcv_date' => $day, 'qty' => 10, 'unit_price' => 10]);
    $issue->delete();
    expect((float) $line->fresh()->stock_in_hand_snapshot)->toBe(44.0);

    indApprove($head, $sheet)->assertSessionHasNoErrors();
    indApprove(indUser('store', [], ['name' => 'Store Clerk']), $sheet)->assertSessionHasNoErrors();
    expect($sheet->fresh()->status)->toBe(PurchaseRequisition::STATUS_STORE_REVIEWED);

    // After Received by Store the figures stay as the Store took them.
    \App\Models\StockIssue::create(['stock_item_id' => $item->id, 'issue_date' => now()->toDateString(), 'qty' => 40]);
    expect((float) $line->fresh()->stock_in_hand_snapshot)->toBe(44.0);

    $this->actingAs($raiser)->get(route('store.stock.requisitions.show', $sheet))->assertOk()
        ->assertSee('frozen when this requisition was raised');
});

it('applies a removed signature box to sheets already on their way, keeping what is signed', function () {
    [$head, $raiser] = indRaiser();
    $sheet = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);
    indApprove($head, $sheet)->assertSessionHasNoErrors();
    indApprove(indUser('store', [], ['name' => 'Store Clerk']), $sheet)->assertSessionHasNoErrors();
    expect($sheet->fresh()->progressLabel())->toBe('With Finance & Commercial Head');

    // Admin removes the Finance & Commercial Head box from the Individual level.
    RequisitionSignatureBlock::query()->forLevel('individual')->where('title', 'Finance & Commercial Head')->delete();
    RequisitionSignatureBlock::query()->forLevel('individual')->get()->values()
        ->each(fn ($b, $i) => $b->forceFill(['sequence' => $i + 1])->save());

    expect(app(\App\Services\RequisitionWorkflow::class)->syncOpenSheets(['individual']))->toBe(1);

    $sheet->refresh();
    $boxes = app(\App\Services\RequisitionSignatureResolver::class)->forRequisition($sheet);
    expect(collect($boxes)->pluck('title')->all())
        ->toBe(['', 'Department Head', 'Store', 'Operation Head'])
        ->and($sheet->progressLabel())->toBe('With Operation Head')
        // Signed boxes keep their names.
        ->and($boxes[1]['name'])->toBe('Cutting Head')
        ->and($boxes[2]['name'])->toBe('Store Clerk');

    // Saving again changes nothing, and the Operation Head approves it.
    expect(app(\App\Services\RequisitionWorkflow::class)->syncOpenSheets(['individual']))->toBe(0);
    indApprove($this->approvers['operation'], $sheet)->assertSessionHasNoErrors();
    expect($sheet->fresh()->status)->toBe(PurchaseRequisition::STATUS_APPROVED);
});

it('lets the head the sheet waits for add new items, and nobody else', function () {
    [$head, $raiser] = indRaiser();
    $sheet = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);
    $pen = StockItem::create(['name' => 'Gel Pen', 'uom' => 'Piece', 'is_active' => true]);
    $day = now()->startOfMonth()->toDateString();
    \App\Models\StockPurchase::create(['stock_item_id' => $pen->id, 'purchase_date' => $day, 'rcv_date' => $day, 'qty' => 10, 'unit_price' => 20]);
    $url = route('store.stock.requisitions.stage-add-items', $sheet);
    $oil = StockItem::where('name', 'Machine Oil')->firstOrFail();

    // The head sees the card; the raiser does not.
    $this->actingAs($head)->get(route('store.stock.requisitions.show', $sheet))->assertOk()->assertSee('id="addItems"', false);
    $this->actingAs($raiser)->get(route('store.stock.requisitions.show', $sheet))->assertOk()->assertDontSee('id="addItems"', false);
    $this->actingAs($raiser)->post($url, ['new_items' => [['stock_item_id' => $pen->id, 'qty_requested' => 4]], 'add_comment' => 'x'])->assertForbidden();

    // A reason is required, and an item already on the sheet is refused.
    $this->actingAs($head)->post($url, ['new_items' => [['stock_item_id' => $pen->id, 'qty_requested' => 4]]])->assertSessionHasErrors('add_comment');
    $this->actingAs($head)->post($url, ['new_items' => [['stock_item_id' => $oil->id, 'qty_requested' => 4]], 'add_comment' => 'x'])->assertSessionHasErrors('new_items');
    expect($sheet->items()->count())->toBe(1);

    $this->actingAs($head)->post($url, [
        'new_items' => [['stock_item_id' => $pen->id, 'qty_requested' => 25, 'rate_appx' => 22, 'remarks' => 'forgotten']],
        'add_comment' => 'Staff missed the pen',
    ])->assertSessionHasNoErrors()->assertSessionHas('success');

    $sheet->refresh();
    $line = $sheet->items()->where('stock_item_id', $pen->id)->firstOrFail();
    expect($sheet->items()->count())->toBe(2)
        ->and((float) $line->qty_requested)->toBe(25.0)
        ->and((float) $line->stock_in_hand_snapshot)->toBe(10.0)
        ->and((float) $line->to_be_procured_qty)->toBe(15.0)
        ->and((float) $line->amount)->toBe(330.0)
        ->and($line->sort_order)->toBeGreaterThan($sheet->items()->where('stock_item_id', $oil->id)->value('sort_order'))
        // Still at the head's step: adding items is not approving.
        ->and($sheet->current_stage)->toBe(2)
        ->and($sheet->actions()->where('action', 'items_added')->firstOrFail()->comment)->toBe('Staff missed the pen');

    // Once the head has approved, they can no longer add; the Store never could.
    indApprove($head, $sheet)->assertSessionHasNoErrors();
    $this->actingAs($head)->post($url, ['new_items' => [['stock_item_id' => $pen->id, 'qty_requested' => 1]], 'add_comment' => 'x'])->assertForbidden();
    $store = indUser('store', [], ['name' => 'Store Clerk']);
    $this->actingAs($store)->post($url, ['new_items' => [['stock_item_id' => $pen->id, 'qty_requested' => 1]], 'add_comment' => 'x'])->assertForbidden();
});

it('keeps the Requested queue to what needs the Store, with an everything view', function () {
    [$head, $raiser] = indRaiser();
    $store = indUser('store', ['store.requisition.create'], ['name' => 'Store Clerk']);
    $waiting = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);
    $moved = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);
    $withHead = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);

    // $waiting is at the Store; $moved has been received and is with Finance; $withHead is still with its head.
    indApprove($head, $waiting)->assertSessionHasNoErrors();
    indApprove($head, $moved)->assertSessionHasNoErrors();
    indApprove($store, $moved)->assertSessionHasNoErrors();

    $open = $this->actingAs($store)->get(route('store.stock.requisitions.requested', ['month' => '']))->assertOk()->getContent();
    // Looked for as a list row (the navbar alerts also name requisitions).
    $row = fn ($html, $sheet) => str_contains($html, 'text-slate-900">'.$sheet->requisition_no);

    expect($row($open, $waiting))->toBeTrue()
        ->and($row($open, $moved))->toBeFalse()
        ->and($row($open, $withHead))->toBeFalse()
        ->and($open)->toContain('Needs Store action');

    $all = $this->actingAs($store)->get(route('store.stock.requisitions.requested', ['month' => '', 'scope' => 'all']))->assertOk()->getContent();
    expect($row($all, $waiting))->toBeTrue()->and($row($all, $moved))->toBeTrue();

    // Every list is numbered.
    expect($open)->toContain('>SL</th>')
        ->and($this->actingAs($store)->get(route('store.stock.requisitions.index', ['month' => '']))->getContent())->toContain('>SL</th>')
        ->and($this->actingAs($store)->get(route('store.stock.requisitions.my-approvals'))->getContent())->toContain('>SL</th>');
});

it('hides stock and what is worked out from it from a department user on a Monthly sheet', function () {
    [$head, $raiser] = indRaiser();
    $item = StockItem::create(['name' => 'Gel Pen', 'uom' => 'Piece', 'is_active' => true]);
    $day = now()->startOfMonth()->toDateString();
    \App\Models\StockPurchase::create(['stock_item_id' => $item->id, 'purchase_date' => $day, 'rcv_date' => $day, 'qty' => 34, 'unit_price' => 10]);

    test()->actingAs($raiser)->post(route('store.stock.requisitions.store'), [
        'action' => 'submit', 'mode' => PurchaseRequisition::MODE_MULTI, 'requisition_date' => now()->toDateString(),
        'requisition_type' => 'monthly',
        'items' => [['stock_item_id' => $item->id, 'qty_requested' => 120, 'rate_appx' => 10]],
    ])->assertSessionHasNoErrors();
    $sheet = PurchaseRequisition::latest('id')->firstOrFail();
    $line = $sheet->items()->firstOrFail();

    $line->update(['consumption_last_month_snapshot' => 77]);

    // The Store works it out against the stock: 120 - 34 = 86 to buy, 860.
    expect((float) $line->to_be_procured_qty)->toBe(86.0)->and((float) $line->amount)->toBe(860.0);

    // The department sees what it asked for: 120 and 1,200, no stock figures.
    foreach ([$raiser, $head] as $viewer) {
        $html = $this->actingAs($viewer)->get(route('store.stock.requisitions.show', $sheet))->assertOk()->getContent();
        // Consumption (last month) stays visible to the department; stock does not.
        expect($html)->toContain('1,200.00')->toContain('>77<')->not->toContain('860.00')->not->toContain('>86<');
    }
    $list = $this->actingAs($raiser)->get(route('store.stock.requisitions.index', ['month' => '']))->assertOk()->getContent();
    expect($list)->toContain('1,200.00')->not->toContain('860.00');

    // The PDF rows carry the same masked figures.
    $rows = (function () use ($sheet) {
        $c = app(\App\Http\Controllers\Store\PurchaseRequisitionController::class);
        $m = new \ReflectionMethod($c, 'documentData');
        $m->setAccessible(true);

        return $m->invoke($c, $sheet->fresh(), app(\App\Services\MonthlyRequisitionReportService::class))['rows'];
    })();
    expect((float) $rows->first()['amount'])->toBe(1200.0)->and($rows->first()['stock_in_hand'])->toBeNull();
    // Consumption stays visible: the PDF row keeps it.
    expect(array_key_exists('consumption_last_month', $rows->first()))->toBeTrue()->and($rows->first()['consumption_last_month'])->not->toBeNull();

    // The Store sees the stock-worked figures, once the head has passed it on.
    indApprove($head, $sheet)->assertSessionHasNoErrors();
    $store = indUser('store', ['store.requisition.create'], ['name' => 'Store Clerk']);
    $html = $this->actingAs($store)->get(route('store.stock.requisitions.show', $sheet))->assertOk()->getContent();
    expect($html)->toContain('860.00')->not->toContain('1,200.00');
});

// --- "To Be Procured for 2 / 3 months" on the Monthly sheet --------------------

function planningRows(array $over = []): \Illuminate\Support\Collection
{
    return collect([array_merge([
        'item_name' => 'Gel Pen', 'uom' => 'Piece', 'specification' => null, 'type' => 'new', 'user_dept' => 'Cutting', 'category' => 'Stationery',
        'qty_requested' => 6, 'stock_in_hand' => 8, 'safety_stock' => 1, 'consumption_last_month' => 4,
        'last_purchase_qty' => 8, 'last_purchase_rate' => 350.0, 'last_purchase_date' => null,
        'to_be_procured' => 0, 'rate_appx' => 350.0, 'amount' => 0.0, 'remarks' => null,
    ], $over), array_merge([
        'item_name' => 'Marker', 'uom' => 'Piece', 'specification' => null, 'type' => 'new', 'user_dept' => 'Cutting', 'category' => 'Stationery',
        'qty_requested' => 10, 'stock_in_hand' => 5, 'safety_stock' => 0, 'consumption_last_month' => 1,
        'last_purchase_qty' => 2, 'last_purchase_rate' => 140.0, 'last_purchase_date' => null,
        'to_be_procured' => 5, 'rate_appx' => null, 'amount' => 700.0, 'remarks' => null,
    ], $over)]);
}

function planningHtml(array $vars = [], ?\Illuminate\Support\Collection $rows = null): string
{
    return view('store.stock.requisitions._report-rows', $vars + [
        'rows' => $rows ?? planningRows(),
        'qty' => fn ($v) => $v === null ? '-' : rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.'),
        'money' => fn ($v) => $v === null ? '-' : number_format((float) $v, 2),
        'date' => fn ($v) => $v ?: '-',
        'typeLabels' => ['new' => 'New', 'replace' => 'Replace'],
    ])->render();
}

it('works out planning qty as consumption x months x 110%, rounded, at rate appx or the last purchase rate', function () {
    expect(\App\Support\PlanningQty::qty(4, 2))->toBe(9.0)      // 8.8
        ->and(\App\Support\PlanningQty::qty(4, 3))->toBe(13.0)  // 13.2
        ->and(\App\Support\PlanningQty::qty(0, 2))->toBe(0.0)
        ->and(\App\Support\PlanningQty::qty(null, 2))->toBeNull();

    $pen = \App\Support\PlanningQty::forRow(['consumption_last_month' => 4, 'rate_appx' => 350, 'last_purchase_rate' => 300], 2);
    expect($pen)->toBe(['qty' => 9.0, 'rate' => 350.0, 'value' => 3150.0]);

    // No rate appx: the last purchase rate. Hidden or no consumption: nothing.
    expect(\App\Support\PlanningQty::forRow(['consumption_last_month' => 1, 'rate_appx' => null, 'last_purchase_rate' => 140], 3)['value'])->toBe(420.0) // round(3.3) = 3 x 140
        ->and(\App\Support\PlanningQty::forRow(['consumption_last_month' => 4, 'hide_planning' => true], 2))->toBeNull()
        ->and(\App\Support\PlanningQty::forRow(['consumption_last_month' => null], 2))->toBeNull();
});

it('prints the two planning groups on a Monthly sheet in place of the acknowledgement columns', function () {
    $html = planningHtml();

    expect($html)->toContain('To Be Procured for 2 months')->toContain('To Be Procured for 3 months')
        ->not->toContain('Acknowledgement')->not->toContain('Pending Qty')->not->toContain('>Signature<');

    // Gel Pen: consumption 4 -> 9 x 350 = 3,150.00 (2 months) and 13 x 350 = 4,550.00 (3 months).
    expect($html)->toContain('3,150.00')->toContain('4,550.00');
    // Marker (no rate appx, last rate 140): 2 months round(2.2)=2 x 140 = 280; 3 months round(3.3)=3 x 140 = 420.
    expect($html)->toContain('280.00')->toContain('420.00');
    // The total row carries one value per horizon: 3,150 + 280 and 4,550 + 420.
    expect($html)->toContain('3,430.00')->toContain('4,970.00');
});

it('leaves the planning columns out of an Individual sheet and drops the acknowledgements', function () {
    $html = planningHtml(['individualLayout' => true]);

    expect($html)->not->toContain('To Be Procured for 2 months')->not->toContain('Acknowledgement')->not->toContain('Pending Qty')
        ->and($html)->toContain('To Be Procured')->toContain('Remarks');

    // 17 columns: the empty message spans them all.
    expect(planningHtml(['individualLayout' => true], collect()))->toContain('colspan="17"');
    expect(planningHtml([], collect()))->toContain('colspan="23"');
});

it('shows planning to the Store only, blank for everyone else', function () {
    [$head, $raiser] = indRaiser();
    $sheet = indRaise($raiser, PurchaseRequisition::TYPE_MONTHLY);

    $data = function ($user) use ($sheet) {
        $this->actingAs($user);
        $c = app(\App\Http\Controllers\Store\PurchaseRequisitionController::class);
        $m = new \ReflectionMethod($c, 'documentData');
        $m->setAccessible(true);

        return $m->invoke($c, $sheet->fresh(), app(\App\Services\MonthlyRequisitionReportService::class))['rows'];
    };

    $sheet->items()->update(['consumption_last_month_snapshot' => 4, 'rate_appx' => 350]);
    $store = indUser('store', ['store.requisition.create'], ['name' => 'Store Clerk']);

    expect(\App\Support\PlanningQty::forRow($data($store)->first(), 2)['value'])->toBe(3150.0)
        ->and(\App\Support\PlanningQty::forRow($data($raiser)->first(), 2))->toBeNull()
        ->and($data($raiser)->first()['consumption_last_month'])->toBe(4.0);
});

it('leaves the planning totals empty when every row hides planning', function () {
    $hidden = planningRows(['hide_planning' => true]);

    $html = planningHtml([], $hidden);
    expect($html)->toContain('To Be Procured for 2 months')->not->toContain('3,150.00')->not->toContain('3,430.00');
});

it('puts the month picker on the Department Review list too', function () {
    [$head, $raiser] = indRaiser();
    indRaise($raiser, PurchaseRequisition::TYPE_MONTHLY);

    $this->actingAs($head)->get(route('store.stock.requisitions.department-review'))->assertOk()
        ->assertSee('data-month-picker', false)->assertSee('data-ajax="#reqRegion"', false)->assertSee('id="reqRegion"', false);
});

// --- Live formulas in the Excel download ---------------------------------------

/** @return array{0: \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet, 1: int, 2: int} the sheet, its header row and the column of "Qty Requested" */
function formulaSheet(string $binary): array
{
    $path = tempnam(sys_get_temp_dir(), 'req').'.xlsx';
    file_put_contents($path, $binary);
    $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();
    @unlink($path);

    for ($r = 1; $r < 30; $r++) {
        if ($sheet->getCell('A'.$r)->getValue() === 'SL') {
            for ($c = 1; $c < 40; $c++) {
                if ($sheet->getCell([$c, $r + 1])->getValue() === 'Qty Requested') {
                    return [$sheet, $r, $c];
                }
            }
        }
    }

    throw new RuntimeException('Header not found');
}

it('writes the working as live formulas in the Excel of a Monthly sheet, for the Store', function () {
    [$head, $raiser] = indRaiser();
    $sheet = indRaise($raiser, PurchaseRequisition::TYPE_MONTHLY);   // Machine Oil, 5 requested
    $sheet->items()->update([
        'consumption_last_month_snapshot' => 4, 'rate_appx' => 350, 'last_purchase_rate_snapshot' => 300,
        'stock_in_hand_snapshot' => 2, 'safety_stock_snapshot' => 1,
    ]);
    indApprove($head, $sheet);
    $store = indUser('store', ['store.requisition.create'], ['name' => 'Store Clerk']);

    $binary = $this->actingAs($store)->get(route('store.stock.requisitions.excel', $sheet))->assertOk()->streamedContent();
    [$ws, $h, $c0] = formulaSheet($binary);
    $r = $h + 2;
    $L = fn (int $o) => \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c0 + $o);
    $cell = fn (int $o, int $row = null) => $ws->getCell($L($o).($row ?? $r));

    // Header label: the stock-based group is the first horizon.
    expect($ws->getCell([$c0 + 7, $h])->getValue())->toBe('To Be Procured for 1 month')
        ->and($ws->getCell([$c0 + 10, $h])->getValue())->toBe('To Be Procured for 2 months');

    // Each figure is a formula that reads the cells it is made from.
    expect($cell(7)->getValue())->toBe('=MAX(0,ROUND(N('.$L(0).$r.')-N('.$L(1).$r.')+ROUND(N('.$L(2).$r.'),0),0))')
        ->and($cell(9)->getValue())->toBe('=N('.$L(7).$r.')*N('.$L(8).$r.')')
        ->and($cell(10)->getValue())->toBe('=ROUND(N('.$L(3).$r.')*2*1.1,0)')
        ->and($cell(11)->getValue())->toBe('=IF(ISNUMBER('.$L(8).$r.'),'.$L(8).$r.',N('.$L(5).$r.'))')
        ->and($cell(12)->getValue())->toBe('=N('.$L(10).$r.')*N('.$L(11).$r.')')
        ->and($cell(13)->getValue())->toBe('=ROUND(N('.$L(3).$r.')*3*1.1,0)');

    // And the formulas give the figures the system stored: 5 - 2 + 1 = 4; 4 x 350 = 1,400; 9 x 350; 13 x 350.
    expect((float) $cell(7)->getCalculatedValue())->toBe(4.0)
        ->and((float) $cell(9)->getCalculatedValue())->toBe(1400.0)
        ->and((float) $cell(10)->getCalculatedValue())->toBe(9.0)
        ->and((float) $cell(12)->getCalculatedValue())->toBe(3150.0)
        ->and((float) $cell(13)->getCalculatedValue())->toBe(13.0)
        ->and((float) $cell(15)->getCalculatedValue())->toBe(4550.0);

    // The total row sums the lines, in the same column, and the header's Total Amount points at it.
    $total = $r + 1;
    expect($ws->getCell($L(9).$total)->getValue())->toBe('=SUM('.$L(9).$r.':'.$L(9).$r.')')
        ->and($ws->getCell($L(12).$total)->getValue())->toBe('=SUM('.$L(12).$r.':'.$L(12).$r.')')
        ->and((float) $ws->getCell($L(9).$total)->getCalculatedValue())->toBe(1400.0);

    $linked = collect($ws->getCellCollection()->getCoordinates())
        ->first(fn ($coord) => $ws->getCell($coord)->getValue() === '='.$L(9).$total);
    expect($linked)->not->toBeNull();
});

it('keeps stock out of the Excel formulas for a department user, and Individual has no planning', function () {
    [$head, $raiser] = indRaiser();
    $monthly = indRaise($raiser, PurchaseRequisition::TYPE_MONTHLY);
    $monthly->items()->update(['consumption_last_month_snapshot' => 4, 'rate_appx' => 350, 'stock_in_hand_snapshot' => 2]);

    [$ws, $h, $c0] = formulaSheet($this->actingAs($raiser)->get(route('store.stock.requisitions.excel', $monthly))->assertOk()->streamedContent());
    $r = $h + 2;
    // Stock cells are empty; the planning cells are empty with no formula; To Be Procured is what was requested.
    expect($ws->getCell([$c0 + 1, $r])->getValue())->toBeIn([null, '', '-'])
        ->and($ws->getCell([$c0 + 10, $r])->getValue())->toBeIn([null, ''])
        ->and((float) $ws->getCell([$c0 + 7, $r])->getCalculatedValue())->toBe(5.0);

    $individual = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);
    $individual->items()->update(['stock_in_hand_snapshot' => 2, 'safety_stock_snapshot' => 3, 'rate_appx' => 10]);
    indApprove($head, $individual);
    $store = indUser('store', ['store.requisition.create'], ['name' => 'Store Clerk']);
    [$ws, $h, $c0] = formulaSheet($this->actingAs($store)->get(route('store.stock.requisitions.excel', $individual))->assertOk()->streamedContent());
    $r = $h + 2;
    $L = fn (int $o) => \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c0 + $o);

    // No Safety Stock in an Individual formula (5 - 2 = 3, not 5 - 2 + 3), and a shorter header with no planning groups.
    expect($ws->getCell($L(7).$r)->getValue())->toBe('=MAX(0,ROUND(N('.$L(0).$r.')-N('.$L(1).$r.'),0))')
        ->and((float) $ws->getCell($L(7).$r)->getCalculatedValue())->toBe(3.0)
        ->and($ws->getCell([$c0 + 7, $h])->getValue())->toBe('To Be Procured')
        ->and($ws->getCell([$c0 + 10, $h])->getValue())->not->toBe('To Be Procured for 2 months');
});

it('sums categories and the grand total with formulas on the Final Requisition Excel', function () {
    $store = indUser('store', ['store.requisition.create'], ['name' => 'Store Clerk']);
    $final = PurchaseRequisition::create([
        'requisition_no' => 'FINAL-F1', 'requisition_date' => '2026-11-30', 'mode' => PurchaseRequisition::MODE_MULTI,
        'level' => PurchaseRequisition::LEVEL_FINAL, 'status' => PurchaseRequisition::STATUS_SUBMITTED, 'created_by' => $store->id,
    ]);
    $cats = ['Stationery' => \App\Models\ItemCategory::create(['name' => 'Stationery']), 'Cleaning' => \App\Models\ItemCategory::create(['name' => 'Cleaning'])];
    foreach ([['Gel Pen', 'Stationery', 4], ['Marker', 'Stationery', 2], ['Soap', 'Cleaning', 10]] as $i => [$name, $cat, $cons]) {
        $item = StockItem::create(['name' => $name, 'uom' => 'Pc', 'is_active' => true]);
        \App\Models\PurchaseRequisitionItem::create([
            'purchase_requisition_id' => $final->id, 'stock_item_id' => $item->id, 'item_category_id' => $cats[$cat]->id, 'sort_order' => $i,
            'qty_requested' => 10, 'stock_in_hand_snapshot' => 2, 'safety_stock_snapshot' => 0, 'consumption_last_month_snapshot' => $cons,
            'to_be_procured_qty' => 8, 'rate_appx' => 100, 'amount' => 800,
        ]);
    }

    [$ws, $h, $c0] = formulaSheet($this->actingAs($store)->get(route('store.stock.requisitions.excel', $final))->assertOk()->streamedContent());
    $L = fn (int $o) => \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c0 + $o);

    $sumRows = [];
    $totalRow = null;
    for ($r = $h + 2; $r < $h + 20; $r++) {
        // The print look moves a row's label to the last cell of the span it covered.
        $label = implode(' ', array_map(fn ($c) => (string) $ws->getCell([$c, $r])->getValue(), range(1, 20)));
        if (str_contains($label, 'Category Sum')) {
            $sumRows[] = $r;
        } elseif (str_contains($label, 'Total-')) {
            $totalRow = $r;

            break;
        }
    }

    expect($sumRows)->toHaveCount(2)->and($totalRow)->not->toBeNull();

    // Each Category Sum adds the lines above it; the Total adds the Category Sums, not the lines twice.
    foreach ($sumRows as $sumRow) {
        expect($ws->getCell($L(9).$sumRow)->getValue())->toStartWith('=SUM(')->toContain($L(9));
    }
    expect($ws->getCell($L(9).$totalRow)->getValue())->toBe('=SUM('.$L(9).$sumRows[0].','.$L(9).$sumRows[1].')')
        ->and($ws->getCell($L(12).$totalRow)->getValue())->toBe('=SUM('.$L(12).$sumRows[0].','.$L(12).$sumRows[1].')');

    // 3 lines of 8 to buy at 100 = 2,400; planning for 2 months: round(4x2x1.1)=9, round(2x2x1.1)=4, round(10x2x1.1)=22 -> 35 x 100.
    expect((float) $ws->getCell($L(9).$totalRow)->getCalculatedValue())->toBe(2400.0)
        ->and((float) $ws->getCell($L(12).$totalRow)->getCalculatedValue())->toBe(3500.0);
});

it('lets the Store edit a department sheet from the list and add items to it, until it is merged or approved', function () {
    [$head, $raiser] = indRaiser();
    $monthly = indRaise($raiser, PurchaseRequisition::TYPE_MONTHLY);
    $store = indUser('store', ['store.requisition.create', 'store.requisition.edit'], ['name' => 'Store Clerk']);
    $pen = StockItem::create(['name' => 'Gel Pen', 'uom' => 'Piece', 'is_active' => true]);
    $add = fn ($user) => $this->actingAs($user)->post(route('store.stock.requisitions.stage-add-items', $monthly), [
        'new_items' => [['stock_item_id' => $pen->id, 'qty_requested' => 12]], 'add_comment' => 'Department forgot the pen',
    ]);

    // With the head: the Store cannot see it, and nobody but the head adds items.
    $add($store)->assertNotFound();

    indApprove($head, $monthly)->assertSessionHasNoErrors();

    // At the Store: an Edit button in the main list, and an Add Items card on the sheet.
    $list = $this->actingAs($store)->get(route('store.stock.requisitions.index', ['month' => '']))->assertOk()->getContent();
    expect($list)->toContain(route('store.stock.requisitions.edit', $monthly));
    $this->actingAs($store)->get(route('store.stock.requisitions.show', $monthly))->assertOk()->assertSee('id="addItems"', false);

    // Not for the department, not for a Store user without the correction right.
    $this->actingAs($raiser)->get(route('store.stock.requisitions.show', $monthly))->assertDontSee('id="addItems"', false);
    $add($raiser)->assertForbidden();
    $viewer = indUser('store', [], ['name' => 'Store Viewer']);
    $viewer->forceFill([])->save();
    $this->actingAs($viewer)->get(route('store.stock.requisitions.index', ['month' => '']))->assertDontSee(route('store.stock.requisitions.edit', $monthly), false);

    $add($store)->assertSessionHasNoErrors()->assertSessionHas('success');
    $monthly->refresh();
    expect($monthly->items()->count())->toBe(2)
        ->and((float) $monthly->items()->where('stock_item_id', $pen->id)->value('qty_requested'))->toBe(12.0);

    $entry = $monthly->actions()->where('action', 'items_added')->firstOrFail();
    expect($entry->comment)->toBe('Department forgot the pen')->and($entry->stage)->toBe('store');

    // Once received (Store Reviewed) it is still open to correction; merged or approved it is not.
    indApprove($store, $monthly)->assertSessionHasNoErrors();
    $add($store)->assertSessionHasErrors('new_items');   // the pen is already on the sheet: refused, not added twice
    expect($monthly->fresh()->items()->count())->toBe(2);

    $marker = StockItem::create(['name' => 'Marker', 'uom' => 'Piece', 'is_active' => true]);
    $this->actingAs($store)->post(route('store.stock.requisitions.stage-add-items', $monthly), [
        'new_items' => [['stock_item_id' => $marker->id, 'qty_requested' => 3]], 'add_comment' => 'Also a marker',
    ])->assertSessionHasNoErrors();
    expect($monthly->fresh()->items()->count())->toBe(3);

    $monthly->forceFill(['status' => PurchaseRequisition::STATUS_APPROVED])->save();
    $add($store)->assertForbidden();
    expect($this->actingAs($store)->get(route('store.stock.requisitions.index', ['month' => '']))->getContent())
        ->not->toContain(route('store.stock.requisitions.edit', $monthly));
});

// --- Sheets are shown in the order of approval ---------------------------------

it('shows a department sheet to the Store, Management and a department head only after the section head approves', function () {
    [$head, $raiser] = indRaiser();
    $sheet = indRaise($raiser, PurchaseRequisition::TYPE_MONTHLY);
    $store = indUser('store', ['store.requisition.create'], ['name' => 'Store Clerk']);
    $storeHead = $this->approvers['store_head'];
    Role::findOrCreate('management', 'web');
    $management = User::factory()->create(['status' => 1])->assignRole('management');
    Role::findOrCreate('admin', 'web');
    $admin = User::factory()->create(['status' => 1])->assignRole('admin');

    $open = fn ($user) => $this->actingAs($user)->get(route('store.stock.requisitions.show', $sheet))->status();
    $listed = fn ($user) => str_contains($this->actingAs($user)->get(route('store.stock.requisitions.index', ['month' => '']))->getContent(), 'text-slate-900">'.$sheet->requisition_no);

    // With the section head: only the raiser, that head and Admin. Nobody ahead of the order sees it.
    foreach ([$raiser, $head, $admin] as $who) {
        expect($open($who))->toBe(200);
    }
    foreach ([$store, $storeHead, $management] as $who) {
        expect($open($who))->toBe(404)->and($listed($who))->toBeFalse();
    }
    expect($listed($head))->toBeTrue();

    // The head approves: now it is shown to the Store side, and still to the head.
    indApprove($head, $sheet)->assertSessionHasNoErrors();
    foreach ([$store, $management, $head] as $who) {
        expect($open($who))->toBe(200);
    }
    expect($listed($store))->toBeTrue();
});

it('shows an Individual sheet to Finance and Operation only when it reaches them, and keeps it after', function () {
    [$head, $raiser] = indRaiser();
    $sheet = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);
    $store = indUser('store', [], ['name' => 'Store Clerk']);
    $finance = $this->approvers['finance'];
    $operation = $this->approvers['operation'];
    $open = fn ($user) => $this->actingAs($user)->get(route('store.stock.requisitions.show', $sheet))->status();

    expect($open($finance))->toBe(404)->and($open($operation))->toBe(404);

    indApprove($head, $sheet);
    expect($open($finance))->toBe(404);

    indApprove($store, $sheet);                       // Received: Finance's turn
    expect($open($finance))->toBe(200)->and($open($operation))->toBe(404);

    indApprove($finance, $sheet);                     // Operation's turn
    expect($open($operation))->toBe(200)->and($open($finance))->toBe(200);
});

it('sends a returned sheet back out of sight of everyone but its raiser and the head, until it is approved again', function () {
    [$head, $raiser] = indRaiser();
    $sheet = indRaise($raiser, PurchaseRequisition::TYPE_INDIVIDUAL);
    $store = indUser('store', [], ['name' => 'Store Clerk']);
    indApprove($head, $sheet);
    expect($this->actingAs($store)->get(route('store.stock.requisitions.show', $sheet))->status())->toBe(200);

    // The Store returns it to the head; the head returns it to the raiser: no one ahead of the head sees it.
    $this->actingAs($store)->post(route('store.stock.requisitions.stage-return', $sheet), ['comment' => 'Check again'])->assertSessionHasNoErrors();
    $this->actingAs($head)->post(route('store.stock.requisitions.stage-return', $sheet), ['comment' => 'Fix it'])->assertSessionHasNoErrors();

    expect($this->actingAs($store)->get(route('store.stock.requisitions.show', $sheet))->status())->toBe(404)
        ->and($this->actingAs($raiser)->get(route('store.stock.requisitions.show', $sheet))->status())->toBe(200);
});

it('shows the department in the Section column for a department with no sections, and All only for a Final sheet', function () {
    $accounts = indUser('account', ['store.requisition.create'], ['name' => 'Accounts User']);   // no requisition section
    $sheet = PurchaseRequisition::create([
        'requisition_no' => 'HAPL/ACCOUNTS/2026/November/01', 'requisition_date' => '2026-11-29', 'mode' => PurchaseRequisition::MODE_MULTI,
        'level' => PurchaseRequisition::LEVEL_DEPARTMENT, 'requisition_type' => 'monthly', 'department_role' => 'account',
        'status' => PurchaseRequisition::STATUS_SUBMITTED, 'created_by' => $accounts->id, 'indent_section_id' => null,
    ]);
    $final = PurchaseRequisition::create([
        'requisition_no' => 'HAPL/ALL/2026/November/01', 'requisition_date' => '2026-11-30', 'mode' => PurchaseRequisition::MODE_MULTI,
        'level' => PurchaseRequisition::LEVEL_FINAL, 'status' => PurchaseRequisition::STATUS_SUBMITTED, 'created_by' => $accounts->id,
    ]);
    $final->actions()->create(['action' => \App\Models\PurchaseRequisitionAction::MERGED, 'user_id' => $accounts->id]);
    $cutting = \App\Models\IndentSection::create(['name' => 'Cutting', 'department_key' => 'production', 'is_active' => true]);
    $withSection = PurchaseRequisition::create([
        'requisition_no' => 'HAPL/CUTTING/2026/November/01', 'requisition_date' => '2026-11-29', 'mode' => PurchaseRequisition::MODE_MULTI,
        'level' => PurchaseRequisition::LEVEL_DEPARTMENT, 'department_role' => 'production', 'indent_section_id' => $cutting->id,
        'status' => PurchaseRequisition::STATUS_SUBMITTED, 'created_by' => $accounts->id,
    ]);

    expect($sheet->sectionLabel())->toBe(\App\Models\RequisitionDepartmentHead::departmentLabel('account'))
        ->and($sheet->sectionLabel())->not->toBe('All')
        ->and($final->sectionLabel())->toBe('All')
        ->and($withSection->sectionLabel())->toBe('Cutting');

    // And the list prints it.
    $html = $this->actingAs($accounts)->get(route('store.stock.requisitions.index', ['month' => '']))->assertOk()->getContent();
    expect($html)->toContain('<td class="small">'.$sheet->sectionLabel().'</td>');
});
