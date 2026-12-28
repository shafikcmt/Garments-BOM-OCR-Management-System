<?php

use App\Models\Department;
use App\Models\DepartmentRole;
use App\Models\User;
use App\Support\DepartmentOwnRole;
use App\Support\DepartmentRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::findOrCreate('admin', 'web');
    $this->admin = User::factory()->create()->assignRole('admin');
});

function ownRoleDepartment(string $key, string $label): Department
{
    return Department::create(['key' => $key, 'label' => $label, 'is_active' => true, 'sort_order' => 500]);
}

it('gives a new department a role, and a user can be created and sign in on it', function () {
    $this->actingAs($this->admin)->post(route('admin.departments.store'), ['label' => 'Quality'])
        ->assertSessionHasNoErrors();

    expect(DepartmentRoles::rolesFor('quality'))->toBe(['quality']);

    $this->get(route('admin.users.create'))->assertOk()->assertSee('data-department="quality"', false);

    $this->post(route('admin.users.store'), [
        'name' => 'QMS User', 'email' => 'qms@example.com', 'password' => 'secret-pass-1',
        'password_confirmation' => 'secret-pass-1', 'department' => 'quality', 'role' => 'quality', 'status' => 1,
    ])->assertSessionHasNoErrors();

    $user = User::where('email', 'qms@example.com')->firstOrFail();
    expect($user->getAllPermissions()->pluck('name')->sort()->values()->all())
        ->toBe(['store.requisition.create', 'store.requisition.view']);

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('store.stock.requisitions.index'));
    $this->get(route('store.stock.requisitions.index'))->assertOk();
});

it('repairs departments that already exist without a role and leaves the rest alone', function () {
    ownRoleDepartment('quality', 'Quality');
    ownRoleDepartment('ie', 'IE');
    $before = DepartmentRole::orderBy('id')->get(['department_key', 'role_name'])->toArray();

    (require database_path('migrations/2026_12_28_000001_give_every_department_a_role.php'))->up();

    expect(DepartmentRoles::rolesFor('quality'))->toBe(['quality'])
        ->and(DepartmentRoles::roleLabel('ie'))->toBe('IE')
        ->and(DepartmentRole::orderBy('id')->take(count($before))->get(['department_key', 'role_name'])->toArray())->toBe($before)
        ->and(DepartmentOwnRole::ensureAll())->toBe([]);
});

it('uses a matching unfiled role but never a reserved one or another department\'s', function () {
    Role::findOrCreate('quality control', 'web');
    Role::findOrCreate('merchant', 'web');
    ownRoleDepartment('quality_control', 'Quality Control');
    ownRoleDepartment('admin', 'Admin');
    ownRoleDepartment('merchant', 'Merchant');

    DepartmentOwnRole::ensureAll();

    expect(DepartmentRoles::rolesFor('quality_control'))->toBe(['quality control'])
        ->and(DepartmentRoles::rolesFor('admin'))->toBe(['admin_staff'])
        ->and(DepartmentRoles::rolesFor('merchant'))->toBe(['merchant_staff'])
        ->and(DepartmentRoles::departmentOf('merchant'))->toBe('merchandising');
});

it('keeps a role in its department when the role is renamed', function () {
    ownRoleDepartment('quality', 'Quality');
    DepartmentOwnRole::ensureAll();

    $this->actingAs($this->admin)
        ->put(route('admin.roles.update', Role::findByName('quality', 'web')), ['name' => 'qms'])
        ->assertSessionHasNoErrors();

    DepartmentRoles::refresh();
    expect(DepartmentRoles::rolesFor('quality'))->toBe(['qms']);
});
