<?php

use App\Models\ProductionDprEntry;
use App\Models\ProductionLinePlan;
use App\Models\User;
use App\Services\ProductionReportService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function prodUser(array $perms): User
{
    $u = User::factory()->create();
    foreach ($perms as $p) {
        Permission::findOrCreate($p, 'web');
        $u->givePermissionTo($p);
    }

    return $u;
}

it('blocks production reports without permission', function () {
    $this->actingAs(User::factory()->create())->get(route('production_reports.index'))->assertForbidden();
});

it('lets a user open only the screens they were given', function () {
    $u = prodUser(['production_reports.view']);

    $this->actingAs($u)->get(route('production_reports.index'))->assertOk();
    $this->actingAs($u)->get(route('production_reports.upload'))->assertForbidden();
    $this->actingAs($u)->get(route('production_reports.entry'))->assertForbidden();
});

it('summarises output against plan', function () {
    ProductionDprEntry::create(['report_date' => '2026-12-01', 'line_no' => 1, 'style' => 'A', 'plan_qty' => 1000, 'output_qty' => 900, 'source' => 'upload', 'status' => 'approved']);
    ProductionDprEntry::create(['report_date' => '2026-12-01', 'line_no' => 2, 'style' => 'B', 'plan_qty' => 500, 'output_qty' => 0, 'source' => 'upload', 'status' => 'approved']);
    ProductionDprEntry::create(['report_date' => '2026-12-01', 'line_no' => 3, 'style' => 'C', 'plan_qty' => 500, 'output_qty' => 700, 'source' => 'entry', 'status' => 'draft']);

    $d = app(ProductionReportService::class)->build('2026-12', 'any');

    expect($d['kpi']['plan'])->toBe(1500)
        ->and($d['kpi']['output'])->toBe(900)   // the draft row is not counted
        ->and($d['kpi']['zero_days'])->toBe(1);
});

it('saves a daily entry and keeps blank output out', function () {
    $u = prodUser(['production_reports.view', 'production_reports.dpr.view', 'production_reports.dpr.create']);

    $this->actingAs($u)->post(route('production_reports.entry.store'), [
        'report_date' => '2026-12-02', 'action' => 'save',
        'rows' => [
            ['line_no' => 1, 'style' => 'A', 'plan_qty' => 100, 'output_qty' => 90],
            ['line_no' => 2, 'style' => 'B', 'plan_qty' => 100, 'output_qty' => ''],
        ],
    ])->assertRedirect();

    expect(ProductionDprEntry::count())->toBe(1);
});

it('shows the module access overview to admin only', function () {
    $this->actingAs(User::factory()->create())->get(route('admin.module-access.index'))->assertForbidden();

    Role::findOrCreate('admin', 'web');
    $this->actingAs(User::factory()->create()->assignRole('admin'))->get(route('admin.module-access.index'))->assertOk();
});
