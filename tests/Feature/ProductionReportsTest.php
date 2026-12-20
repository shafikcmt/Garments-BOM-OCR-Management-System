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

it('sends the daily summary to active To and Cc recipients only', function () {
    \Illuminate\Support\Facades\Mail::fake();
    config(['mail.default' => 'smtp']);
    ProductionDprEntry::create(['report_date' => '2026-12-01', 'line_no' => 1, 'style' => 'A', 'plan_qty' => 100, 'output_qty' => 90, 'source' => 'upload', 'status' => 'approved']);

    \App\Models\ProductionMailRecipient::create(['email' => 'to@example.test', 'recipient_type' => 'to']);
    \App\Models\ProductionMailRecipient::create(['email' => 'cc@example.test', 'recipient_type' => 'cc']);
    \App\Models\ProductionMailRecipient::create(['email' => 'off@example.test', 'recipient_type' => 'to', 'is_active' => false]);

    $r = app(\App\Services\ProductionDailySummaryMailer::class)->send('2026-12-01');

    expect($r['ok'])->toBeTrue()->and($r['message'])->toContain('to@example.test')->and($r['message'])->not->toContain('off@example.test');
    \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\ProductionDailySummaryMail::class, fn ($m) => $m->hasTo('to@example.test') && $m->hasCc('cc@example.test') && ! $m->hasTo('off@example.test') && ! $m->hasCc('off@example.test'));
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

it('lets a manager add, change and remove mail recipients', function () {
    $m = prodUser(['production_reports.mail.manage']);
    $person = \App\Models\User::factory()->create(['name' => 'Rafiq Manager', 'email' => 'rafiq@example.test', 'status' => 1]);

    $this->actingAs($m)->get(route('production_reports.mail.index'))->assertOk();
    $this->actingAs($m)->post(route('production_reports.mail.store'), ['recipient_type' => 'cc', 'emails' => "a@example.test, B@example.test\nnot-an-email", 'user_ids' => [$person->id]])->assertSessionHas('success');

    expect(\App\Models\ProductionMailRecipient::count())->toBe(3);
    $a = \App\Models\ProductionMailRecipient::where('email', 'a@example.test')->first();
    expect($a->recipient_type)->toBe('cc')->and(\App\Models\ProductionMailRecipient::where('email', 'b@example.test')->exists())->toBeTrue();
    expect(app(\App\Services\ProductionDailySummaryMailer::class)->recipientLabels())->toContain('Rafiq Manager (rafiq@example.test) [CC]');

    $this->actingAs($m)->patch(route('production_reports.mail.update', $a), ['is_active' => 0]);
    $this->actingAs($m)->post(route('production_reports.mail.bulk'), ['ids' => [$a->id], 'action' => 'to']);
    expect($a->fresh()->is_active)->toBeFalse()->and($a->fresh()->recipient_type)->toBe('to');

    $this->actingAs($m)->patch(route('production_reports.mail.update', $a), ['remove' => 1]);
    expect(\App\Models\ProductionMailRecipient::where('email', 'a@example.test')->exists())->toBeFalse();

    $this->actingAs(prodUser(['production_reports.view']))->get(route('production_reports.mail.index'))->assertForbidden();
});

it('sends the scheduled summary once a day, only inside the chosen hour', function () {
    \Illuminate\Support\Facades\Mail::fake();
    config(['mail.default' => 'smtp']);
    ProductionDprEntry::create(['report_date' => '2026-12-01', 'line_no' => 1, 'style' => 'A', 'plan_qty' => 100, 'output_qty' => 90, 'source' => 'upload', 'status' => 'approved']);
    \App\Models\ProductionMailRecipient::create(['email' => 'to@example.test']);
    \App\Models\AppSetting::put('production_mail.send_time', '19:30');

    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-20 18:00', 'Asia/Dhaka'));
    $this->artisan('production:send-daily-summary --scheduled');
    \Illuminate\Support\Facades\Mail::assertNothingSent();

    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-20 19:35', 'Asia/Dhaka'));
    $this->artisan('production:send-daily-summary --scheduled');
    $this->artisan('production:send-daily-summary --scheduled');
    \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\ProductionDailySummaryMail::class, 1);
});

it('shows the overview, sewing and day pages with the common filters', function () {
    $u = prodUser(['production_reports.view']);
    ProductionDprEntry::create(['report_date' => '2026-12-01', 'line_no' => 1, 'style' => 'A', 'plan_qty' => 1000, 'output_qty' => 900, 'source' => 'upload', 'status' => 'approved']);
    ProductionDprEntry::create(['report_date' => '2026-12-01', 'line_no' => 8, 'style' => 'B', 'plan_qty' => 500, 'output_qty' => 600, 'source' => 'upload', 'status' => 'approved']);
    ProductionDprEntry::create(['report_date' => '2026-12-02', 'line_no' => 1, 'style' => 'A', 'plan_qty' => 1000, 'output_qty' => 950, 'source' => 'upload', 'status' => 'approved']);

    $this->actingAs($u)->get(route('production_reports.index', ['month' => '2026-12']))->assertOk()->assertSee('Production Overview')->assertSee('2,450')->assertSee('of 2,500');
    $this->actingAs($u)->get(route('production_reports.index', ['month' => '2026-12', 'up_to' => '2026-12-01']))->assertOk()->assertSee('of 1,500');
    $this->actingAs($u)->get(route('production_reports.index', ['month' => '2026-12', 'floor' => '8th']))->assertOk()->assertSee('of 2,000');
    $this->actingAs($u)->get(route('production_reports.production', ['month' => '2026-12']))->assertOk()->assertSee('Sewing Production');
    $this->actingAs($u)->get(route('production_reports.days', ['month' => '2026-12', 'date' => '2026-12-01']))->assertOk()->assertSee('Day-wise summary')->assertSee('Floor total');
    $this->actingAs($u)->get(route('production_reports.index', ['floor' => 'nope']))->assertSessionHasErrors('floor');
});

it('blocks the day and sewing pages without permission', function () {
    $this->actingAs(User::factory()->create())->get(route('production_reports.days'))->assertForbidden();
    $this->actingAs(User::factory()->create())->get(route('production_reports.production'))->assertForbidden();
});

it('does not claim success when the server only logs mail', function () {
    \Illuminate\Support\Facades\Mail::fake();
    config(['mail.default' => 'log']);
    ProductionDprEntry::create(['report_date' => '2026-12-01', 'line_no' => 1, 'style' => 'A', 'plan_qty' => 100, 'output_qty' => 90, 'source' => 'upload', 'status' => 'approved']);
    \App\Models\ProductionMailRecipient::create(['email' => 'a@example.com', 'recipient_type' => 'to', 'is_active' => true]);

    $r = app(\App\Services\ProductionDailySummaryMailer::class)->send();

    expect($r['ok'])->toBeFalse()->and($r['message'])->toContain('log mails only');
    \Illuminate\Support\Facades\Mail::assertNothingSent();
});

it('lets only admin save SMTP settings, keeps the password encrypted and applies them', function () {
    $this->actingAs(User::factory()->create())->get(route('admin.mail-settings.edit'))->assertForbidden();

    Role::findOrCreate('admin', 'web');
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->actingAs($admin)->get(route('admin.mail-settings.edit'))->assertOk()->assertSee('Mail (SMTP) Settings');
    $this->actingAs($admin)->put(route('admin.mail-settings.update'), [
        'enabled' => 1, 'host' => 'smtp.example.com', 'port' => 587, 'encryption' => 'tls', 'username' => 'u', 'password' => 'secret-pass',
        'from_address' => 'reports@example.com', 'from_name' => 'HAPL',
    ])->assertSessionHasNoErrors();

    expect(\App\Models\AppSetting::get('mail_smtp.password'))->not->toBe('secret-pass')->and(\App\Models\AppSetting::get('mail_smtp.password'))->not->toBe('');
    config(['mail.default' => 'log']);
    \App\Support\MailSettings::apply();
    expect(config('mail.default'))->toBe('smtp')->and(config('mail.mailers.smtp.host'))->toBe('smtp.example.com')->and(config('mail.mailers.smtp.password'))->toBe('secret-pass')->and(config('mail.from.address'))->toBe('reports@example.com');

    $this->actingAs($admin)->get(route('admin.mail-settings.edit'))->assertOk()->assertDontSee('secret-pass');
    $this->actingAs($admin)->put(route('admin.mail-settings.update'), ['enabled' => 1, 'host' => '', 'port' => 587, 'encryption' => 'tls', 'from_address' => ''])->assertSessionHasErrors(['host', 'from_address']);
});
