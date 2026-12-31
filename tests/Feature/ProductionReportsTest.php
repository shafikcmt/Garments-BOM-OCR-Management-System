<?php

use App\Models\ProductionDhuEntry;
use App\Models\ProductionDprEntry;
use App\Models\ProductionLinePlan;
use App\Models\ProductionReportUpload;
use App\Models\User;
use App\Services\ProductionDataGaps;
use App\Services\ProductionReportService;
use Carbon\Carbon;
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
    config(['production.manual_entry' => true]);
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
    $mail = new \App\Mail\ProductionDailySummaryMail($data);
    $html = $mail->render();
    expect($html)->toContain('Daily Production Report')->toContain('90')
        ->toContain('Line-wise Production Today')->toContain('Daily Production This Month')->toContain('Line-wise Production This Month')
        ->not->toContain('<a href')->not->toContain('Open full dashboard');

    // The full report goes with the mail as PDF and Excel, because many people on the list have no login.
    expect(collect($mail->attachments())->map(fn ($a) => $a->as)->all())->toBe(['production-report-2026-12-01.pdf', 'production-report-2026-12-01.xlsx']);
    expect(substr($mail->pdf(), 0, 4))->toBe('%PDF')->and(substr($mail->excel(), 0, 2))->toBe('PK');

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

it('totals the day table the same way as the overview', function () {
    $dpr = fn (string $date, int $line, int $plan, int $out) => ProductionDprEntry::create(['report_date' => $date, 'line_no' => $line, 'style' => 'A', 'plan_qty' => $plan, 'output_qty' => $out, 'source' => 'upload', 'status' => 'approved']);
    $dpr('2026-12-01', 1, 1000, 960);
    $dpr('2026-12-01', 8, 500, 500);
    $dpr('2026-12-02', 1, 1000, 700);
    foreach (['2026-12-01' => [0.30, 0.20, 100], '2026-12-02' => [0.30, 0.30, 300]] as $date => [$plan, $actual, $allocated]) {
        \App\Models\ProductionDprDayTotal::create(['report_date' => $date, 'plan_eff' => $plan, 'actual_eff' => $actual, 'allocated' => $allocated]);
    }
    \App\Models\ProductionBuildupDay::create(['report_date' => '2026-12-01', 'stage' => 'cutting', 'plan_qty' => 1000, 'actual_qty' => 900]);

    $service = app(\App\Services\ProductionOverviewService::class);
    $days = $service->days('2026-12');
    $overview = $service->build('2026-12');

    expect($days['total'])->toMatchArray(['dpr_plan' => 2500, 'output' => 2160, 'pct' => 86.4, 'eff' => null, 'finishing' => null, 'ship_order' => null])
        ->and($days['total']['floors'])->toBe(['8th' => 83.0, '9th' => 100.0, '6th' => null])
        ->and($days['total']['cutting']['pct'])->toBe($overview['stages']['cutting']['pct'])
        ->and($days['total']['eff'])->toBe($overview['sewing']['eff'])
        ->and($days['total']['pct'])->toBe($overview['sewing']['pct']);

    $page = $this->actingAs(prodUser(['production_reports.view']));
    $page->get(route('production_reports.days', ['month' => '2026-12', 'date' => '2026-12-01']))->assertOk()
        ->assertSee('Month to date')->assertSee('Best day')->assertSee('Tuesday, 1 December 2026')
        ->assertSeeInOrder(['data-tone="success"', 'data-tone="danger"'], false);
    // One floor: the floor comparison columns are left out.
    $page->get(route('production_reports.days', ['month' => '2026-12', 'floor' => '8th']))->assertOk()->assertDontSee('Floors, % of plan');
    $page->get(route('production_reports.days', ['month' => '2026-11']))->assertOk()->assertSee('No production data for November 2026');
});

it('shows only the Machine Efficiency figure on the cards, the day table and the sewing page', function () {
    foreach (['2026-12-01' => 1, '2026-12-02' => 1, '2026-12-03' => 1] as $date => $line) {
        ProductionDprEntry::create(['report_date' => $date, 'line_no' => $line, 'style' => 'A', 'plan_qty' => 100, 'output_qty' => 100, 'smv' => 6, 'operators' => 2, 'work_hours' => 10, 'source' => 'upload', 'status' => 'approved']);
        \App\Models\ProductionDprDayTotal::create(['report_date' => $date, 'plan_eff' => 0.6, 'actual_eff' => 0.5, 'allocated' => 20]);
    }
    $machine = fn (string $date, int $line, int $output, int $minutes) => \App\Models\ProductionMachineEntry::create(['report_date' => $date, 'line_no' => $line, 'machines' => 10, 'buyer' => 'B', 'style' => 'A', 'smv' => 10, 'output_qty' => $output, 'available_min' => $minutes]);
    $machine('2026-12-01', 1, 100, 4000);
    $machine('2026-12-01', 2, 0, 4000); // stood still: not in the figure
    $machine('2026-12-02', 1, 100, 5000);

    $service = app(\App\Services\ProductionOverviewService::class);
    $overview = $service->build('2026-12');
    $days = $service->days('2026-12');
    $detail = $service->dayDetail('2026-12', '2026-12-01');
    $tile = collect($service->cards($overview)['tiles'])->firstWhere('key', 'efficiency');

    // 2,000 earned of 9,000 minutes; 3 Dec is not in the Excel and stays empty.
    expect($overview['daily']->pluck('eff')->all())->toBe([25.0, 20.0, null])
        ->and($days['rows']->pluck('eff')->all())->toBe([25.0, 20.0, null])
        ->and([$overview['sewing']['eff'], $days['total']['eff'], $overview['floors']['8th']['eff'], $overview['lines'][0]['eff'], app(ProductionReportService::class)->build('2026-12')['kpi']['eff']])->toBe([22.2, 22.2, 22.2, 22.2, 22.2])
        ->and([$detail['floors']['8th']['total']['eff'], $detail['floors']['8th']['rows'][0]['eff']])->toBe([25.0, 25.0])
        ->and($tile)->toMatchArray(['label' => 'Efficiency', 'value' => '22.2%', 'of' => 'target 35%', 'delta' => '−12.8 pp vs target', 'note' => 'Data to 2 Dec', 'tone' => 'danger'])
        ->and(array_column($service->cards($overview)['stats'], 'label'))->toBe(['Main reason lines stop', 'Zero-output days', 'Shipment risk', 'Output per day', 'Per running line', 'Style changes']);
});

it('shows planned style changes from the Line Plan next to the actual ones', function () {
    $day = fn (string $date, string $planned, string $made) => [
        ProductionDprEntry::create(['report_date' => $date, 'line_no' => 1, 'style' => $made, 'plan_qty' => 100, 'output_qty' => 100, 'source' => 'upload', 'status' => 'approved']),
        \App\Models\ProductionLinePlan::create(['plan_date' => $date, 'line_no' => 1, 'style' => $planned, 'plan_qty' => 100, 'source' => 'upload']),
    ];
    $day('2026-12-01', 'A', 'A');
    $day('2026-12-02', 'A', 'B');
    $day('2026-12-03', 'B', 'A');
    // A coming day has no DPR yet, so its planned change is not counted.
    \App\Models\ProductionLinePlan::create(['plan_date' => '2026-12-05', 'line_no' => 1, 'style' => 'C', 'plan_qty' => 100, 'source' => 'upload']);
    $service = app(\App\Services\ProductionOverviewService::class);
    $stat = fn () => collect($service->cards($service->build('2026-12'))['stats'])->firstWhere('label', 'Style changes');

    expect($stat())->toMatchArray(['value' => '2', 'sub' => 'plan 1, 2 per line', 'sub_tone' => 'neg']);
    \App\Models\ProductionLinePlan::query()->delete();
    expect($stat())->toMatchArray(['sub' => '2 per line', 'sub_tone' => '']);
});

it('shows every view of the sewing, DHU and shipment pages', function () {
    ProductionDprEntry::create(['report_date' => '2026-12-01', 'line_no' => 1, 'style' => 'A', 'plan_qty' => 1000, 'output_qty' => 700, 'source' => 'upload', 'status' => 'approved']);
    ProductionDhuEntry::create(['report_date' => '2026-12-01', 'floor' => '8th', 'line_no' => 1, 'buyer' => 'B', 'style' => 'A', 'colour' => 'C', 'check_qty' => 100, 'pass_qty' => 91, 'total_defects' => 9, 'defects' => ['UPDOWN' => 9], 'source' => 'upload', 'status' => 'approved']);
    $row = fn (string $date, string $style, int $ship, string $source) => \App\Models\ProductionShipmentRow::create(['ex_factory_date' => $date, 'buyer' => 'B', 'style' => $style, 'order_qty' => 100, 'ship_qty' => $ship, 'source' => $source]);
    $row('2026-12-01', 'LATE1', 60, 'upload');
    $row('2026-12-02', 'DONE1', 100, 'entry');
    $row('2026-12-30', 'NEXT1', 0, 'upload');
    $this->travelTo(Carbon::parse('2026-12-20 10:00', 'Asia/Dhaka'));
    $this->actingAs(prodUser(['production_reports.view', 'production_reports.dhu.view', 'production_reports.shipment.view', 'production_reports.shipment.create']));

    foreach (['summary' => 'Daily plan vs actual', 'daily' => 'data-tone="danger"', 'lines' => 'Review =', 'compare' => 'Upload vs entry'] as $view => $text) {
        $this->get(route('production_reports.production', ['month' => '2026-12', 'view' => $view, 'source' => $view === 'compare' ? 'compare' : 'any']))->assertOk()->assertSee($text, false);
    }
    $this->get(route('production_reports.dhu', ['month' => '2026-12']))->assertOk()->assertSee('Above goal')->assertSee('Line-wise DHU')->assertSee('9%');
    // Late, not due yet, shipped: only the late date is red. Only a typed row can be deleted, and manual entry stays off.
    $page = $this->get(route('production_reports.shipment', ['month' => '2026-12']))->assertOk()
        ->assertSeeInOrder(['data-tone="danger"', 'data-tone="success"', 'data-tone="secondary"', 'Next ex-factory dates', 'Replace by upload', 'Delete'], false)
        ->assertDontSee('Add or update a shipment row');
    expect(substr_count($page->getContent(), 'Remove this shipment row?'))->toBe(1);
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

// Entry points given per person from Admin > Users (Production Data Entry switches).

function seedProductionPermissions(): void
{
    foreach (['view', 'line_plan.view', 'line_plan.create', 'dpr.view', 'dpr.create', 'dhu.view', 'dhu.create', 'shipment.view', 'shipment.create', 'machine.view', 'machine.create', 'upload.create'] as $p) {
        Permission::findOrCreate('production_reports.'.$p, 'web');
    }
}

it('lets a DHU entry person upload only DHU files and not open the overview', function () {
    $u = prodUser(['production_reports.dhu.view', 'production_reports.dhu.create']);

    expect(ProductionReportUpload::allowedTypes($u))->toBe(['dhu']);

    $this->actingAs($u)->get(route('production_reports.upload'))->assertOk()
        ->assertSee('Daily Sewing DHU Report')->assertDontSee('Style Wise Shipment Plan');
    $this->actingAs($u)->get(route('production_reports.dhu'))->assertOk();
    $this->actingAs($u)->get(route('production_reports.index'))->assertForbidden();
    $this->actingAs($u)->get(route('production_reports.shipment'))->assertForbidden();

    // A file of another type is refused by the server too.
    $this->actingAs($u)->post(route('production_reports.upload.store'), ['type' => 'shipment'])->assertSessionHasErrors('type');
});

it('refuses to confirm or cancel an upload of a type the person may not upload', function () {
    $u = prodUser(['production_reports.dhu.view', 'production_reports.dhu.create']);
    $up = ProductionReportUpload::create(['type' => 'shipment', 'original_name' => 'x.xlsx', 'path' => 'production-reports/none.xlsx', 'status' => 'pending', 'row_count' => 1, 'uploaded_by' => $u->id]);

    $this->actingAs($u)->post(route('production_reports.upload.confirm', $up))->assertForbidden();
    $this->actingAs($u)->post(route('production_reports.upload.cancel', $up))->assertForbidden();
    expect($up->fresh()->status)->toBe('pending');
});

it('keeps Upload Excel meaning every file type', function () {
    $u = prodUser(['production_reports.upload.create']);

    expect(ProductionReportUpload::allowedTypes($u))->toBe(array_keys(ProductionReportUpload::TYPES));
});

it('blocks upload for a person with no entry right', function () {
    $this->actingAs(prodUser(['production_reports.view']))->get(route('production_reports.upload'))->assertForbidden();
});

it('gives production entry points from the user form switches', function () {
    seedProductionPermissions();
    Role::findOrCreate('admin', 'web');
    Role::findOrCreate('merchant', 'web');
    $admin = User::factory()->create(['status' => 1])->assignRole('admin');
    $user = User::factory()->create(['status' => 1])->assignRole('merchant');

    $this->actingAs($admin)->get(route('admin.users.edit', $user))->assertOk()
        ->assertSee('Production Data Entry')->assertSee('DHU Quality Upload');

    $base = ['name' => $user->name, 'email' => $user->email, 'status' => 1, 'department' => 'merchandising', 'role' => 'merchant', 'portal_access_control' => 1];

    $this->actingAs($admin)->put(route('admin.users.update', $user), $base + ['portal_access' => ['production_dhu' => 1, 'production_shipment' => 1]])
        ->assertSessionHasNoErrors();

    $user = $user->fresh();
    expect($user->can('production_reports.dhu.create'))->toBeTrue()
        ->and($user->can('production_reports.shipment.create'))->toBeTrue()
        ->and($user->can('production_reports.view'))->toBeFalse()
        ->and(ProductionReportUpload::allowedTypes($user))->toBe(['dhu', 'shipment']);

    $this->actingAs($admin)->put(route('admin.users.update', $user), $base + [
        'portal_access' => ['production_shipment' => 1],
        'portal_access_was' => ['production_dhu' => 1, 'production_shipment' => 1],
    ])->assertSessionHasNoErrors();

    expect($user->fresh()->can('production_reports.dhu.create'))->toBeFalse();
});

it('does not remove a partial grant when its switch was already off', function () {
    seedProductionPermissions();
    Role::findOrCreate('admin', 'web');
    Role::findOrCreate('merchant', 'web');
    $admin = User::factory()->create(['status' => 1])->assignRole('admin');
    $user = User::factory()->create(['status' => 1])->assignRole('merchant');
    $user->givePermissionTo('production_reports.dhu.view'); // view only, from the matrix

    $this->actingAs($admin)->put(route('admin.users.update', $user), [
        'name' => $user->name, 'email' => $user->email, 'status' => 1, 'department' => 'merchandising', 'role' => 'merchant',
        'portal_access_control' => 1, 'portal_access_was' => ['production_dhu' => 0],
    ])->assertSessionHasNoErrors();

    expect($user->fresh()->can('production_reports.dhu.view'))->toBeTrue();
});

it('lists working days with no submitted DHU or DPR, ignoring drafts and days without plan', function () {
    $now = Carbon::parse('2026-12-20 10:00', 'Asia/Dhaka');
    foreach (['2026-12-15', '2026-12-16', '2026-12-17'] as $d) {
        ProductionLinePlan::create(['plan_date' => $d, 'line_no' => 1, 'style' => 'A', 'plan_qty' => 100, 'source' => 'entry']);
    }
    ProductionLinePlan::create(['plan_date' => '2026-12-25', 'line_no' => 1, 'style' => 'A', 'plan_qty' => 100, 'source' => 'entry']);
    ProductionDhuEntry::create(['report_date' => '2026-12-15', 'line_no' => 1, 'style' => 'A', 'check_qty' => 10, 'source' => 'entry', 'status' => 'submitted']);
    ProductionDhuEntry::create(['report_date' => '2026-12-16', 'line_no' => 1, 'style' => 'A', 'check_qty' => 10, 'source' => 'entry', 'status' => 'draft']);

    $gaps = app(ProductionDataGaps::class)->for(['dhu', 'dpr', 'line_plan', 'shipment'], $now);

    expect($gaps['dhu']['raw_days'])->toBe(['2026-12-16', '2026-12-17'])
        ->and($gaps['dpr']['raw_days'])->toBe(['2026-12-15', '2026-12-16', '2026-12-17'])
        ->and($gaps)->not->toHaveKey('line_plan')   // plan runs past today
        ->and($gaps)->toHaveKey('shipment');
});

it('shows a person only the missing data they work with', function () {
    ProductionLinePlan::create(['plan_date' => Carbon::now('Asia/Dhaka')->subDays(2)->toDateString(), 'line_no' => 1, 'style' => 'A', 'plan_qty' => 100, 'source' => 'entry']);
    $u = prodUser(['production_reports.dhu.view', 'production_reports.dhu.create']);

    $this->actingAs($u)->get(route('production_reports.dhu'))->assertOk()
        ->assertSee('Missing data')->assertSee('DHU Quality')->assertDontSee('Daily Production (DPR):');
});

it('shows the same headline cards on the overview page and in the mail', function () {
    ProductionDprEntry::create(['report_date' => '2026-12-01', 'line_no' => 1, 'style' => 'A', 'plan_qty' => 1000, 'output_qty' => 800, 'source' => 'upload', 'status' => 'approved']);

    $svc = app(\App\Services\ProductionOverviewService::class);
    $cards = $svc->cards($svc->build('2026-12', '2026-12-01'));
    $sewing = collect($cards['tiles'])->firstWhere('key', 'sewing');
    expect(collect($cards['tiles'])->pluck('key')->all())->toBe(['cutting', 'sewing', 'finishing', 'shipped', 'efficiency', 'dhu'])
        ->and($sewing['value'])->toBe('800')->and($sewing['pct'])->toBe('80%')->and($sewing['status'])->toBe('Behind')
        ->and(collect($cards['tiles'])->firstWhere('key', 'cutting')['has'])->toBeFalse();

    $this->actingAs(prodUser(['production_reports.view']))->get(route('production_reports.index', ['month' => '2026-12']))
        ->assertOk()->assertSee('Floor-wise Performance')->assertSee('80%')->assertSee('Behind');

    $html = (new \App\Mail\ProductionDailySummaryMail(app(\App\Services\ProductionDailySummary::class)->build('2026-12-01')))->render();
    expect($html)->toContain('Whole Factory, Month to Date')->toContain('Floor-wise Performance')->toContain('80%')->toContain('Behind');
});

it('skips a marked off day in the missing-data alert, and only a plan editor can mark one', function () {
    $now = Carbon::parse('2026-12-20 10:00', 'Asia/Dhaka');
    foreach (['2026-12-16', '2026-12-17'] as $d) {
        ProductionLinePlan::create(['plan_date' => $d, 'line_no' => 1, 'style' => 'A', 'plan_qty' => 100, 'source' => 'entry']);
    }

    $viewer = prodUser(['production_reports.line_plan.view']);
    $this->actingAs($viewer)->post(route('production_reports.off_days.store'), ['off_date' => '2026-12-17'])->assertForbidden();

    $editor = prodUser(['production_reports.line_plan.view', 'production_reports.line_plan.create']);
    $this->actingAs($editor)->post(route('production_reports.off_days.store'), ['off_date' => '2026-12-17', 'reason' => 'Holiday'])
        ->assertRedirect(route('production_reports.plan', ['month' => '2026-12']));

    expect(app(ProductionDataGaps::class)->for(['dpr'], $now)['dpr']['raw_days'])->toBe(['2026-12-16']);
    $this->actingAs($editor)->get(route('production_reports.plan', ['month' => '2026-12']))->assertOk()->assertSee('17 Dec · Thu')->assertSee('Holiday');

    $this->actingAs($editor)->delete(route('production_reports.off_days.destroy', \App\Models\ProductionOffDay::first()))->assertRedirect();
    expect(app(ProductionDataGaps::class)->for(['dpr'], $now)['dpr']['raw_days'])->toBe(['2026-12-16', '2026-12-17']);
});

it('raises a low memory limit before reading a DPR workbook, and never lowers a higher one', function () {
    $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
    $sheet = $book->getActiveSheet()->setTitle('1-Dec');
    $sheet->setCellValue('A1', '2026-12-01');
    $sheet->fromArray([['Line no.', 'Buyer', 'Style', 'Build up', 'Production'], [1, 'X', 'S1', 100, 90]], null, 'A3');
    $path = tempnam(sys_get_temp_dir(), 'dpr').'.xlsx';
    \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($book, 'Xlsx')->save($path);

    $before = ini_get('memory_limit');

    try {
        ini_set('memory_limit', '512M');
        $parsed = app(\App\Services\ProductionReportImport::class)->parse('dpr', $path);
        expect($parsed['rows'])->toHaveCount(1)->and($parsed['rows'][0]['output_qty'])->toBe(90)
            ->and(ini_get('memory_limit'))->toBe('768M');

        ini_set('memory_limit', '1G');
        app(\App\Services\ProductionReportImport::class)->parse('dpr', $path);
        expect(ini_get('memory_limit'))->toBe('1G');
    } finally {
        ini_set('memory_limit', $before);
        @unlink($path);
    }
});

it('shows the real upload size limit and the upload time in local time', function () {
    $u = prodUser(['production_reports.upload.create']);
    $up = ProductionReportUpload::create(['type' => 'dpr', 'original_name' => 'x.xlsx', 'path' => 'production-reports/none.xlsx', 'status' => 'imported', 'row_count' => 1, 'uploaded_by' => $u->id]);
    $up->forceFill(['created_at' => '2026-12-22 08:32:00'])->save();

    preg_match('/data-limit="(\d+)"/', $this->actingAs($u)->get(route('production_reports.upload'))->assertOk()->assertSee('22-DEC-2026, 02:32 PM')->getContent(), $m);

    expect((int) $m[1])->toBeGreaterThan(0)->toBeLessThanOrEqual(20480 * 1024);
});

it('replaces the month\'s shipment plan so a style that moved date is not counted twice', function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    $u = prodUser(['production_reports.upload.create']);

    $import = function (array $styles, array $fob) use ($u) {
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $xl = fn (string $d) => \PhpOffice\PhpSpreadsheet\Shared\Date::PHPToExcel(new DateTime($d));
        $month = $book->getActiveSheet()->setTitle('Month wise');
        $month->fromArray([['Ex-Factory Date', 'IHOD', 'Buyer', 'Style', 'Shipment', 'Order QTY', 'Cutting', 'Input', 'Output', 'Pack', 'Ship QTY']]);
        foreach ($styles as $i => [$date, $style, $order, $ship]) {
            $month->fromArray([[$xl($date), null, 'Macys', $style, 'Ship', $order, 0, 0, 0, 0, $ship]], null, 'A'.($i + 2), true);
            $month->getStyle('A'.($i + 2))->getNumberFormat()->setFormatCode('m/d/yyyy');
        }
        $summary = $book->createSheet()->setTitle('Summary');
        foreach ($fob as $i => [$date, $plan]) {
            $summary->fromArray([[$xl($date), 'CONFIRMED', 'Ship', $plan, 0]], null, 'A'.($i + 2), true);
            $summary->getStyle('A'.($i + 2))->getNumberFormat()->setFormatCode('m/d/yyyy');
        }
        $path = \Illuminate\Support\Facades\Storage::disk('local')->path('plan.xlsx');
        \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($book, 'Xlsx')->save($path);
        $up = ProductionReportUpload::create(['type' => 'shipment', 'original_name' => 'plan.xlsx', 'path' => 'plan.xlsx', 'status' => 'pending', 'row_count' => count($styles), 'uploaded_by' => $u->id]);
        $this->actingAs($u)->post(route('production_reports.upload.confirm', $up))->assertRedirect();
    };

    \App\Models\ProductionShipmentRow::create(['ex_factory_date' => '2026-12-05', 'buyer' => 'X', 'style' => 'HAND', 'order_qty' => 10, 'source' => 'entry']);
    \App\Models\ProductionShipmentRow::create(['ex_factory_date' => '2027-01-20', 'buyer' => 'X', 'style' => 'JAN', 'order_qty' => 70, 'source' => 'upload']);

    $import([['2026-12-10', 'S1', 100, 0], ['2026-12-12', 'S2', 200, 0]], [['2026-12-10', 1000], ['2026-12-12', 2000]]);
    // S2 moves to 28 Dec, and one row carries a January date.
    $import([['2026-12-10', 'S1', 100, 100], ['2026-12-28', 'S2', 200, 0], ['2027-01-02', 'S3', 5, 0]], [['2026-12-10', 1000], ['2026-12-28', 2000]]);

    ProductionDprEntry::create(['report_date' => '2026-12-23', 'line_no' => 1, 'style' => 'A', 'plan_qty' => 100, 'output_qty' => 90, 'source' => 'upload', 'status' => 'approved']);
    $built = app(\App\Services\ProductionDailySummary::class)->build('2026-12-23');
    $ship = $built['overview']['ship'];
    // The card shows the sheet's Grand Total (whole month, here plus the row typed by hand).
    expect(collect($built['cards']['tiles'])->firstWhere('key', 'shipped'))->toMatchArray(['value' => '100', 'of' => 'of 310', 'delta' => '−210 not shipped', 'status' => 'Watch']);

    expect(\App\Models\ProductionShipmentRow::orderBy('ex_factory_date')->pluck('style')->all())->toBe(['HAND', 'S1', 'S2', 'S3', 'JAN'])
        ->and((float) \App\Models\ProductionShipmentFob::sum('plan_fob'))->toBe(3000.0)
        ->and($ship['upto']['order'])->toBe(110)
        ->and($ship['upto']['ship'])->toBe(100);
});

it('takes production data from uploads only while manual entry is off', function () {
    seedProductionPermissions();
    Permission::findOrCreate('production_reports.machine.view', 'web');
    $day = Carbon::now('Asia/Dhaka')->subDays(2)->toDateString();
    $plan = ProductionLinePlan::create(['plan_date' => $day, 'line_no' => 1, 'style' => 'A', 'plan_qty' => 100, 'source' => 'entry']);
    $all = prodUser(['production_reports.view', 'production_reports.line_plan.view', 'production_reports.line_plan.create', 'production_reports.dpr.view', 'production_reports.dpr.create',
        'production_reports.dhu.view', 'production_reports.dhu.create', 'production_reports.shipment.view', 'production_reports.shipment.create']);

    // Old links and open tabs land on Upload Excel, and nothing is saved.
    $this->actingAs($all)->get(route('production_reports.entry'))->assertRedirect(route('production_reports.upload', ['type' => 'dpr']));
    $this->actingAs($all)->get(route('production_reports.dhu.entry'))->assertRedirect(route('production_reports.upload', ['type' => 'dhu']));
    $this->actingAs($all)->post(route('production_reports.entry.store'), ['report_date' => $day, 'action' => 'submit', 'rows' => [['line_no' => 1, 'style' => 'A', 'output_qty' => 5]]])->assertSessionHas('error');
    $this->actingAs($all)->post(route('production_reports.dhu.entry.store'), ['report_date' => $day, 'action' => 'submit', 'rows' => [['line_no' => 1, 'style' => 'A', 'check_qty' => 5]]])->assertSessionHas('error');
    $this->actingAs($all)->post(route('production_reports.plan.store'), ['plan_date' => $day, 'line_no' => 2, 'style' => 'B', 'plan_qty' => 5])->assertSessionHas('error');
    $this->actingAs($all)->post(route('production_reports.shipment.store'), ['ex_factory_date' => $day, 'style' => 'B', 'order_qty' => 5])->assertSessionHas('error');
    expect(ProductionDprEntry::count())->toBe(0)->and(ProductionDhuEntry::count())->toBe(0)
        ->and(ProductionLinePlan::count())->toBe(1)->and(\App\Models\ProductionShipmentRow::count())->toBe(0);

    // The screens offer upload, not entry. Off days and deleting an old typed row stay.
    $this->actingAs($all)->get(route('production_reports.production'))->assertOk()
        ->assertDontSee('Daily Entry')->assertSee(route('production_reports.upload', ['type' => 'dpr']), false)->assertSee('was an off day');
    $this->actingAs($all)->get(route('production_reports.dhu'))->assertOk()->assertDontSee('Daily DHU Entry');
    $this->actingAs($all)->get(route('production_reports.shipment'))->assertOk()->assertDontSee('Add or update a shipment row');
    $this->actingAs($all)->get(route('production_reports.plan', ['month' => substr($day, 0, 7)]))->assertOk()
        ->assertDontSee('Add a plan row')->assertSee('Mark off day')->assertSee(route('production_reports.plan.destroy', $plan), false);

    // A person who may only view the DPR has no upload right to be sent to.
    $this->actingAs(prodUser(['production_reports.dpr.view']))->get(route('production_reports.entry'))->assertForbidden();

    config(['production.manual_entry' => true]);
    $this->actingAs($all)->get(route('production_reports.entry'))->assertOk()->assertSee('Daily Entry');
    $this->actingAs($all)->get(route('production_reports.plan'))->assertOk()->assertSee('Add a plan row');
});

it('gives each report upload to its own person from one user switch', function (string $switch, string $type) {
    seedProductionPermissions();
    Role::findOrCreate('admin', 'web');
    Role::findOrCreate('merchant', 'web');
    $admin = User::factory()->create(['status' => 1])->assignRole('admin');
    $user = User::factory()->create(['status' => 1])->assignRole('merchant');

    $this->actingAs($admin)->put(route('admin.users.update', $user), [
        'name' => $user->name, 'email' => $user->email, 'status' => 1, 'department' => 'merchandising', 'role' => 'merchant',
        'portal_access_control' => 1, 'portal_access' => [$switch => 1],
    ])->assertSessionHasNoErrors();

    $user = $user->fresh();
    expect(ProductionReportUpload::allowedTypes($user))->toBe([$type])
        ->and($user->can('production_reports.view'))->toBeFalse();

    // The upload page opens and lists only this report.
    $page = $this->actingAs($user)->get(route('production_reports.upload'))->assertOk();
    foreach (ProductionReportUpload::TYPES as $key => $label) {
        $key === $type ? $page->assertSee('<option value="'.$key.'"', false) : $page->assertDontSee('<option value="'.$key.'"', false);
    }

    // Any other report type is refused by the server.
    $other = collect(array_keys(ProductionReportUpload::TYPES))->first(fn ($t) => $t !== $type);
    $this->actingAs($user)->post(route('production_reports.upload.store'), ['type' => $other])->assertSessionHasErrors('type');
    $up = ProductionReportUpload::create(['type' => $other, 'original_name' => 'x.xlsx', 'path' => 'production-reports/none.xlsx', 'status' => 'pending', 'row_count' => 1, 'uploaded_by' => $admin->id]);
    $this->actingAs($user)->post(route('production_reports.upload.confirm', $up))->assertForbidden();
})->with([
    'Line Plan' => ['production_line_plan', 'line_plan'],
    'DPR' => ['production_dpr', 'dpr'],
    'DHU' => ['production_dhu', 'dhu'],
    'Shipment Plan' => ['production_shipment', 'shipment'],
    'Machine Efficiency' => ['production_machine', 'machine'],
]);

it('has one user switch for every report that can be uploaded', function () {
    $switchTypes = collect(\App\Support\PortalAccess::toggles())->pluck('permissions')->flatten()
        ->map(fn ($p) => array_search($p, ProductionReportUpload::TYPE_PERMISSIONS, true))->filter()->unique()->sort()->values()->all();

    expect($switchTypes)->toBe(collect(array_keys(ProductionReportUpload::TYPES))->sort()->values()->all());
});

it('lets a manager set the PM and Head of each line range, one PM per line', function () {
    $m = prodUser(['production_reports.mail.manage']);
    $row = fn ($from, $to, $pm, $head = null) => ['from_line' => $from, 'to_line' => $to, 'pm_name' => $pm, 'head_name' => $head];
    $save = fn (array $people) => $this->actingAs($m)->post(route('production_reports.mail.responsibles'), ['people' => $people]);
    $names = fn () => \App\Models\ProductionResponsible::ordered()->map(fn ($x) => $x->range().' '.$x->pm_name.' / '.$x->head_name)->all();
    $start = ['Lines 1–7 Mamun / Liton', 'Lines 8–11 Yousuf / Liton', 'Lines 12–17 Md Ali / Liton', 'Lines 18–24 Sujon / Jahangir'];

    $this->actingAs($m)->get(route('production_reports.mail.index'))->assertOk()->assertSee('Report Settings')->assertSee('Jahangir')->assertDontSee('No PM is set');
    expect($names())->toBe($start);

    // A line in two rows, a range the wrong way round and a missing name are refused, and nothing changes.
    $save([$row(1, 8, 'Mamun'), $row(8, 11, 'Yousuf')])->assertSessionHasErrorsIn('people', ['people']);
    $save([$row(9, 3, 'Mamun')])->assertSessionHasErrorsIn('people', ['people.0.to_line']);
    $save([$row(1, 3, '')])->assertSessionHasErrorsIn('people', ['people.0.pm_name']);
    expect($names())->toBe($start);

    // Rows are kept in line order and an empty row is ignored.
    $save([$row(10, 24, 'Rahim', 'Liton'), $row('', '', '', ''), $row(1, 8, 'Karim')])->assertSessionHasNoErrors()->assertSessionHas('success');
    expect($names())->toBe(['Lines 1–8 Karim / ', 'Lines 10–24 Rahim / Liton']);
    $this->actingAs($m)->get(route('production_reports.mail.index'))->assertSee('No PM is set for line 9.');

    $this->actingAs(prodUser(['production_reports.view']))->post(route('production_reports.mail.responsibles'), ['people' => []])->assertForbidden();
});

it('shows each PM with the result of their lines on the overview, in the mail, the PDF and the Excel', function () {
    foreach ([[1, 1000, 800], [7, 1000, 1000], [18, 500, 500]] as [$line, $plan, $out]) {
        ProductionDprEntry::create(['report_date' => '2026-12-01', 'line_no' => $line, 'style' => 'A', 'plan_qty' => $plan, 'output_qty' => $out, 'source' => 'upload', 'status' => 'approved']);
    }

    $svc = app(\App\Services\ProductionOverviewService::class);
    $d = $svc->build('2026-12', '2026-12-01');
    $people = $svc->cards($d)['people'];
    // Yousuf and Md Ali have no line in the DPR, so they have no card.
    expect(array_column($people, 'name'))->toBe(['Mamun', 'Sujon'])
        ->and($people[0]['pct'])->toBe('90%')->and($people[0]['status'])->toBe('Watch')->and($people[1]['sub'])->toBe('Head: Jahangir')
        ->and($d['last_day']->pluck('pm', 'line')->all())->toBe([1 => 'Mamun', 7 => 'Mamun', 18 => 'Sujon']);

    $this->actingAs(prodUser(['production_reports.view']))->get(route('production_reports.index', ['month' => '2026-12']))->assertOk()->assertSee('Responsible Persons')->assertSee('Head: Jahangir');
    $this->get(route('production_reports.days', ['month' => '2026-12', 'date' => '2026-12-01']))->assertOk()->assertSee('Mamun');

    $mail = new \App\Mail\ProductionDailySummaryMail(app(\App\Services\ProductionDailySummary::class)->build('2026-12-01'));
    expect($mail->render())->toContain('Responsible Persons')->toContain('Head: Liton')
        ->and(view('emails.production-report-pdf', ['s' => $mail->s])->render())->toContain('Head: Jahangir');

    $path = tempnam(sys_get_temp_dir(), 'rep').'.xlsx';
    file_put_contents($path, $mail->excel());
    $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
    expect(collect($book->getSheet(0)->toArray())->flatten()->filter()->implode(' | '))->toContain('Head: Liton')
        ->and($book->getSheetByName('Lines Month')->getCell('K4')->getValue())->toBe('PM')->and($book->getSheetByName('Lines Month')->getCell('K5')->getValue())->toBe('Mamun')
        ->and($book->getSheetByName('Lines Today')->getCell('G7')->getValue())->toBe('Sujon');

    // With an empty list both sections are left out.
    \App\Models\ProductionResponsible::query()->delete();
    expect((new \App\Mail\ProductionDailySummaryMail(app(\App\Services\ProductionDailySummary::class)->build('2026-12-01')))->render())->not->toContain('Responsible Persons')->not->toContain('Head-wise Summary');
});

it('adds the lines of all PMs under one Head together in the Head-wise summary', function () {
    foreach ([[1, 1000, 800], [8, 500, 500], [17, 500, 600], [18, 400, 200]] as [$line, $plan, $out]) {
        ProductionDprEntry::create(['report_date' => '2026-12-01', 'line_no' => $line, 'style' => 'A', 'plan_qty' => $plan, 'output_qty' => $out, 'source' => 'upload', 'status' => 'approved']);
    }
    $svc = app(\App\Services\ProductionOverviewService::class);
    $heads = fn () => collect($svc->cards($svc->build('2026-12', '2026-12-01'))['heads'])->map(fn ($h) => [$h['name'], $h['range'], $h['sub'], $h['output'].' of '.$h['plan'], $h['pct']])->all();
    $jahangir = ['Jahangir', 'Lines 18–24', 'PM: Sujon', '200 of 400', '50%'];

    expect($heads())->toBe([['Liton', 'Lines 1–17', 'PM: Mamun, Yousuf, Md Ali', '1,900 of 2,000', '95%'], $jahangir]);

    $this->actingAs(prodUser(['production_reports.view']))->get(route('production_reports.index', ['month' => '2026-12']))->assertOk()->assertSee('Head-wise Summary')->assertSee('PM: Mamun, Yousuf, Md Ali');
    $mail = new \App\Mail\ProductionDailySummaryMail(app(\App\Services\ProductionDailySummary::class)->build('2026-12-01'));
    $path = tempnam(sys_get_temp_dir(), 'rep').'.xlsx';
    file_put_contents($path, $mail->excel());
    expect($mail->render())->toContain('Head-wise Summary')->toContain('Lines 1–17')
        ->and(view('emails.production-report-pdf', ['s' => $mail->s])->render())->toContain('Lines 1–17')
        ->and(collect(\PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getSheet(0)->toArray())->flatten()->filter()->implode(' | '))->toContain('Lines 1–17');

    // Another spelling of the same Head is the same person; a row without a Head is in no Head card.
    \App\Models\ProductionResponsible::where('pm_name', 'Md Ali')->update(['head_name' => 'liton ']);
    \App\Models\ProductionResponsible::where('pm_name', 'Yousuf')->update(['head_name' => null]);
    expect($heads())->toBe([['Liton', 'Lines 1–7, 12–17', 'PM: Mamun, Md Ali', '1,400 of 1,500', '93.3%'], $jahangir]);

    $five = array_map(fn ($i) => ['from_line' => $i, 'to_line' => $i, 'pm_name' => 'P'.$i, 'head_name' => 'H'.$i], range(1, 5));
    $this->actingAs(prodUser(['production_reports.mail.manage']))->post(route('production_reports.mail.responsibles'), ['people' => $five])->assertSessionHasErrorsIn('people', ['people']);
});
