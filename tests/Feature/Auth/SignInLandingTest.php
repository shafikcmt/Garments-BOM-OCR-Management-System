<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** A person on the IE & Planning role, which gives nothing by itself. */
function planningUser(array $permissions = []): User
{
    Role::findOrCreate('ie & planning', 'web');
    $user = User::factory()->create()->assignRole('ie & planning');

    foreach ($permissions as $permission) {
        $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }

    return $user;
}

beforeEach(fn () => $this->withoutVite());

it('signs an IE & Planning user in, lands them on a page that opens, and signs them out', function () {
    $user = planningUser([
        'production_reports.line_plan.view', 'production_reports.line_plan.create',
        'production_reports.dpr.view', 'production_reports.dpr.create',
        'production_reports.shipment.view', 'production_reports.shipment.create',
        'production_reports.view',
    ]);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));

    $this->get('/dashboard')->assertRedirect(route('production_reports.index'));
    $this->get(route('production_reports.index'))->assertOk()->assertSee(route('logout'), false);

    $this->post('/logout')->assertRedirect(route('login'));
    $this->assertGuest();
});

it('lands a person with one production switch on that page', function (array $permissions, string $route) {
    $this->actingAs(planningUser($permissions));

    $this->get('/dashboard')->assertRedirect(route($route));
    $this->get(route($route))->assertOk();
})->with([
    'DHU' => [['production_reports.dhu.view', 'production_reports.dhu.create'], 'production_reports.dhu'],
    'shipment' => [['production_reports.shipment.view'], 'production_reports.shipment'],
    'machine' => [['production_reports.machine.view'], 'production_reports.machine'],
    'line plan' => [['production_reports.line_plan.view'], 'production_reports.plan'],
    'DPR upload' => [['production_reports.dpr.view', 'production_reports.dpr.create'], 'production_reports.upload'],
]);

it('lands a person with no access on their profile, not on an error page', function () {
    $this->actingAs(planningUser());

    $this->get('/dashboard')->assertRedirect(route('profile.edit'));
    $this->get(route('profile.edit'))->assertOk()
        ->assertSee('Your account has no start page yet')
        ->assertSee(route('logout'), false);
});

it('offers Logout on an error page to someone signed in', function () {
    $this->actingAs(planningUser())->get(route('admin.users.index'))
        ->assertForbidden()
        ->assertSee(route('logout'), false);
});

it('opens a fresh login page when a sign-in or sign-out page was open too long', function () {
    // The token check is skipped under tests, so raise what it raises.
    Route::middleware('web')->post('/login', fn () => throw new Illuminate\Session\TokenMismatchException);
    Route::middleware('web')->post('/logout', fn () => throw new Illuminate\Session\TokenMismatchException);
    Route::middleware('web')->post('/other-form', fn () => throw new Illuminate\Session\TokenMismatchException);

    $this->post('/login', ['email' => 'a@example.com', 'password' => 'secret'])
        ->assertRedirect(route('login'))->assertSessionHasErrors('email')
        ->assertSessionHasInput('email', 'a@example.com')->assertSessionMissing('_old_input.password');
    $this->post('/logout')->assertRedirect(route('login'));
    $this->post('/other-form')->assertStatus(419);
});
