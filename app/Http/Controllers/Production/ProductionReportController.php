<?php

namespace App\Http\Controllers\Production;

use App\Exports\ProductionReportWorkbook;
use App\Exports\VendorSheetExport;
use App\Http\Controllers\Controller;
use App\Models\ProductionDhuEntry;
use App\Models\ProductionDprEntry;
use App\Models\ProductionLinePlan;
use App\Models\ProductionMachineEntry;
use App\Models\ProductionReportUpload;
use App\Models\ProductionShipmentFob;
use App\Models\ProductionShipmentRow;
use App\Services\ProductionReportImport;
use App\Services\ProductionReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Production Reports: dashboard, Line Plan, daily DPR entry and Excel upload.
 * Each screen is guarded by its own permission in routes/production-reports.php,
 * so Admin can give one person only the screens they need.
 */
class ProductionReportController extends Controller
{
    /** Largest Excel file accepted. The upload screen shows the same limit. */
    private const UPLOAD_MAX_KB = 20480;

    public function __construct(private ProductionReportService $reports, private ProductionReportImport $import)
    {
    }

    public function index(Request $request)
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m'], 'source' => ['nullable', 'in:any,upload,entry,compare'], 'view' => ['nullable', 'in:summary,daily,lines,compare'], 'up_to' => ['nullable', 'date'], 'floor' => ['nullable', 'in:'.implode(',', array_keys(\App\Support\ProductionFloors::MAP))]]);

        $month = $request->query('month') ?: $this->latestMonth();
        $source = $request->query('source', 'any');
        $view = $request->query('view', 'summary');

        if ($source === 'compare' && $view === 'summary') {
            $view = 'compare';
        }

        $floor = $request->query('floor') ?: null;
        $upTo = $request->query('up_to') ?: null;
        $data = $this->reports->build($month, $source, \App\Support\ProductionFloors::lines($floor), $upTo);

        return view('production-reports.index', [
            'd' => $data, 'view' => $view, 'sources' => ProductionReportService::SOURCES, 'filters' => ['month' => $month, 'up_to' => $upTo, 'floor' => $floor, 'source' => $source],
            'canExport' => $request->user()->can('production_reports.dashboard.export'),
            'canUpload' => $request->user()->can('production_reports.upload.any'),
            'canEntry' => config('production.manual_entry') && $request->user()->can('production_reports.dpr.view'),
            // With uploads only, the choice matters just for months that still hold typed rows.
            'showSource' => config('production.manual_entry') || $data['counts']['entry'] > 0 || $source !== 'any',
            'canPlan' => $request->user()->can('production_reports.line_plan.view'),
        ]);
    }

    public function export(Request $request)
    {
        $request->validate(['month' => ['required', 'date_format:Y-m'], 'source' => ['nullable', 'in:any,upload,entry,compare'], 'part' => ['required', 'in:daily,lines']]);

        $d = $this->reports->build($request->query('month'), $request->query('source', 'any'));

        $export = $request->query('part') === 'daily'
            ? new VendorSheetExport('Daily', ProductionReportWorkbook::DAILY_HEADINGS, ProductionReportWorkbook::dailyRows($d['daily']))
            : new VendorSheetExport('Lines', ProductionReportWorkbook::LINE_HEADINGS, ProductionReportWorkbook::lineRows($d['lines']));

        return Excel::download($export, "production-{$request->query('part')}-{$d['month']}.xlsx");
    }

    // ---------------------------------------------------------------- Line Plan

    public function plan(Request $request)
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = $request->query('month') ?: $this->latestMonth();
        $start = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();

        $rows = ProductionLinePlan::whereBetween('plan_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()])
            ->orderBy('plan_date')->orderBy('line_no')->get();

        return view('production-reports.plan', [
            'rows' => $rows, 'month' => $month, 'monthLabel' => $start->format('F Y'),
            'offDays' => \App\Models\ProductionOffDay::whereDate('off_date', '>=', $start->toDateString())->whereDate('off_date', '<=', $start->copy()->endOfMonth()->toDateString())->orderBy('off_date')->get(),
            'dutyDays' => \App\Models\ProductionDutyDay::whereDate('duty_date', '>=', $start->toDateString())->whereDate('duty_date', '<=', $start->copy()->endOfMonth()->toDateString())->orderBy('duty_date')->get(),
            'offDate' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('off_date')) ? $request->query('off_date') : null,
            'canCreate' => $request->user()->can('production_reports.line_plan.create'),
            'canUpload' => ProductionReportUpload::mayUpload($request->user(), 'line_plan'),
        ]);
    }

    public function planStore(Request $request)
    {
        $data = $request->validate([
            'plan_date' => ['required', 'date'], 'line_no' => ['required', 'integer', 'between:1,99'],
            'buyer' => ['nullable', 'string', 'max:255'], 'style' => ['required', 'string', 'max:255'],
            'plan_qty' => ['required', 'integer', 'min:0', 'max:1000000'],
        ]);

        ProductionLinePlan::updateOrCreate(
            ['plan_date' => $data['plan_date'], 'line_no' => $data['line_no'], 'style' => trim($data['style']), 'source' => 'entry'],
            ['buyer' => $data['buyer'] ?? null, 'plan_qty' => $data['plan_qty'], 'created_by' => $request->user()->id]
        );

        return back()->with('success', 'Plan row saved.');
    }

    public function planDestroy(ProductionLinePlan $plan)
    {
        abort_unless($plan->source === 'entry', 403, 'Rows that came from an Excel upload can only be replaced by uploading again.');
        $plan->delete();

        return back()->with('success', 'Plan row removed.');
    }

    /** Mark a day as an off day (holiday, closure): the missing-data alert stops asking for it. */
    public function offDayStore(Request $request)
    {
        $data = $request->validate(['off_date' => ['required', 'date'], 'reason' => ['nullable', 'string', 'max:255']], ['off_date.required' => 'Choose the date.']);
        $date = Carbon::parse($data['off_date'])->toDateString();

        DB::transaction(function () use ($date, $data, $request) {
            \App\Models\ProductionDutyDay::whereDate('duty_date', $date)->delete();
            \App\Models\ProductionOffDay::updateOrCreate(['off_date' => $date], ['reason' => $data['reason'] ?? null, 'created_by' => $request->user()->id]);
        });

        return redirect()->route('production_reports.plan', ['month' => substr($date, 0, 7)])->with('success', Carbon::parse($date)->format('d M Y').' is marked as an off day.');
    }

    /** Mark a day as worked although it is usually off (a duty Friday): the missing-data alert asks for its data. */
    public function dutyDayStore(Request $request)
    {
        $data = $request->validate(['off_date' => ['required', 'date'], 'reason' => ['nullable', 'string', 'max:255']], ['off_date.required' => 'Choose the date.']);
        $date = Carbon::parse($data['off_date'])->toDateString();

        DB::transaction(function () use ($date, $data, $request) {
            \App\Models\ProductionOffDay::whereDate('off_date', $date)->delete();
            \App\Models\ProductionDutyDay::updateOrCreate(['duty_date' => $date], ['reason' => $data['reason'] ?? null, 'created_by' => $request->user()->id]);
        });

        return redirect()->route('production_reports.plan', ['month' => substr($date, 0, 7)])->with('success', Carbon::parse($date)->format('d M Y').' is marked as a duty day.');
    }

    public function dutyDayDestroy(\App\Models\ProductionDutyDay $dutyDay)
    {
        $label = $dutyDay->duty_date->format('d M Y');
        $dutyDay->delete();

        return back()->with('success', $label.' is no longer marked as a duty day.');
    }

    public function offDayDestroy(\App\Models\ProductionOffDay $offDay)
    {
        $label = $offDay->off_date->format('d M Y');
        $offDay->delete();

        return back()->with('success', $label.' is a working day again.');
    }

    // -------------------------------------------------------------- Daily entry

    public function entry(Request $request)
    {
        $request->validate(['date' => ['nullable', 'date']]);
        $date = Carbon::parse($request->query('date') ?: now('Asia/Dhaka')->toDateString())->toDateString();

        $saved = ProductionDprEntry::whereDate('report_date', $date)->where('source', 'entry')->orderBy('line_no')->get();
        $savedKeys = $saved->map(fn ($r) => $r->line_no.'|'.$r->style)->flip();

        $rows = $saved->map(fn ($r) => [
            'line_no' => $r->line_no, 'buyer' => $r->buyer, 'style' => $r->style, 'plan_qty' => $r->plan_qty,
            'operators' => $r->operators, 'work_hours' => $r->work_hours, 'smv' => $r->smv,
            'output_qty' => $r->output_qty, 'remarks' => $r->remarks, 'status' => $r->status,
        ])->all();

        // Lines planned for this day that nobody has entered yet start from the
        // plan and from the last known operators / hours / SMV of the same style.
        $planned = ProductionLinePlan::whereDate('plan_date', $date)->orderBy('line_no')->get()
            ->unique(fn ($p) => $p->line_no.'|'.$p->style);

        foreach ($planned as $p) {
            if ($savedKeys->has($p->line_no.'|'.$p->style)) {
                continue;
            }
            $last = ProductionDprEntry::where('line_no', $p->line_no)->where('style', $p->style)->where('report_date', '<', $date)->orderByDesc('report_date')->first();
            $rows[] = [
                'line_no' => $p->line_no, 'buyer' => $p->buyer, 'style' => $p->style, 'plan_qty' => $p->plan_qty,
                'operators' => $last?->operators, 'work_hours' => $last?->work_hours, 'smv' => $last?->smv,
                'output_qty' => null, 'remarks' => null, 'status' => null,
            ];
        }

        usort($rows, fn ($a, $b) => $a['line_no'] <=> $b['line_no']);

        return view('production-reports.entry', [
            'date' => $date, 'rows' => $rows,
            'canCreate' => $request->user()->can('production_reports.dpr.create'),
            'canApprove' => $request->user()->can('production_reports.dpr.approve'),
            'submitted' => $saved->where('status', 'submitted')->count(),
            'approved' => $saved->where('status', 'approved')->count(),
        ]);
    }

    public function entryStore(Request $request)
    {
        $request->validate([
            'report_date' => ['required', 'date'], 'action' => ['required', 'in:save,submit'],
            'rows' => ['required', 'array', 'max:200'],
            'rows.*.line_no' => ['required', 'integer', 'between:1,99'], 'rows.*.style' => ['required', 'string', 'max:255'],
            'rows.*.buyer' => ['nullable', 'string', 'max:255'],
            'rows.*.plan_qty' => ['nullable', 'integer', 'min:0', 'max:1000000'], 'rows.*.output_qty' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'rows.*.operators' => ['nullable', 'integer', 'min:0', 'max:500'], 'rows.*.work_hours' => ['nullable', 'numeric', 'min:0', 'max:24'],
            'rows.*.smv' => ['nullable', 'numeric', 'min:0', 'max:1000'], 'rows.*.remarks' => ['nullable', 'string', 'max:255'],
        ]);

        $date = Carbon::parse($request->input('report_date'))->toDateString();
        $status = $request->input('action') === 'submit' ? 'submitted' : 'draft';
        $saved = 0;

        DB::transaction(function () use ($request, $date, $status, &$saved) {
            foreach ($request->input('rows') as $row) {
                // A blank Output means "not entered yet". Zero must be typed.
                if (! isset($row['output_qty']) || $row['output_qty'] === '') {
                    continue;
                }

                ProductionDprEntry::updateOrCreate(
                    ['report_date' => $date, 'line_no' => (int) $row['line_no'], 'style' => trim($row['style']), 'source' => 'entry'],
                    [
                        'buyer' => $row['buyer'] ?? null, 'plan_qty' => (int) ($row['plan_qty'] ?? 0), 'output_qty' => (int) $row['output_qty'],
                        'operators' => ($row['operators'] ?? '') === '' ? null : (int) $row['operators'],
                        'work_hours' => ($row['work_hours'] ?? '') === '' ? null : (float) $row['work_hours'],
                        'smv' => ($row['smv'] ?? '') === '' ? null : (float) $row['smv'],
                        'remarks' => $row['remarks'] ?? null, 'status' => $status, 'entered_by' => $request->user()->id, 'approved_by' => null,
                    ]
                );
                $saved++;
            }
        });

        if ($saved === 0) {
            return back()->withInput()->withErrors(['rows' => 'Enter an Output for at least one line. Type 0 if a line made nothing.']);
        }

        return redirect()->route('production_reports.entry', ['date' => $date])
            ->with('success', $saved.' line(s) '.($status === 'submitted' ? 'submitted. The reports now include them.' : 'saved as draft. Drafts are not counted in the reports until you submit.'));
    }

    public function entryApprove(Request $request)
    {
        $data = $request->validate(['report_date' => ['required', 'date']]);
        $date = Carbon::parse($data['report_date'])->toDateString();

        $count = ProductionDprEntry::whereDate('report_date', $date)->where('source', 'entry')->where('status', 'submitted')
            ->update(['status' => 'approved', 'approved_by' => $request->user()->id]);

        return redirect()->route('production_reports.entry', ['date' => $date])
            ->with($count ? 'success' : 'error', $count ? "{$count} line(s) approved." : 'Nothing is waiting for approval on this day.');
    }

    // ------------------------------------------------------------------- Upload

    public function upload(Request $request)
    {
        $pending = null;
        $preview = null;
        $allowed = ProductionReportUpload::allowedTypes($request->user());

        if ($request->query('upload')) {
            $pending = ProductionReportUpload::where('status', 'pending')->whereIn('type', $allowed)->findOrFail($request->query('upload'));
            $parsed = $this->import->parse($pending->type, Storage::disk('local')->path($pending->path));
            $preview = [
                'rows' => array_slice($parsed['rows'], 0, 12), 'total' => count($parsed['rows']), 'warnings' => $parsed['warnings'],
                'from' => $parsed['from'], 'to' => $parsed['to'], 'buildup_days' => collect($parsed['buildup'] ?? [])->pluck('report_date')->unique()->count(),
            ];
        }

        $bytes = fn (string $v) => (int) $v * match (strtoupper(substr(trim($v), -1))) { 'G' => 1073741824, 'M' => 1048576, 'K' => 1024, default => 1 };
        $limit = min($bytes((string) ini_get('upload_max_filesize')) ?: PHP_INT_MAX, $bytes((string) ini_get('post_max_size')) ?: PHP_INT_MAX, self::UPLOAD_MAX_KB * 1024);

        return view('production-reports.upload', [
            'limitBytes' => $limit, 'limitMb' => round($limit / 1048576, 1),
            'types' => array_intersect_key(ProductionReportUpload::TYPES, array_flip($allowed)), 'pending' => $pending, 'preview' => $preview,
            'selectedType' => in_array($request->query('type'), $allowed, true) ? $request->query('type') : null,
            'recent' => ProductionReportUpload::with('uploader:id,name')->whereIn('type', $allowed)->latest()->limit(10)->get(),
        ]);
    }

    public function uploadStore(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', 'in:'.implode(',', ProductionReportUpload::allowedTypes($request->user()))],
            'file' => ['required', 'file', 'mimes:xlsx,xlsm', 'max:'.self::UPLOAD_MAX_KB],
        ], ['file.mimes' => 'Upload an Excel file (.xlsx).']);

        $file = $request->file('file');
        $path = $file->store('production-reports', 'local');

        try {
            $parsed = $this->import->parse($data['type'], Storage::disk('local')->path($path));
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);

            return back()->withErrors(['file' => 'This file could not be read. Check that it is the correct Excel report.']);
        }

        if ($parsed['rows'] === []) {
            Storage::disk('local')->delete($path);

            return back()->withErrors(['file' => 'No usable rows were found. '.implode(' ', $parsed['warnings'])]);
        }

        $upload = ProductionReportUpload::create([
            'type' => $data['type'], 'original_name' => mb_substr($file->getClientOriginalName(), 0, 255), 'path' => $path,
            'status' => 'pending', 'row_count' => count($parsed['rows']), 'date_from' => $parsed['from'], 'date_to' => $parsed['to'],
            'warnings' => $parsed['warnings'], 'uploaded_by' => $request->user()->id,
        ]);

        return redirect()->route('production_reports.upload', ['upload' => $upload->id]);
    }

    /**
     * The shipment workbook is the whole plan of its month, so a new file replaces the old one.
     * Saving row by row is not enough: when a style moves to another ex-factory date, its row on
     * the old date would stay and its order quantity would be counted twice.
     *
     * The month with the most rows is cleared fully. For any other month only the dates in the
     * file are cleared, so one stray date cannot wipe a month that came from another file. Rows
     * typed by hand are kept.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function clearOldShipmentPlan(array $rows): void
    {
        foreach (['style' => ProductionShipmentRow::where('source', 'upload'), 'fob' => ProductionShipmentFob::query()] as $kind => $query) {
            $dates = collect($rows)->where('kind', $kind)->pluck('ex_factory_date');
            if ($dates->isEmpty()) {
                continue; // that sheet was not in the file, keep what we have
            }

            $month = Carbon::parse($dates->countBy(fn ($d) => substr($d, 0, 7))->sortDesc()->keys()->first().'-01');

            $query->where(function ($q) use ($month, $dates) {
                $q->where(fn ($m) => $m->whereDate('ex_factory_date', '>=', $month->toDateString())->whereDate('ex_factory_date', '<=', $month->copy()->endOfMonth()->toDateString()));
                foreach ($dates->unique()->reject(fn ($d) => str_starts_with($d, $month->format('Y-m'))) as $d) {
                    $q->orWhereDate('ex_factory_date', $d);
                }
            })->delete();
        }
    }

    public function uploadConfirm(Request $request, ProductionReportUpload $upload)
    {
        abort_unless(ProductionReportUpload::mayUpload($request->user(), $upload->type), 403);

        // A double click must not import twice: claim the upload first.
        $claimed = ProductionReportUpload::where('id', $upload->id)->where('status', 'pending')->update(['status' => 'importing']);
        abort_unless($claimed === 1, 404);

        try {
            $parsed = $this->import->parse($upload->type, Storage::disk('local')->path($upload->path));

            DB::transaction(function () use ($parsed, $upload, $request) {
                if ($upload->type === 'shipment') {
                    $this->clearOldShipmentPlan($parsed['rows']);
                } elseif ($upload->type === 'machine') {
                    // The file holds each of its days in full, so a corrected style must not leave its old row behind.
                    foreach (collect($parsed['rows'])->pluck('report_date')->unique() as $d) {
                        ProductionMachineEntry::whereDate('report_date', $d)->delete();
                    }
                }

                foreach ($parsed['rows'] as $row) {
                    if ($upload->type === 'dhu') {
                        ProductionDhuEntry::updateOrCreate(
                            ['report_date' => $row['report_date'], 'line_no' => $row['line_no'], 'style' => $row['style'], 'colour' => $row['colour'], 'source' => 'upload'],
                            [
                                'floor' => $row['floor'], 'buyer' => $row['buyer'], 'check_qty' => $row['check_qty'], 'pass_qty' => $row['pass_qty'],
                                'total_defects' => $row['total_defects'], 'defects' => $row['defects'], 'status' => 'approved', 'upload_id' => $upload->id, 'entered_by' => $request->user()->id,
                            ]
                        );
                    } elseif ($upload->type === 'shipment') {
                        if ($row['kind'] === 'fob') {
                            ProductionShipmentFob::updateOrCreate(
                                ['ex_factory_date' => $row['ex_factory_date'], 'order_status' => $row['order_status'], 'ship_status' => $row['ship_status']],
                                ['plan_fob' => $row['plan_fob'], 'ship_fob' => $row['ship_fob'], 'upload_id' => $upload->id]
                            );
                        } else {
                            ProductionShipmentRow::updateOrCreate(
                                ['ex_factory_date' => $row['ex_factory_date'], 'buyer' => $row['buyer'], 'style' => $row['style'], 'source' => 'upload'],
                                [
                                    'ihod_date' => $row['ihod_date'], 'ship_status' => $row['ship_status'], 'order_qty' => $row['order_qty'], 'cutting_qty' => $row['cutting_qty'],
                                    'input_qty' => $row['input_qty'], 'output_qty' => $row['output_qty'], 'pack_qty' => $row['pack_qty'], 'ship_qty' => $row['ship_qty'], 'upload_id' => $upload->id, 'created_by' => $request->user()->id,
                                ]
                            );
                        }
                    } elseif ($upload->type === 'machine') {
                        ProductionMachineEntry::create($row + ['upload_id' => $upload->id]);
                    } elseif ($upload->type === 'line_plan') {
                        ProductionLinePlan::updateOrCreate(
                            ['plan_date' => $row['plan_date'], 'line_no' => $row['line_no'], 'style' => $row['style'], 'source' => 'upload'],
                            ['buyer' => $row['buyer'], 'plan_qty' => $row['plan_qty'], 'upload_id' => $upload->id, 'created_by' => $request->user()->id]
                        );
                    } else {
                        ProductionDprEntry::updateOrCreate(
                            ['report_date' => $row['report_date'], 'line_no' => $row['line_no'], 'style' => $row['style'], 'source' => 'upload'],
                            [
                                'buyer' => $row['buyer'], 'operators' => $row['operators'], 'work_hours' => $row['work_hours'], 'smv' => $row['smv'],
                                'plan_qty' => $row['plan_qty'], 'output_qty' => $row['output_qty'], 'remarks' => $row['remarks'],
                                'status' => 'approved', 'upload_id' => $upload->id, 'entered_by' => $request->user()->id,
                            ]
                        );
                    }
                }

                // A day made blank in the Excel (an off day) must not keep its old plan.
                foreach ($parsed['buildup_blank'] ?? [] as $b) {
                    \App\Models\ProductionBuildupDay::whereDate('report_date', $b['report_date'])->where('stage', $b['stage'])->delete();
                }

                foreach ($parsed['buildup'] ?? [] as $b) {
                    \App\Models\ProductionBuildupDay::updateOrCreate(
                        ['report_date' => $b['report_date'], 'stage' => $b['stage']],
                        ['plan_qty' => $b['plan_qty'], 'actual_qty' => $b['actual_qty'], 'upload_id' => $upload->id]
                    );
                }

                foreach ($parsed['day_totals'] ?? [] as $t) {
                    \App\Models\ProductionDprDayTotal::updateOrCreate(['report_date' => $t['report_date']], $t + ['upload_id' => $upload->id]);
                }

                $upload->update(['status' => 'imported', 'imported_by' => $request->user()->id, 'imported_at' => now()]);
            });
        } catch (\Throwable $e) {
            $upload->update(['status' => 'pending']); // let the person try again

            throw $e;
        }

        $month = $parsed['from'] ? substr($parsed['from'], 0, 7) : null;

        // Land on a page this person can open: someone with only DPR or Line Plan
        // entry rights does not see the Overview.
        $user = $request->user();
        $target = match ($upload->type) {
            'dhu' => 'production_reports.dhu',
            'shipment' => 'production_reports.shipment',
            'machine' => $user->can('production_reports.machine.view') ? 'production_reports.machine' : 'production_reports.upload',
            'line_plan' => $user->can('production_reports.view') ? 'production_reports.index' : 'production_reports.plan',
            default => $user->can('production_reports.view') ? 'production_reports.index' : (config('production.manual_entry') ? 'production_reports.entry' : 'production_reports.upload'),
        };

        return redirect()->route($target, array_filter(['month' => $month]))
            ->with('success', count($parsed['rows']).' row(s) imported from '.$upload->original_name.'.');
    }

    public function uploadCancel(Request $request, ProductionReportUpload $upload)
    {
        abort_unless(ProductionReportUpload::mayUpload($request->user(), $upload->type), 403);
        abort_unless($upload->status === 'pending', 404);
        Storage::disk('local')->delete($upload->path);
        $upload->update(['status' => 'cancelled']);

        return redirect()->route('production_reports.upload')->with('success', 'Upload cancelled. Nothing was imported.');
    }

    public function mailSend(Request $request, \App\Services\ProductionDailySummaryMailer $mailer)
    {
        $data = $request->validate(['date' => ['nullable', 'date']]);
        $result = $mailer->send($data['date'] ?? null, $request->user()->id);

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    /** Month to open when none is chosen: the latest one that has data. */
    private function latestMonth(): string
    {
        $latest = collect([ProductionDprEntry::max('report_date'), ProductionLinePlan::max('plan_date')])->filter()->max();

        return $latest ? Carbon::parse($latest)->format('Y-m') : now('Asia/Dhaka')->format('Y-m');
    }
}
