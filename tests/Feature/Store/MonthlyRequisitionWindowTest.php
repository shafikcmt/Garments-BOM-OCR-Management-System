<?php

use App\Models\AppSetting;
use App\Models\IndentSection;
use App\Models\PurchaseRequisition;
use App\Models\StockItem;
use App\Models\User;
use App\Support\MonthlyRequisitionWindow as Window;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * A Monthly requisition may be SUBMITTED only inside the window (20th to month
 * end by default, set by Admin / Store). Individual has no window; a draft can
 * be saved any day. In-memory sqlite.
 */
beforeEach(function () {
    $this->approvers = requisitionApprovers();
    AppSetting::put(Window::KEY_START_DAY, '20'); // the real default
});

function winRaiser(): User
{
    $head = User::factory()->create()->assignRole(Role::findOrCreate('production', 'web'));
    $section = IndentSection::create(['name' => 'Cutting', 'department_key' => 'production', 'head_user_id' => $head->id, 'is_active' => true]);
    $user = User::factory()->create(['requisition_section_id' => $section->id])->assignRole(Role::findOrCreate('production', 'web'));
    foreach (['store.requisition.view', 'store.requisition.create'] as $p) {
        $user->givePermissionTo(Permission::findOrCreate($p, 'web'));
    }

    return $user;
}

function winPost(User $user, string $type, string $action = 'submit')
{
    $item = StockItem::firstOrCreate(['name' => 'Machine Oil'], ['uom' => 'Ltr', 'is_active' => true]);

    return test()->actingAs($user)->post(route('store.stock.requisitions.store'), [
        'action' => $action, 'mode' => PurchaseRequisition::MODE_MULTI, 'requisition_date' => '2026-10-05',
        'requisition_type' => $type,
        'items' => [['stock_item_id' => $item->id, 'qty_requested' => 5]],
    ]);
}

it('refuses a monthly submit before the 20th with the window message', function () {
    $this->travelTo(now('Asia/Dhaka')->setDate(2026, 11, 19)->setTime(12, 0));

    winPost(winRaiser(), 'monthly')->assertSessionHasErrors(['requisition_type' => Window::message()]);

    expect(PurchaseRequisition::count())->toBe(0)
        ->and(Window::message())->toContain('20th to the end of the month')->toContain('Individual');
});

it('accepts a monthly submit on the 20th and on the last day', function () {
    $user = winRaiser();

    foreach ([[2026, 11, 20], [2026, 11, 30]] as [$y, $m, $d]) {
        $this->travelTo(now('Asia/Dhaka')->setDate($y, $m, $d)->setTime(12, 0));
        winPost($user, 'monthly')->assertSessionHasNoErrors();
    }

    expect(PurchaseRequisition::count())->toBe(2);
});

it('never holds back an individual submit', function () {
    $this->travelTo(now('Asia/Dhaka')->setDate(2026, 11, 3)->setTime(12, 0));

    winPost(winRaiser(), 'individual')->assertSessionHasNoErrors();

    expect(PurchaseRequisition::count())->toBe(1);
});

it('lets a monthly draft be saved on any day', function () {
    $this->travelTo(now('Asia/Dhaka')->setDate(2026, 11, 3)->setTime(12, 0));

    winPost(winRaiser(), 'monthly', 'draft')->assertSessionHasNoErrors();

    expect(PurchaseRequisition::count())->toBe(1);
});

it('refuses submitting a monthly draft from the edit form outside the window', function () {
    $user = winRaiser();
    $this->travelTo(now('Asia/Dhaka')->setDate(2026, 11, 3)->setTime(12, 0));
    winPost($user, 'monthly', 'draft');
    $draft = PurchaseRequisition::firstOrFail();
    $item = StockItem::firstOrFail();

    $this->actingAs($user)->put(route('store.stock.requisitions.update', $draft), [
        'action' => 'submit', 'mode' => PurchaseRequisition::MODE_MULTI, 'requisition_date' => '2026-11-03',
        'items' => [['stock_item_id' => $item->id, 'qty_requested' => 5]],
    ])->assertSessionHasErrors('requisition_type');

    expect($draft->fresh()->status)->toBe(PurchaseRequisition::STATUS_DRAFT);
});

it('follows what Admin sets: closed switch and custom days', function () {
    $user = winRaiser();
    $this->travelTo(now('Asia/Dhaka')->setDate(2026, 11, 25)->setTime(12, 0));

    AppSetting::put(Window::KEY_ENABLED, '0');
    winPost($user, 'monthly')->assertSessionHasErrors('requisition_type');
    expect(Window::message())->toContain('currently closed');

    AppSetting::put(Window::KEY_ENABLED, '1');
    AppSetting::put(Window::KEY_START_DAY, '10');
    AppSetting::put(Window::KEY_END_DAY, '24');
    winPost($user, 'monthly')->assertSessionHasErrors('requisition_type'); // 25th is after 24th
    expect(Window::rangeText())->toBe('10th to 24th');

    AppSetting::put(Window::KEY_END_DAY, '28');
    winPost($user, 'monthly')->assertSessionHasNoErrors();
});

it('lets only Admin change the window, not the Store', function () {
    $this->withoutVite();
    $store = User::factory()->create()->assignRole(Role::findOrCreate('store', 'web'));
    $admin = User::factory()->create()->assignRole(Role::findOrCreate('admin', 'web'));

    $this->actingAs(winRaiser())->get(route('store.stock.requisitions.window.edit'))->assertForbidden();

    $this->actingAs($store)->get(route('store.stock.requisitions.window.edit'))->assertForbidden();
    $before = Window::startDay();
    $this->actingAs($store)->post(route('store.stock.requisitions.window.update'), [
        'enabled' => '1', 'start_day' => 15, 'end_day' => 0,
    ])->assertForbidden();
    expect(Window::startDay())->toBe($before);

    $this->actingAs($admin)->get(route('store.stock.requisitions.window.edit'))->assertOk();

    $this->actingAs($admin)->post(route('store.stock.requisitions.window.update'), [
        'enabled' => '1', 'start_day' => 15, 'end_day' => 0, 'message' => '',
    ])->assertSessionHasNoErrors();

    expect(Window::startDay())->toBe(15)->and(Window::endDay())->toBe(0);

    $this->actingAs($admin)->post(route('store.stock.requisitions.window.update'), [
        'enabled' => '1', 'start_day' => 20, 'end_day' => 10,
    ])->assertSessionHasErrors('end_day');
});

it('lets a draft of last month be submitted in the first days of the next month', function () {
    $user = winRaiser();
    $item = StockItem::firstOrCreate(['name' => 'Machine Oil'], ['uom' => 'Ltr', 'is_active' => true]);

    // Drafted on 25 November (any day is allowed for a draft).
    $this->travelTo(now('Asia/Dhaka')->setDate(2026, 11, 25)->setTime(12, 0));
    $this->actingAs($user)->post(route('store.stock.requisitions.store'), [
        'action' => 'draft', 'mode' => PurchaseRequisition::MODE_MULTI, 'requisition_date' => '2026-11-25', 'requisition_type' => 'monthly',
        'items' => [['stock_item_id' => $item->id, 'qty_requested' => 5]],
    ])->assertSessionHasNoErrors();
    $draft = PurchaseRequisition::firstOrFail();
    $submit = fn () => $this->actingAs($user)->put(route('store.stock.requisitions.update', $draft), [
        'action' => 'submit', 'mode' => PurchaseRequisition::MODE_MULTI, 'requisition_date' => '2026-11-25',
        'items' => [['stock_item_id' => $item->id, 'qty_requested' => 5]],
    ]);

    // The window is shut on 4 December (3 grace days: 1st to 3rd), and was refused before this fix on the 1st.
    $this->travelTo(now('Asia/Dhaka')->setDate(2026, 12, 4)->setTime(12, 0));
    $submit()->assertSessionHasErrors('requisition_type');
    expect(Window::message())->toContain('up to the 3rd');

    // On 2 December it goes in, as a sheet of November.
    $this->travelTo(now('Asia/Dhaka')->setDate(2026, 12, 2)->setTime(12, 0));
    $submit()->assertSessionHasNoErrors();
    expect($draft->fresh()->status)->toBe(PurchaseRequisition::STATUS_SUBMITTED)
        ->and($draft->fresh()->requisition_date->toDateString())->toBe('2026-11-25');
});

it('does not give grace to a sheet dated this month, a new sheet of an older month, or when grace is 0', function () {
    $this->travelTo(now('Asia/Dhaka')->setDate(2026, 12, 2)->setTime(12, 0));
    $dec = \Illuminate\Support\Carbon::parse('2026-12-01');
    $nov = \Illuminate\Support\Carbon::parse('2026-11-25');
    $oct = \Illuminate\Support\Carbon::parse('2026-10-25');

    expect(Window::isOpenFor($nov))->toBeTrue()
        ->and(Window::isOpenFor($dec))->toBeFalse()
        ->and(Window::isOpenFor($oct))->toBeFalse();

    AppSetting::put(Window::KEY_GRACE_DAYS, '0');
    expect(Window::isOpenFor($nov))->toBeFalse();

    // Inside the window nothing changes.
    AppSetting::put(Window::KEY_GRACE_DAYS, '3');
    $this->travelTo(now('Asia/Dhaka')->setDate(2026, 12, 20)->setTime(12, 0));
    expect(Window::isOpenFor($dec))->toBeTrue();
});

it('lets Admin set the grace days', function () {
    $admin = User::factory()->create()->assignRole(Role::findOrCreate('admin', 'web'));

    $this->actingAs($admin)->post(route('store.stock.requisitions.window.update'), [
        'enabled' => '1', 'start_day' => 20, 'end_day' => 0, 'grace_days' => 5,
    ])->assertSessionHasNoErrors();

    expect(Window::graceDays())->toBe(5);
});
