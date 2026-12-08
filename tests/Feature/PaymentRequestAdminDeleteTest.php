<?php

use App\Models\PaymentRequest;
use App\Models\User;
use Spatie\Permission\Models\Role;

function praDelUser(string $role): User
{
    Role::findOrCreate($role, 'web');

    return User::factory()->create(['status' => 1])->assignRole($role);
}

function praDel(string $status): PaymentRequest
{
    return PaymentRequest::create(['request_no' => 'PR-' . uniqid(), 'supplier_name' => 'X', 'buyer_name' => 'HUGO BOSS',
        'season_name' => 'FA-27', 'total_pi_amount' => 10, 'status' => $status]);
}

it('lets admin delete a draft PRA', function () {
    $pra = praDel('draft');

    $this->actingAs(praDelUser('admin'))->delete(route('admin.payment_requests.destroy', $pra))
        ->assertRedirect(route('supply_chain.payment_requests.index'));

    expect(PaymentRequest::find($pra->id))->toBeNull();
});

it('refuses to delete a completed or in-approval PRA', function (string $status) {
    $pra = praDel($status);

    $this->actingAs(praDelUser('admin'))->delete(route('admin.payment_requests.destroy', $pra))->assertSessionHas('warning');

    expect(PaymentRequest::find($pra->id))->not->toBeNull();
})->with(['completed', 'pending_approval']);

it('does not let a non-admin delete a PRA', function () {
    $pra = praDel('draft');

    $this->actingAs(praDelUser('supply_chain'))->delete(route('admin.payment_requests.destroy', $pra))->assertForbidden();

    expect(PaymentRequest::find($pra->id))->not->toBeNull();
});
