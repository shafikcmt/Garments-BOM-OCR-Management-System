<?php

use App\Mail\ProductionDailySummaryMail;
use App\Models\ProductionDprEntry;
use App\Models\ProductionLinePlan;
use App\Models\ProductionMachineEntry;
use App\Models\ProductionReportUpload;
use App\Models\User;
use App\Services\ProductionDailySummary;
use App\Services\ProductionDataGaps;
use App\Services\ProductionMachineService;
use App\Services\ProductionOverviewService;
use App\Support\ProductionCharts;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function machineUser(array $perms): User
{
    $u = User::factory()->create();
    foreach ($perms as $p) {
        Permission::findOrCreate($p, 'web');
        $u->givePermissionTo($p);
    }

    return $u;
}

/** A small copy of the Machine shift Efficiency report. Each row: date, line, machines, buyer, style, sewing SMV, minutes, output, remarks. */
function machineExcel(array $rows): UploadedFile
{
    $book = new Spreadsheet;
    $sheet = $book->getActiveSheet()->setTitle('Dec-26');
    $sheet->setCellValue('B2', 'Machine shift Efficiency report');
    $sheet->fromArray([['Date', 'Line', 'Machines Used', 'Season', 'Buyer', 'Style No', 'Sewing SMV', 'Quilting SMV', 'Production type', 'Normal Hours worked', 'TTL OT Hour as per HR Data', 'Total work Min.', 'Actual Output Qty', 'Remarks']], null, 'B6');
    foreach ($rows as $i => [$date, $line, $machines, $buyer, $style, $smv, $minutes, $output, $remarks]) {
        $sheet->fromArray([[Date::PHPToExcel(new DateTime($date)), $line, $machines, 'SP27', $buyer, $style, $smv, 0, 'BULK', 8, 0, $minutes, $output, $remarks]], null, 'B'.($i + 7), true);
        $sheet->getStyle('B'.($i + 7))->getNumberFormat()->setFormatCode('d-mmm-yy');
    }
    // Rows kept ready for the coming days, and a pivot sheet, must both be ignored.
    $sheet->fromArray([[Date::PHPToExcel(new DateTime('2026-12-30')), 1]], null, 'B'.(count($rows) + 7), true);
    $book->createSheet()->setTitle('Dashboard')->setCellValue('A1', 'Pivot');
    $path = tempnam(sys_get_temp_dir(), 'mac').'.xlsx';
    IOFactory::createWriter($book, 'Xlsx')->save($path);

    return new UploadedFile($path, 'machine.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

function machineRow(string $date, int $line, int $output, array $more = []): ProductionMachineEntry
{
    return ProductionMachineEntry::create($more + ['report_date' => $date, 'line_no' => $line, 'machines' => 50, 'buyer' => 'B', 'style' => 'S'.$line, 'smv' => 10, 'output_qty' => $output, 'available_min' => 10000]);
}

function dprRow(string $date, int $line, int $plan, int $output): void
{
    ProductionDprEntry::create(['report_date' => $date, 'line_no' => $line, 'style' => 'S'.$line, 'plan_qty' => $plan, 'output_qty' => $output, 'operators' => 50, 'work_hours' => 3.3333, 'smv' => 10, 'source' => 'upload', 'status' => 'approved']);
}

it('imports the machine efficiency Excel and replaces a day that is uploaded again', function () {
    Storage::fake('local');
    $u = machineUser(['production_reports.machine.view', 'production_reports.machine.create']);
    $import = function (UploadedFile $file) use ($u) {
        $this->actingAs($u)->post(route('production_reports.upload.store'), ['type' => 'machine', 'file' => $file])->assertSessionHasNoErrors();
        $this->actingAs($u)->post(route('production_reports.upload.confirm', ProductionReportUpload::latest('id')->first()))->assertRedirect(route('production_reports.machine', ['month' => '2026-12']));
    };

    $import(machineExcel([
        ['2026-12-01', 1, 48, 'ANN', 'OLD', 20, 24000, 400, null],
        ['2026-12-01', 2, 40, 'MOP', 'B', 20, 20000, 0, 'Input not available'],
        ['2026-12-02', 1, 48, 'ANN', 'C', 20, 24000, 600, null],
    ]));
    expect(ProductionMachineEntry::count())->toBe(3)->and((int) ProductionMachineEntry::sum('output_qty'))->toBe(1000)
        ->and(ProductionMachineEntry::where('line_no', 2)->first()->remarks)->toBe('Input not available');

    // Style corrected on 1 Dec; 2 Dec is not in this file and stays.
    $import(machineExcel([['2026-12-01', 1, 48, 'ANN', 'NEW', 20, 24000, 410, null]]));
    expect(ProductionMachineEntry::orderBy('report_date')->pluck('style')->all())->toBe(['NEW', 'C']);
});

it('says why a wrong file cannot be used as a machine efficiency report', function () {
    Storage::fake('local');
    $book = new Spreadsheet;
    $book->getActiveSheet()->setTitle('Dec-26')->setCellValue('A1', 'Something else');
    $path = tempnam(sys_get_temp_dir(), 'mac').'.xlsx';
    IOFactory::createWriter($book, 'Xlsx')->save($path);

    $this->actingAs(machineUser(['production_reports.machine.create']))
        ->post(route('production_reports.upload.store'), ['type' => 'machine', 'file' => new UploadedFile($path, 'x.xlsx', null, null, true)])->assertSessionHasErrors('file');
    expect(ProductionReportUpload::count())->toBe(0);
});

it('works out running efficiency, zero-output reasons and the estimated loss', function () {
    machineRow('2026-12-01', 1, 400, ['buyer' => "MACY'S"]);                                       // 40%
    machineRow('2026-12-01', 2, 0, ['buyer' => 'MACYS', 'remarks' => 'Input not available']);
    machineRow('2026-12-02', 1, 200, ['buyer' => "MACY'S"]);                                       // 20%
    machineRow('2026-12-02', 2, 0, ['buyer' => 'Macy,s', 'remarks' => 'input not available ']);
    machineRow('2026-12-02', 7, 0, ['remarks' => null]);

    $m = app(ProductionMachineService::class)->build('2026-12');

    expect($m['kpi']['eff'])->toBe(30.0)->and($m['kpi']['eff_all'])->toBe(12.0)
        ->and($m['kpi']['zero'])->toBe(3)->and($m['kpi']['avg'])->toBe(300)->and($m['kpi']['loss'])->toBe(900)
        ->and(collect($m['reasons'])->pluck('count', 'name')->all())->toBe(['Input not available' => 2, 'No reason given' => 1])
        ->and($m['buyers']->pluck('output', 'buyer')->all())->toBe(["MACY'S" => 600, 'B' => 0])
        ->and($m['floors']['8th']['zero'])->toBe(2)->and($m['floors']['8th']['reason'])->toBe(['name' => 'Input not available', 'count' => 2]);

    // One floor, and only up to a day.
    expect(app(ProductionMachineService::class)->build('2026-12', [7])['kpi']['zero'])->toBe(1)
        ->and(app(ProductionMachineService::class)->build('2026-12', null, '2026-12-01')['kpi']['eff'])->toBe(40.0)
        ->and(app(ProductionMachineService::class)->build('2026-11')['has_data'])->toBeFalse();
});

it('reports where the machine Excel and the DPR do not agree', function () {
    dprRow('2026-12-01', 1, 500, 400);
    dprRow('2026-12-01', 2, 100, 5);
    machineRow('2026-12-01', 1, 390);
    machineRow('2026-12-01', 2, 0, ['remarks' => 'Layout running', 'available_min' => 20000]);

    $checks = implode(' ', app(ProductionOverviewService::class)->build('2026-12')['checks']);
    expect($checks)->toContain('output differs on 1 day: 1 Dec (390 / 405)')
        ->toContain('number of zero-output lines differs on 1 day: 1 Dec (1 / 0)')
        ->toContain('machines or hours differs on 1 line-day: 1 Dec line 2');
});

it('shows the machine numbers on the overview, in the mail, in the PDF and in the Excel', function () {
    foreach (['2026-12-01', '2026-12-02'] as $d) {
        dprRow($d, 1, 500, 400);
        dprRow($d, 2, 100, 0);
    }
    machineRow('2026-12-01', 1, 400);
    machineRow('2026-12-01', 2, 0, ['remarks' => 'Input not available']);

    $this->actingAs(machineUser(['production_reports.view']))->get(route('production_reports.index', ['month' => '2026-12']))->assertOk()
        ->assertSee('Main reason lines stop')->assertSee('Zero-output Reasons')->assertSee('Input not available')
        ->assertSee('Efficiency up to 1 Dec')->assertSee('Waiting for Excel');

    // The day the Excel covers has the reason; the day after it waits.
    $overview = app(ProductionOverviewService::class);
    expect($overview->build('2026-12', '2026-12-01')['last_day']->pluck('reason', 'line')->all())->toBe([1 => null, 2 => 'Input not available'])
        ->and($overview->build('2026-12')['last_day']->pluck('reason', 'line')->all())->toBe([1 => null, 2 => 'Waiting for Excel']);

    $mail = new ProductionDailySummaryMail(app(ProductionDailySummary::class)->build('2026-12-02'));
    $html = $mail->render();
    expect($html)->toContain('Efficiency, % (')->toContain('Month to Date: 1–')->toContain('Efficiency up to 1 Dec')->toContain('Data to 1 Dec')->not->toContain('Running eff.')->toContain('Waiting for Excel')->not->toContain('<img')
        // The six cards are the first thing, before the boxes; the month comes before the single day.
        ->and(strpos($html, 'Whole Factory, Month to Date'))->toBeLessThan(strpos($html, 'Main reason lines stop'))
        ->and($html)->not->toContain('Biggest delay')
        ->and(strpos($html, 'Whole Factory, Month to Date'))->toBeLessThan(strpos($html, 'Production of the Day'));

    $pdf = view('emails.production-report-pdf', ['s' => $mail->s])->render();
    expect(strpos($pdf, 'Whole Factory, December 2026'))->toBeLessThan(strpos($pdf, 'Production of the Day'))
        ->and($pdf)->toContain('Zero-output Reasons')->and(substr($mail->pdf(), 0, 4))->toBe('%PDF');

    $file = tempnam(sys_get_temp_dir(), 'mac').'.xlsx';
    file_put_contents($file, $mail->excel());
    $reader = IOFactory::createReader('Xlsx')->setIncludeCharts(true);
    $book = $reader->load($file);
    $sheet = $book->getSheetByName('Machine Efficiency');
    expect($sheet->getCell('F6')->getValue())->toBe(0)->and($sheet->getCell('J6')->getValue())->toBe('Input not available');

    // The first sheet is the dashboard: the cards of the mail, and charts that read the Chart Data sheet.
    $text = collect($book->getSheet(0)->toArray())->flatten()->filter()->implode(' | ');
    expect($book->getSheetNames())->toBe(['Summary', 'Lines Today', 'Daily', 'Lines Month', 'Floors', 'Ex-factory', 'Machine Efficiency', 'Key Figures', 'Chart Data'])
        ->and($text)->toContain('Main reason lines stop')->toContain('SEWING')->toContain('Production of the Day (02 Dec 2026)')->toContain('Zero-output Reasons')->not->toContain('Upcoming Shipments, pcs')
        ->and($book->getSheet(0)->getChartCollection())->toHaveCount(6)
        // A zero is written as 0, not left empty.
        ->and($book->getSheetByName('Lines Month')->getCell('F5')->getValue())->toBe(0)
        // The other sheets have a title band, headings in row 4 and their own charts.
        ->and($book->getSheetByName('Daily')->getCell('A1')->getValue())->toBe('Daily Production, 1–2 Dec')->and($book->getSheetByName('Daily')->getCell('A4')->getValue())->toBe('Date')
        ->and($book->getSheetByName('Daily')->getChartCollection())->toHaveCount(2)->and($sheet->getChartCollection())->toHaveCount(3)->and($book->getSheetByName('Ex-factory')->getChartCollection())->toHaveCount(0);

    // Excel is strict about the order inside a chart: direction before the fixed start, shape style before text style.
    $zip = new ZipArchive;
    $zip->open($file);
    $xml = $zip->getFromName('xl/charts/chart1.xml');
    expect($xml)->toMatch('#<c:orientation[^>]*/><c:min #')->not->toMatch('#</c:txPr><c:spPr>#');
});

it('leaves the machine parts out when that Excel was never uploaded', function () {
    dprRow('2026-12-01', 1, 500, 400);
    dprRow('2026-12-01', 2, 100, 0);

    $this->actingAs(machineUser(['production_reports.view']))->get(route('production_reports.index', ['month' => '2026-12']))->assertOk()
        ->assertSee('Stopped lines')->assertDontSee('Zero-output Reasons')->assertDontSee('Waiting for Excel');

    $mail = new ProductionDailySummaryMail(app(ProductionDailySummary::class)->build('2026-12-01'));
    expect($mail->render())->not->toContain('Efficiency, % (')->toContain('Month to Date: 1–')->not->toContain('Efficiency up to')->and(substr($mail->pdf(), 0, 4))->toBe('%PDF')->and(substr($mail->excel(), 0, 2))->toBe('PK');
});

it('opens the machine efficiency page only with its permission', function () {
    machineRow('2026-12-01', 1, 400);
    machineRow('2026-12-01', 2, 0, ['remarks' => 'Layout running']);

    $this->actingAs(machineUser(['production_reports.view']))->get(route('production_reports.machine'))->assertForbidden();
    $this->actingAs(machineUser(['production_reports.machine.view']))->get(route('production_reports.machine'))->assertOk()
        ->assertSee('Efficiency % by line and day')->assertSee('Layout running')->assertDontSee('Upload Excel');
    $this->actingAs(machineUser(['production_reports.machine.view', 'production_reports.machine.create']))->get(route('production_reports.machine', ['month' => '2026-10', 'up_to' => '2026-12-01']))->assertOk()
        ->assertSee('No machine efficiency data for October 2026')->assertSee('Upload Excel');
});

it('gives machine efficiency upload from its own user switch', function () {
    foreach (['production_reports.machine.view', 'production_reports.machine.create'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    Role::findOrCreate('admin', 'web');
    Role::findOrCreate('merchant', 'web');
    $admin = User::factory()->create(['status' => 1])->assignRole('admin');
    $user = User::factory()->create(['status' => 1])->assignRole('merchant');

    $this->actingAs($admin)->put(route('admin.users.update', $user), [
        'name' => $user->name, 'email' => $user->email, 'status' => 1, 'department' => 'merchandising', 'role' => 'merchant',
        'portal_access_control' => 1, 'portal_access' => ['production_machine' => 1],
    ])->assertSessionHasNoErrors();

    expect(ProductionReportUpload::allowedTypes($user->fresh()))->toBe(['machine'])->and($user->fresh()->can('production_reports.view'))->toBeFalse();
});

it('asks for missing machine efficiency days only once the report is in use', function () {
    $now = Carbon::parse('2026-12-20 10:00', 'Asia/Dhaka');
    foreach (['2026-12-15', '2026-12-16', '2026-12-17'] as $d) {
        ProductionLinePlan::create(['plan_date' => $d, 'line_no' => 1, 'style' => 'A', 'plan_qty' => 100, 'source' => 'entry']);
    }
    expect(app(ProductionDataGaps::class)->for(['machine'], $now))->toBe([]);

    machineRow('2026-12-16', 1, 100);
    expect(app(ProductionDataGaps::class)->for(['machine'], $now)['machine']['raw_days'])->toBe(['2026-12-17']);
});

it('draws charts from empty or single values without failing', function () {
    expect(ProductionCharts::spark([5]))->toBe('')
        ->and(ProductionCharts::output([], 500, 200))->toContain('<svg')
        ->and(ProductionCharts::ring(null, '#000'))->toContain('—')
        ->and(ProductionCharts::achievement([['line' => 1, 'pct' => null, 'output' => 0, 'plan' => 0, 'zero' => 1]], 500, 200))->toContain('Line 1: —');
});

it('counts the zero-output days of each line by reason, with every line under the chart', function () {
    foreach (range(1, 24) as $line) {
        foreach (['2026-12-01', '2026-12-02', '2026-12-03'] as $date) {
            $stop = ['2026-12-01|5' => 'Input not available', '2026-12-02|5' => 'Layout running', '2026-12-03|5' => 'Input not available', '2026-12-02|8' => 'Layout running'][$date.'|'.$line] ?? null;
            machineRow($date, $line, $stop ? 0 : 300, ['remarks' => $stop]);
            dprRow($date, $line, 300, $stop ? 0 : 300);
        }
    }

    $m = app(ProductionMachineService::class)->build('2026-12');
    expect($m['lines'][5]['stopped'])->toBe(['input not available' => ['2026-12-01', '2026-12-03'], 'layout running' => ['2026-12-02']])
        ->and($m['lines'][8]['zero'])->toBe(1)->and($m['lines'][1]['stopped'])->toBe([]);

    $svg = ProductionCharts::stopped($m, 500, 200);
    expect($svg)->toContain('Line 5: 3 of 3 days')->toContain('Input not available: 2 (date 1, 3)')->toContain('No zero-output day');
    foreach (range(1, 24) as $line) {
        expect($svg)->toContain('>'.$line.'</text>');
    }

    $this->actingAs(machineUser(['production_reports.view', 'production_reports.machine.view']))
        ->get(route('production_reports.index', ['month' => '2026-12']))->assertOk()
        ->assertSee('Zero-output Days per Line')->assertSee('Line 5 stood still the most (3 days).')->assertDontSee('Zero-output Lines per Day');
});
