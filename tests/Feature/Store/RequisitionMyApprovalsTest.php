<?php

use App\Models\IndentSection;
use App\Models\PurchaseRequisition;
use App\Models\StockItem;
use App\Models\User;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Requisition Approvals (step 3e): the sheets waiting for the signed-in user, the ones
 * returned to them, and Admin / Management's read-only All Pending tab. The
 * sidebar badge counts the very list the page shows.
 *
 * In-memory sqlite. No real record touched.
 */
beforeEach(function () {
    Carbon::setTestNow('2026-10-07 10:00:00');
    $this->approvers = requisitionApprovers();
});

afterEach(fn () => Carbon::setTestNow());

function rmaUser(string $role, array $attributes = [], array $permissions = ['store.requisition.view']): User
{
    $user = User::factory()->create($attributes)->assignRole(Role::findOrCreate($role, 'web'));

    foreach ($permissions as $p) {
        $user->givePermissionTo(Permission::findOrCreate($p, 'web'));
    }

    return $user;
}

/** @return array{0: User, 1: User} a section head and a raiser in a new section */
function rmaSection(string $name): array
{
    $head = rmaUser('production', ['name' => $name.' Head']);
    $section = IndentSection::create(['name' => $name, 'department_key' => 'production', 'head_user_id' => $head->id, 'is_active' => true]);
    $raiser = rmaUser('production', ['name' => $name.' Raiser', 'requisition_section_id' => $section->id], ['store.requisition.view', 'store.requisition.create']);

    return [$head, $raiser];
}

function rmaSubmit(User $raiser): PurchaseRequisition
{
    $stock = StockItem::firstOrCreate(['name' => 'Machine Oil'], ['uom' => 'Pcs', 'is_active' => true]);

    postRequisition($raiser, [
        'action' => 'submit', 'mode' => PurchaseRequisition::MODE_MULTI, 'requisition_date' => '2026-10-05',
        'items' => [['stock_item_id' => $stock->id, 'qty_requested' => 5]],
    ])->assertSessionHasNoErrors();

    return PurchaseRequisition::latest('id')->firstOrFail();
}

it('lists the waiting sheets for the head, and the sidebar badge equals the list', function () {
    [$head, $raiser] = rmaSection('Cutting');
    [, $otherRaiser] = rmaSection('Sewing');
    $first = rmaSubmit($raiser);

    $response = $this->actingAs($head)->get(route('store.stock.requisitions.my-approvals'))->assertOk();
    $response->assertSee($first->requisition_no)->assertSee('Review')->assertSee('Waiting for you');

    // The badge in the sidebar and the tab: one waiting.
    expect($response->getContent())->toMatch('/Requisition Approvals\s*<span class="badge[^>]*>1<\/span>/');

    // A second sheet in the same section, then the list and the badge both say 2.
    $second = rmaSubmit($raiser);
    $response = $this->actingAs($head)->get(route('store.stock.requisitions.my-approvals'))->assertOk();
    $response->assertSee($first->requisition_no)->assertSee($second->requisition_no);
    expect($response->getContent())->toMatch('/Requisition Approvals\s*<span class="badge[^>]*>2<\/span>/');

    // Another section's head has none of them.
    $this->actingAs($this->approvers['hr'])->get(route('store.stock.requisitions.my-approvals'))
        ->assertOk()->assertDontSee($first->requisition_no)->assertSee('Nothing is waiting for you.');
});

it('moves a sheet to the Store team list when the head approves it', function () {
    [$head, $raiser] = rmaSection('Cutting');
    $sheet = rmaSubmit($raiser);
    $clerk = rmaUser('store');

    $this->actingAs($clerk)->get(route('store.stock.requisitions.my-approvals'))->assertOk()->assertDontSee(">".$sheet->requisition_no."<", false);

    $this->actingAs($head)->post(route('store.stock.requisitions.stage-approve', $sheet))->assertSessionHasNoErrors();

    $this->actingAs($clerk)->get(route('store.stock.requisitions.my-approvals'))->assertOk()->assertSee($sheet->requisition_no);
    $this->actingAs($head)->get(route('store.stock.requisitions.my-approvals'))->assertOk()->assertDontSee(">".$sheet->requisition_no."<", false);
});

it('shows a returned sheet to its raiser in a Returned to you box, with the reason', function () {
    [$head, $raiser] = rmaSection('Cutting');
    $sheet = rmaSubmit($raiser);

    $this->actingAs($raiser)->get(route('store.stock.requisitions.my-approvals'))->assertOk()->assertDontSee('Returned to you');

    $this->actingAs($head)->post(route('store.stock.requisitions.stage-return', $sheet), ['comment' => 'Quantity looks wrong'])->assertSessionHasNoErrors();

    $this->actingAs($raiser)->get(route('store.stock.requisitions.my-approvals'))
        ->assertOk()
        ->assertSee('Returned to you')
        ->assertSee($sheet->requisition_no)
        ->assertSee('Cutting Head')
        ->assertSee('Quantity looks wrong');
});

it('shows days waiting and highlights more than three days', function () {
    [$head, $raiser] = rmaSection('Cutting');
    rmaSubmit($raiser);

    $this->actingAs($head)->get(route('store.stock.requisitions.my-approvals'))->assertOk()
        ->assertSee('Today')->assertDontSee('bg-danger-subtle text-danger">0');

    Carbon::setTestNow('2026-10-09 10:00:00');
    $this->actingAs($head)->get(route('store.stock.requisitions.my-approvals'))->assertOk()
        ->assertSee('2 days')->assertDontSee('badge bg-danger-subtle text-danger">2 days');

    Carbon::setTestNow('2026-10-12 10:00:00');
    $this->actingAs($head)->get(route('store.stock.requisitions.my-approvals'))->assertOk()
        ->assertSee('badge bg-danger-subtle text-danger">5 days', false);
});

it('gives Admin and Management a read-only All Pending tab and nobody else', function () {
    [$head, $raiser] = rmaSection('Cutting');
    $sheet = rmaSubmit($raiser);
    $admin = rmaUser('admin');
    $management = rmaUser('management');

    // Nothing for them to approve: Admin sees the Store's queue (empty here), Management their own list...
    foreach ([[$admin, 'Nothing waiting for the Store'], [$management, 'Nothing is waiting for you.']] as [$viewer, $empty]) {
        $this->actingAs($viewer)->get(route('store.stock.requisitions.my-approvals'))
            ->assertOk()->assertSee('All Pending')->assertSee($empty);
    }

    // ...Admin sees everything pending, with where it waits. Management, like the Store, is shown a
    // sheet only once it has reached them: not while it is still with the section head.
    $all = $this->actingAs($admin)->get(route('store.stock.requisitions.my-approvals', ['tab' => 'all']))
        ->assertOk()
        ->assertSee($sheet->requisition_no)
        ->assertSee('Waiting at')
        ->assertSee('Cutting Head')
        ->assertSee('Today');

    // Read only: a View link, never Review / Approve.
    $all->assertSee('View')->assertDontSee('Review');

    $this->actingAs($management)->get(route('store.stock.requisitions.my-approvals', ['tab' => 'all']))
        ->assertOk()->assertDontSee($sheet->requisition_no);

    $this->actingAs($head)->post(route('store.stock.requisitions.stage-approve', $sheet))->assertSessionHasNoErrors();
    $this->actingAs($management)->get(route('store.stock.requisitions.my-approvals', ['tab' => 'all']))
        ->assertOk()->assertSee($sheet->requisition_no)->assertSee('Store team');

    // The head has no All Pending tab; asking for it still shows only their own list.
    $this->actingAs($head)->get(route('store.stock.requisitions.my-approvals', ['tab' => 'all']))
        ->assertOk()->assertDontSee('All Pending')->assertSee('Waiting for you');
});

it('lists a sheet in All Pending at its Store team stage, and not once it is cancelled', function () {
    [$head, $raiser] = rmaSection('Cutting');
    $sheet = rmaSubmit($raiser);
    $this->actingAs($head)->post(route('store.stock.requisitions.stage-approve', $sheet))->assertSessionHasNoErrors();

    $admin = rmaUser('admin');
    $this->actingAs($admin)->get(route('store.stock.requisitions.my-approvals', ['tab' => 'all']))
        ->assertOk()->assertSee($sheet->requisition_no)->assertSee('Store team');

    $this->actingAs($admin)->post(route('store.stock.requisitions.cancel', $sheet), ['comment' => 'Not needed'])->assertRedirect();

    $this->actingAs($admin)->get(route('store.stock.requisitions.my-approvals', ['tab' => 'all']))
        ->assertOk()->assertDontSee(">".$sheet->requisition_no."<", false);
});

it('offers Requisition Approvals in the sidebar to a department user and highlights only that entry', function () {
    [$head] = rmaSection('Cutting');

    $html = $this->actingAs($head)->get(route('store.stock.requisitions.index'))->assertOk()->getContent();
    expect($html)->toContain(route('store.stock.requisitions.my-approvals'));

    $html = $this->actingAs($head)->get(route('store.stock.requisitions.my-approvals'))->assertOk()->getContent();
    expect(substr_count($html, 'sidebar-nav-link is-active'))->toBe(1);
});

it('puts Requisition Approvals directly under Dashboard as a top-level item, for every role that sees it', function () {
    $roles = [
        'admin' => [],
        'management' => [],
        'store' => [],
        'merchant' => ['store.requisition.view'],
        'account' => ['store.requisition.view'],
        'commercial' => ['store.requisition.view'],
        'supply_chain' => ['store.requisition.view'],
    ];

    foreach ($roles as $role => $permissions) {
        $user = rmaUser($role, [], $permissions);
        $html = $this->actingAs($user)->get(route('store.stock.requisitions.my-approvals'))->assertOk()->getContent();

        // Dashboard, then immediately the next top-level item is Requisition Approvals.
        expect($html)->toMatch('/Dashboard<\/span>(?:\s*<\/span>)?\s*<\/a>\s*<\/li>\s*<li class="sidebar-item">\s*<a href="[^"]*requisitions\/my-approvals"/', $role);

        // Never as a link inside a group.
        expect($html)->not->toMatch('/sidebar-sub-link[^>]*my-approvals/', $role);
    }
});

it('does not offer Requisition Approvals to a user without the requisition permission', function () {
    $user = rmaUser('merchant', [], []);

    $html = $this->actingAs($user)->get(route('merchant.dashboard'))->assertOk()->getContent();

    expect($html)->not->toContain('requisitions/my-approvals');
});

it('leads a requisition-only raiser\'s menu with Requisition Approvals, with no Main Menu heading', function () {
    $raiser = rmaUser('requisition_raiser', [], ['store.requisition.view', 'store.requisition.create']);

    $html = $this->actingAs($raiser)->get(route('store.stock.requisitions.index'))->assertOk()->getContent();
    $sidebar = substr($html, strpos($html, 'id="appSidebar"'));
    $sidebar = substr($sidebar, 0, strpos($sidebar, '</nav>'));

    expect($sidebar)->toContain('Requisition Approvals')
        ->and($sidebar)->not->toContain('Main Menu')
        ->and(strpos($sidebar, 'Requisition Approvals'))->toBeLessThan(strpos($sidebar, 'Purchase Requisition'));
});

it('counts waiting days as calendar days on the Dhaka clock, across Dhaka midnight', function () {
    // Submitted 23:00 Dhaka on 30 Sep (17:00 UTC)...
    Carbon::setTestNow('2026-09-30 17:00:00');
    [$head, $raiser] = rmaSection('Cutting');
    rmaSubmit($raiser);

    $this->actingAs($head)->get(route('store.stock.requisitions.my-approvals'))->assertOk()->assertSee('Today');

    // ...read two hours later, 01:00 Dhaka on 1 Oct: a different Dhaka day, so 1 day.
    Carbon::setTestNow('2026-09-30 19:00:00');
    $this->actingAs($head)->get(route('store.stock.requisitions.my-approvals'))->assertOk()
        ->assertSee('1 day')->assertDontSee('Today');

    // Same Dhaka day, 23 hours apart in the other direction: still Today.
    Carbon::setTestNow('2026-09-30 17:30:00');
    $this->actingAs($head)->get(route('store.stock.requisitions.my-approvals'))->assertOk()->assertSee('Today');
});

it('gives the Store one Requisition Approvals tab holding the whole queue, with why each sheet is there', function () {
    [$head, $raiser] = rmaSection('Cutting');
    $received = rmaSubmit($raiser);
    $waiting = rmaSubmit($raiser);
    $clerk = rmaUser('store', [], ['store.requisition.view', 'store.requisition.create']);

    foreach ([$received, $waiting] as $sheet) {
        $this->actingAs($head)->post(route('store.stock.requisitions.stage-approve', $sheet))->assertSessionHasNoErrors();
    }
    $this->actingAs($clerk)->post(route('store.stock.requisitions.stage-approve', $received))->assertSessionHasNoErrors();
    expect($received->fresh()->isReadyToMerge())->toBeTrue();

    // A month later the received sheet is still listed, under its own heading.
    Carbon::setTestNow('2026-11-20 10:00:00');
    $html = $this->actingAs($clerk)->get(route('store.stock.requisitions.my-approvals'))->assertOk()
        ->assertSeeInOrder(['Needs action', 'Approved by me'])
        ->assertSeeInOrder(['<strong>Waiting for Received</strong>', 'text-slate-900">'.$waiting->requisition_no,
            '<strong>Received, waiting to be merged</strong>', 'text-slate-900">'.$received->requisition_no], false)
        ->assertSee('Merge into Final Requisition')
        ->assertSee('Mark Received')
        ->getContent();

    // One tab, not two; and the old address opens the same screen for saved links.
    expect($html)->not->toContain('requisitions/requested')
        ->and(preg_match_all('/<a class="nav-link[^>]*requisitions\/my-approvals">\s*Requisition Approvals/', $html))->toBe(1);
    $this->actingAs($clerk)->get(route('store.stock.requisitions.requested'))->assertOk()
        ->assertSee('text-slate-900">'.$waiting->requisition_no, false)->assertSee('Requisition Approvals');

    // What they approved is still one click away.
    $this->actingAs($clerk)->get(route('store.stock.requisitions.my-approvals', ['tab' => 'done']))
        ->assertOk()->assertSee('Needs action')->assertSee($received->requisition_no);
});

it('still shows the Store Head a Final Requisition waiting for them, above the Store queue', function () {
    $clerk = rmaUser('store', [], ['store.requisition.view', 'store.requisition.create']);
    $final = rmaSubmit($clerk);
    expect($final->level)->toBe(PurchaseRequisition::LEVEL_FINAL);

    $storeHead = $this->approvers['store_head']->assignRole(Role::findOrCreate('store', 'web'));
    $this->actingAs($storeHead)->get(route('store.stock.requisitions.my-approvals'))->assertOk()
        ->assertSeeInOrder(['Waiting for your approval', $final->requisition_no, 'Review', 'From the departments']);
});

it('searches and filters what I approved, what waits for me and All Pending', function () {
    [$head, $raiser] = rmaSection('Cutting');
    $first = rmaSubmit($raiser);
    $second = rmaSubmit($raiser);
    $second->update(['requisition_type' => 'individual', 'requisition_date' => '2026-09-05']);
    $list = fn (User $u, array $q) => $this->actingAs($u)->get(route('store.stock.requisitions.my-approvals', $q))->assertOk();
    $nos = fn ($rows) => collect($rows)->map(fn ($r) => ($r->requisition ?? $r)->requisition_no)->all();

    // Waiting for me: any case, by number, raiser or item.
    foreach ([strtolower($first->requisition_no), 'machine oil', 'cutting raiser'] as $search) {
        expect($nos($list($head, ['search' => $search])->viewData('waiting')))->toContain($first->requisition_no);
    }
    expect($nos($list($head, ['type' => 'individual'])->viewData('waiting')))->toBe([$second->requisition_no]);
    $list($head, ['search' => 'zzz'])->assertSee('No requisitions match this filter.')->assertSee('Clear');

    // All Pending.
    $admin = rmaUser('admin');
    expect($nos($list($admin, ['tab' => 'all', 'month' => '2026-09'])->viewData('all')->items()))->toBe([$second->requisition_no]);

    foreach ([$first, $second] as $sheet) {
        $this->actingAs($head)->post(route('store.stock.requisitions.stage-approve', $sheet))->assertSessionHasNoErrors();
    }

    // Approved by me: the filter stays on this tab, and the counts follow it.
    $done = $list($head, ['tab' => 'done', 'month' => '2026-09'])->assertSee('name="tab" value="done"', false);
    expect($nos($done->viewData('done')->items()))->toBe([$second->requisition_no])
        ->and($done->viewData('typeTotal'))->toBe(1)
        ->and($done->viewData('typeCounts')->all())->toBe(['monthly' => 0, 'individual' => 1]);
    expect($nos($list($head, ['tab' => 'done', 'type' => 'monthly'])->viewData('done')->items()))->toBe([$first->requisition_no])
        ->and($list($head, ['tab' => 'done', 'section' => $first->indent_section_id])->viewData('done')->total())->toBe(2)
        ->and($list($head, ['tab' => 'done', 'status' => 'approved'])->viewData('done')->total())->toBe(0);
});

it('puts the same page buttons on every requisition page, only those the user can open', function () {
    $store = rmaUser('store');
    $labels = ['Monthly Report', 'Category Summary', 'Final Requisitions', 'New Individual Requisition', 'New Monthly Requisition'];
    foreach (['index' => [], 'my-approvals' => [], 'my-approvals ' => ['tab' => 'done']] as $page => $query) {
        $this->actingAs($store)->get(route('store.stock.requisitions.'.trim($page), $query))->assertOk()->assertSee($labels);
    }
    $this->actingAs($store)->get(route('store.stock.requisitions.category-summary', ['month' => '2026-09']))->assertSee(route('store.stock.requisitions.report', ['month' => '2026-09']), false);
    foreach (['report', 'category-summary'] as $page) {
        $this->actingAs($store)->get(route('store.stock.requisitions.'.$page))->assertOk()
            ->assertSee(route('store.stock.requisitions.my-approvals'), false)->assertSee('Final Requisitions');
    }

    // An approver who neither works for the Store nor raises: no button that would refuse them.
    $viewer = rmaUser('requisition_viewer');
    $html = $this->actingAs($viewer)->get(route('store.stock.requisitions.my-approvals', ['tab' => 'done']))->assertOk()->getContent();
    foreach ([route('store.stock.requisitions.report'), route('store.stock.requisitions.category-summary'), route('store.stock.requisitions.create')] as $url) {
        expect($html)->not->toContain('href="'.$url);
    }
    $this->actingAs($viewer)->get(route('store.stock.requisitions.create'))->assertForbidden();
});

it('shows the requisition month on every requisition list', function () {
    [$head, $raiser] = rmaSection('Cutting');
    $sheet = rmaSubmit($raiser);
    $sheet->update(['requisition_date' => '2026-09-28']);   // approved in October below
    $see = fn (User $u, string $page, array $q = []) => $this->actingAs($u)->get(route('store.stock.requisitions.'.$page, $q))->assertOk()
        ->assertSee('Month</th>', false)->assertSee('<td class="small text-nowrap">Sep 2026</td>', false);
    $admin = rmaUser('admin');
    $store = rmaUser('store');

    $see($head, 'my-approvals');
    $see($raiser, 'index');
    $see($admin, 'my-approvals', ['tab' => 'all']);
    $this->actingAs($head)->post(route('store.stock.requisitions.stage-approve', $sheet))->assertSessionHasNoErrors();
    $see($head, 'my-approvals', ['tab' => 'done']);
    $see($store, 'my-approvals');
    $see($store, 'index');
});
