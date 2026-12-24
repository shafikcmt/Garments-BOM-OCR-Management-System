<?php

use App\Models\PaymentRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function praTabsUser(array $roles, array $permissions = []): User
{
    $user = User::factory()->create();
    foreach ($roles as $role) {
        Role::findOrCreate($role, 'web');
    }
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $user->syncRoles($roles);
    $user->givePermissionTo($permissions);

    return $user->fresh();
}

/** The keys of the tabs on the page, in order. */
function praTabKeys(string $html): array
{
    preg_match_all('/<a [^>]*data-pra-tab="([a-z_]+)"/', $html, $m);

    return $m[1];
}

it('opens every tab it offers to a supply chain approver', function () {
    $user = praTabsUser(['supply_chain'], ['pra.departmental.act']);
    $html = $this->actingAs($user)->get(route('supply_chain.payment_requests.index'))->assertOk()->getContent();
    $keys = praTabKeys($html);

    expect($keys)->toBe(['pending', 'requests', 'my_status', 'approvals', 'history', 'extra_columns']);

    foreach (\App\Support\PraTabs::for($user) as $key => $tab) {
        $page = $this->actingAs($user)->get($tab['url'])->assertOk()->getContent();
        expect(praTabKeys($page))->toBe($keys)
            ->and($page)->toMatch('/data-pra-tab="' . $key . '" class="pra-tab"\s+aria-current="page"/');
    }
});

it('offers no approval tab without the approval permission', function () {
    $user = praTabsUser(['supply_chain']);
    $user->revokePermissionTo($user->permissions);
    Role::findByName('supply_chain')->revokePermissionTo(Role::findByName('supply_chain')->permissions);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    $html = $this->actingAs($user->fresh())->get(route('supply_chain.payment_requests.index'))->getContent();

    expect(praTabKeys($html))->toBe(['pending', 'requests', 'my_status', 'extra_columns']);
});

it('shows only the approval tabs to an approver of another department', function () {
    $user = praTabsUser(['accounts'], ['pra.departmental.act']);
    $html = $this->actingAs($user)->get(route('pra_departmental.index'))->assertOk()->getContent();

    expect(praTabKeys($html))->toBe(['approvals', 'history'])
        ->and($html)->toContain('Payment Approvals');
});

it('gives supply chain one menu entry, not a second one for approvals', function () {
    $this->actingAs(praTabsUser(['supply_chain'], ['pra.departmental.act']));
    $sidebar = view('layouts.sidebar')->render();

    expect($sidebar)->toContain('Payment Requests')
        ->not->toContain('Payment Approvals')
        ->not->toContain('PRA Extra Columns');
});

it('opens the list tab from its address and keeps it while paging', function () {
    $user = praTabsUser(['supply_chain']);
    foreach (range(1, 21) as $n) {
        PaymentRequest::create(['request_no' => 'PRA-' . $n, 'created_by' => $user->id]);
    }

    $html = $this->actingAs($user)
        ->get(route('supply_chain.payment_requests.index', ['tab' => 'requests', 'buyer' => 'X']))
        ->assertOk()->getContent();

    expect($html)->toMatch('/data-pra-pane="pending"\s+hidden/')
        ->not->toMatch('/data-pra-pane="requests"\s+hidden/')
        ->toMatch('/href="[^"]*tab=requests[^"]*requests_page=2/');
});

it('opens every tab it offers to an admin, from one menu entry', function () {
    $user = praTabsUser(['admin']);
    $tabs = \App\Support\PraTabs::for($user);

    expect(array_keys($tabs))->toContain('history', 'admin_requests', 'steps', 'routing', 'extra_columns', 'settings');

    foreach ($tabs as $key => $tab) {
        $page = $this->actingAs($user)->get($tab['url'])->assertOk()->getContent();
        expect($page)->toMatch('/data-pra-tab="' . $key . '" class="pra-tab"\s+aria-current="page"/')
            ->and(substr_count($page, '<span class="sidebar-link-text">Payment Requests</span>'))->toBe(1);
    }
});

it('gives no payment entry to a user with no part in PRAs', function () {
    $this->actingAs(praTabsUser(['store']));

    expect(view('layouts.sidebar')->render())->not->toContain('Payment Approvals')->not->toContain('Payment Requests');
});

it('never shows the pages that raise a PRA to another role', function (string $role) {
    $user = praTabsUser([$role], ['pra.departmental.act', 'approve-pra']);
    $raising = [
        route('supply_chain.payment_requests.index'),
        route('supply_chain.payment_requests.preview'),
        route('supply_chain.payment_requests.my_status'),
    ];

    expect(array_keys(\App\Support\PraTabs::for($user)))
        ->not->toContain('pending')->not->toContain('requests')->not->toContain('my_status');

    $start = $role === 'admin' ? 'pra_departmental.all' : 'pra_departmental.index';
    $page = $this->actingAs($user)->get(route($start))->assertOk()->getContent();

    foreach ($raising as $url) {
        expect($page)->not->toContain($url);
        $this->actingAs($user)->get($url)->assertForbidden();
    }
})->with(['merchant', 'account', 'commercial', 'management', 'store', 'admin']);
