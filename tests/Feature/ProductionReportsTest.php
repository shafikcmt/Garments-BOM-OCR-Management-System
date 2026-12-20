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

it('works out DHU and shows the DHU page', function () {
    \App\Models\ProductionDhuEntry::create(['report_date' => '2026-12-01', 'line_no' => 1, 'style' => 'A', 'colour' => '', 'check_qty' => 200, 'pass_qty' => 150, 'total_defects' => 20, 'defects' => ['UPDOWN' => 12, 'SKIP STC' => 8], 'source' => 'upload', 'status' => 'approved']);

    $d = app(\App\Services\ProductionQualityShipmentService::class)->dhu('2026-12');
    expect($d['kpi']['dhu'])->toBe(10.0)->and($d['top_defects'][0]['name'])->toBe('UPDOWN');

    $this->actingAs(prodUser(['production_reports.dhu.view']))->get(route('production_reports.dhu', ['month' => '2026-12']))->assertOk()->assertSee('UPDOWN');
});

it('summarises shipment and flags dates that passed without full shipment', function () {
    \App\Models\ProductionShipmentRow::create(['ex_factory_date' => '2026-12-01', 'buyer' => 'X', 'style' => 'S1', 'order_qty' => 100, 'pack_qty' => 100, 'ship_qty' => 60, 'source' => 'upload']);
    \App\Models\ProductionShipmentFob::create(['ex_factory_date' => '2026-12-01', 'order_status' => 'CONFIRMED', 'ship_status' => 'Ship', 'plan_fob' => 1000, 'ship_fob' => 600]);

    $d = app(\App\Services\ProductionQualityShipmentService::class)->shipment('2026-12', \Carbon\Carbon::parse('2026-12-10'));
    expect($d['kpi']['balance'])->toBe(40)->and($d['kpi']['late_dates'])->toBe(1)->and($d['kpi']['fob_pct'])->toBe(60.0);

    $this->actingAs(prodUser(['production_reports.shipment.view']))->get(route('production_reports.shipment', ['month' => '2026-12']))->assertOk();
});

it('sends the daily summary only to active users who may receive it', function () {
    \Illuminate\Support\Facades\Mail::fake();
    ProductionDprEntry::create(['report_date' => '2026-12-01', 'line_no' => 1, 'style' => 'A', 'plan_qty' => 100, 'output_qty' => 90, 'source' => 'upload', 'status' => 'approved']);

    $in = prodUser(['production_reports.mail.receive']);
    $out = prodUser([]);
    $off = prodUser(['production_reports.mail.receive']);
    $off->update(['status' => 0]);

    $r = app(\App\Services\ProductionDailySummaryMailer::class)->send('2026-12-01');

    expect($r['ok'])->toBeTrue();
    \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\ProductionDailySummaryMail::class, fn ($m) => $m->hasTo($in->email) && ! $m->hasTo($out->email) && ! $m->hasTo($off->email));
});

it('renders the summary mail and refuses to send with no recipients', function () {
    ProductionDprEntry::create(['report_date' => '2026-12-01', 'line_no' => 1, 'style' => 'A', 'plan_qty' => 100, 'output_qty' => 90, 'source' => 'upload', 'status' => 'approved']);

    $data = app(\App\Services\ProductionDailySummary::class)->build('2026-12-01');
    $html = (new \App\Mail\ProductionDailySummaryMail($data, 'https://example.test'))->render();
    expect($html)->toContain('Daily Production Summary')->toContain('90');

    expect(app(\App\Services\ProductionDailySummaryMailer::class)->send('2026-12-01')['ok'])->toBeFalse();
});

it('imports an upload once even if confirm is pressed twice', function () {
    $u = prodUser(['production_reports.upload.create']);
    $up = \App\Models\ProductionReportUpload::create(['type' => 'dpr', 'original_name' => 'x.xlsx', 'path' => 'production-reports/none.xlsx', 'status' => 'importing', 'row_count' => 1, 'uploaded_by' => $u->id]);

    $this->actingAs($u)->post(route('production_reports.upload.confirm', $up))->assertNotFound();
});

it('names the people who received the summary mail', function () {
    $r = \App\Models\User::factory()->create(['name' => 'Rafiq Manager', 'email' => 'rafiq@example.test', 'status' => 1]);
    $r->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('production_reports.mail.receive'));

    expect(app(\App\Services\ProductionDailySummaryMailer::class)->recipientLabels())->toContain('Rafiq Manager (rafiq@example.test)');
});
