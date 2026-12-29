<?php

use App\Models\ProductionBuildupDay;
use App\Models\ProductionDprEntry;
use App\Models\ProductionDutyDay;
use App\Models\ProductionLinePlan;
use App\Models\ProductionMachineEntry;
use App\Models\ProductionOffDay;
use App\Models\ProductionReportUpload;
use App\Models\User;
use App\Services\ProductionDailySummary;
use App\Services\ProductionDataGaps;
use App\Services\ProductionOverviewService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

function offDayDpr(string $date, int $line, int $plan, int $output): void
{
    ProductionDprEntry::create(['report_date' => $date, 'line_no' => $line, 'style' => 'A', 'plan_qty' => $plan, 'output_qty' => $output, 'smv' => 10, 'operators' => 10, 'work_hours' => 10, 'source' => 'upload', 'status' => 'approved']);
}

function offDayUser(string ...$perms): User
{
    $u = User::factory()->create();
    foreach ($perms as $p) {
        Permission::findOrCreate($p, 'web');
        $u->givePermissionTo($p);
    }

    return $u;
}

beforeEach(fn () => Carbon::setTestNow(Carbon::parse('2026-12-17 20:00', 'Asia/Dhaka')));
afterEach(fn () => Carbon::setTestNow());

it('leaves plans and zero rows of an off day out of the results', function () {
    offDayDpr('2026-12-16', 1, 1000, 900);
    offDayDpr('2026-12-17', 1, 1000, 0);
    foreach (['2026-12-16' => 90, '2026-12-17' => 0] as $d => $made) {
        ProductionBuildupDay::create(['report_date' => $d, 'stage' => 'cutting', 'plan_qty' => 100, 'actual_qty' => $made]);
        ProductionMachineEntry::create(['report_date' => $d, 'line_no' => 1, 'style' => 'A', 'machines' => 10, 'smv' => 10, 'output_qty' => $made * 10, 'available_min' => 6000]);
    }
    foreach (['2026-12-16' => 0.2, '2026-12-17' => 0] as $d => $eff) {
        \App\Models\ProductionDprDayTotal::create(['report_date' => $d, 'plan_eff' => 0.25, 'actual_eff' => $eff, 'allocated' => 100]);
    }
    $svc = app(ProductionOverviewService::class);
    expect($svc->latestDate())->toBe('2026-12-17')->and($svc->build('2026-12')['sewing']['zero'])->toBe(1);

    ProductionOffDay::create(['off_date' => '2026-12-17']);
    $o = $svc->build('2026-12', '2026-12-17');
    $days = $svc->days('2026-12', '2026-12-17');

    expect($svc->latestDate())->toBe('2026-12-16')
        ->and(app(ProductionDailySummary::class)->latestDate())->toBe('2026-12-16')
        ->and($o['sewing']['days'])->toBe(1)->and($o['sewing']['plan'])->toBe(1000)->and($o['sewing']['zero'])->toBe(0)
        ->and($o['sewing']['eff'])->toBe(20.0)->and($days['total']['eff_a'])->toBe(20.0)
        ->and($o['stages']['cutting']['plan'])->toBe(100)
        ->and($o['machine']['kpi']['zero'])->toBe(0)
        ->and($days['rows'])->toHaveCount(1)->and($days['total']['cutting']['plan'])->toBe(100);
});

it('still counts an off day on which something was made, for every floor', function () {
    offDayDpr('2026-12-17', 1, 1000, 500);  // 8th floor worked
    offDayDpr('2026-12-17', 8, 1000, 0);    // 9th floor did not
    ProductionOffDay::create(['off_date' => '2026-12-17']);
    $svc = app(ProductionOverviewService::class);

    expect($svc->latestDate())->toBe('2026-12-17')
        ->and($svc->build('2026-12')['sewing']['plan'])->toBe(2000)
        ->and($svc->build('2026-12', null, '9th')['sewing']['zero'])->toBe(1);
});

it('asks for the data of a duty day that has no Line Plan', function () {
    $gaps = fn () => app(ProductionDataGaps::class)->for(['dpr'])['dpr']['raw_days'] ?? [];
    expect($gaps())->toBe([]);

    ProductionDutyDay::create(['duty_date' => '2026-12-11']);
    expect($gaps())->toBe(['2026-12-11']);

    offDayDpr('2026-12-10', 1, 100, 90);
    expect(app(ProductionOverviewService::class)->build('2026-12')['sources']['missing'])->toBe(['11 Dec']);

    offDayDpr('2026-12-11', 1, 100, 90);
    expect($gaps())->toBe([]);
});

it('keeps one mark per date, and only a plan editor can set it', function () {
    $this->actingAs(offDayUser('production_reports.line_plan.view'))->post(route('production_reports.duty_days.store'), ['off_date' => '2026-12-11'])->assertForbidden();

    $this->actingAs(offDayUser('production_reports.line_plan.view', 'production_reports.line_plan.create'));
    $this->post(route('production_reports.off_days.store'), ['off_date' => '2026-12-11'])->assertRedirect();
    $this->post(route('production_reports.duty_days.store'), ['off_date' => '2026-12-11', 'reason' => 'Swapped with 17 Dec'])->assertRedirect();
    expect(ProductionOffDay::count())->toBe(0)->and(ProductionDutyDay::count())->toBe(1);
    $this->get(route('production_reports.plan', ['month' => '2026-12']))->assertOk()->assertSee('11 Dec · Fri')->assertSee('Duty day')->assertSee('Swapped with 17 Dec');

    $this->post(route('production_reports.off_days.store'), ['off_date' => '2026-12-11'])->assertRedirect();
    expect(ProductionOffDay::count())->toBe(1)->and(ProductionDutyDay::count())->toBe(0);

    ProductionDutyDay::create(['duty_date' => '2026-12-18']);
    $this->delete(route('production_reports.duty_days.destroy', ProductionDutyDay::first()))->assertRedirect();
    expect(ProductionDutyDay::count())->toBe(0);
});

it('says in the mail that today was an off day', function () {
    offDayDpr('2026-12-16', 1, 1000, 900);
    $summary = app(ProductionDailySummary::class);
    expect($summary->offDayNote('2026-12-16'))->toBeNull();

    ProductionOffDay::create(['off_date' => '2026-12-17']);
    $note = $summary->offDayNote('2026-12-16');
    expect($note)->toBe('Thursday, 17 December was an off day. This report is for Wednesday, 16 December, the last day with production data.')
        ->and((new \App\Mail\ProductionDailySummaryMail($summary->build('2026-12-16') + ['off_note' => $note]))->render())->toContain($note);
});

it('removes a cutting plan that was made blank in the Excel, but not one it cannot read', function () {
    foreach (['2026-12-17', '2026-12-18'] as $d) {
        ProductionBuildupDay::create(['report_date' => $d, 'stage' => 'cutting', 'plan_qty' => 100, 'actual_qty' => 0]);
    }
    $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
    $sheet = $book->getActiveSheet()->setTitle('16-Dec');
    $sheet->setCellValue('A1', '2026-12-16');
    $sheet->fromArray([['Line no.', 'Buyer', 'Style', 'Build up', 'Production'], [1, 'X', 'S1', 100, 90]], null, 'A3');
    $book->createSheet()->setTitle('Build up plan Vs. actual')->fromArray([
        ['Cutting', 'Opening', '2026-12-16', '2026-12-17', '2026-12-18'], ['Plan', null, 200, null, '#REF!'], ['Actual', null, 180, null, null],
    ]);
    Storage::fake('local');
    Storage::disk('local')->makeDirectory('production-reports');
    \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($book, 'Xlsx')->save(Storage::disk('local')->path('production-reports/a.xlsx'));

    $user = offDayUser('production_reports.upload.create', 'production_reports.view');
    $up = ProductionReportUpload::create(['type' => 'dpr', 'original_name' => 'a.xlsx', 'path' => 'production-reports/a.xlsx', 'status' => 'pending', 'row_count' => 1, 'uploaded_by' => $user->id]);
    $this->actingAs($user)->post(route('production_reports.upload.confirm', $up))->assertRedirect();

    expect(ProductionBuildupDay::orderBy('report_date')->get()->map(fn ($b) => [$b->report_date->toDateString(), $b->plan_qty])->all())
        ->toBe([['2026-12-16', 200], ['2026-12-18', 100]]);
});
