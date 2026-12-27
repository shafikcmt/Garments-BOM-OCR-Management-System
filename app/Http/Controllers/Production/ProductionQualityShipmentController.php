<?php

namespace App\Http\Controllers\Production;

use App\Http\Controllers\Controller;
use App\Models\ProductionDhuEntry;
use App\Models\ProductionDprEntry;
use App\Models\ProductionShipmentRow;
use App\Services\ProductionQualityShipmentService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** DHU (quality) and Shipment screens of Production Reports. */
class ProductionQualityShipmentController extends Controller
{
    public function __construct(private ProductionQualityShipmentService $service)
    {
    }

    // -------------------------------------------------------------------- DHU

    public function dhu(Request $request)
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m'], 'up_to' => ['nullable', 'date'], 'floor' => ['nullable', 'in:'.implode(',', array_keys(\App\Support\ProductionFloors::MAP))]]);
        $month = $request->query('month') ?: (ProductionDhuEntry::max('report_date') ? Carbon::parse(ProductionDhuEntry::max('report_date'))->format('Y-m') : now('Asia/Dhaka')->format('Y-m'));

        $floor = $request->query('floor') ?: null;
        $upTo = $request->query('up_to') ?: null;

        return view('production-reports.dhu', ['filters' => ['month' => $month, 'up_to' => $upTo, 'floor' => $floor], 'd' => $this->service->dhu($month, \App\Support\ProductionFloors::lines($floor), $upTo), 'canUpload' => \App\Models\ProductionReportUpload::mayUpload($request->user(), 'dhu'), 'canEntry' => config('production.manual_entry') && $request->user()->can('production_reports.dhu.create')]);
    }

    public function dhuEntry(Request $request)
    {
        $request->validate(['date' => ['nullable', 'date']]);
        $date = Carbon::parse($request->query('date') ?: now('Asia/Dhaka')->toDateString())->toDateString();

        $saved = ProductionDhuEntry::whereDate('report_date', $date)->where('source', 'entry')->orderBy('line_no')->get();
        $keys = $saved->map(fn ($r) => $r->line_no.'|'.$r->style.'|'.$r->colour)->flip();

        $rows = $saved->map(fn ($r) => [
            'line_no' => $r->line_no, 'floor' => $r->floor, 'buyer' => $r->buyer, 'style' => $r->style, 'colour' => $r->colour,
            'check_qty' => $r->check_qty, 'pass_qty' => $r->pass_qty, 'total_defects' => $r->total_defects,
            'main_defect' => array_key_first($r->defects ?? []) , 'status' => $r->status,
        ])->all();

        // Lines that sewed that day (from the DPR) start the list, so nobody retypes line and style.
        foreach (ProductionDprEntry::whereDate('report_date', $date)->where('output_qty', '>', 0)->orderBy('line_no')->get()->unique(fn ($p) => $p->line_no.'|'.$p->style) as $p) {
            if ($keys->has($p->line_no.'|'.$p->style.'|')) {
                continue;
            }
            $rows[] = ['line_no' => $p->line_no, 'floor' => null, 'buyer' => $p->buyer, 'style' => $p->style, 'colour' => '', 'check_qty' => null, 'pass_qty' => null, 'total_defects' => null, 'main_defect' => null, 'status' => null];
        }

        usort($rows, fn ($a, $b) => $a['line_no'] <=> $b['line_no']);

        return view('production-reports.dhu-entry', [
            'date' => $date, 'rows' => $rows, 'canCreate' => $request->user()->can('production_reports.dhu.create'),
            'canApprove' => $request->user()->can('production_reports.dhu.approve'),
            'submitted' => $saved->where('status', 'submitted')->count(), 'approved' => $saved->where('status', 'approved')->count(),
        ]);
    }

    public function dhuEntryStore(Request $request)
    {
        $request->validate([
            'report_date' => ['required', 'date'], 'action' => ['required', 'in:save,submit'], 'rows' => ['required', 'array', 'max:200'],
            'rows.*.line_no' => ['required', 'integer', 'between:1,99'], 'rows.*.style' => ['required', 'string', 'max:255'],
            'rows.*.buyer' => ['nullable', 'string', 'max:255'], 'rows.*.colour' => ['nullable', 'string', 'max:255'], 'rows.*.floor' => ['nullable', 'string', 'max:60'],
            'rows.*.check_qty' => ['nullable', 'integer', 'min:0', 'max:1000000'], 'rows.*.pass_qty' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'rows.*.total_defects' => ['nullable', 'integer', 'min:0', 'max:1000000'], 'rows.*.main_defect' => ['nullable', 'string', 'max:80'],
        ]);

        $date = Carbon::parse($request->input('report_date'))->toDateString();
        $status = $request->input('action') === 'submit' ? 'submitted' : 'draft';
        $saved = 0;

        DB::transaction(function () use ($request, $date, $status, &$saved) {
            foreach ($request->input('rows') as $row) {
                if (! isset($row['check_qty']) || $row['check_qty'] === '') {
                    continue; // blank = not checked yet
                }

                $defects = (int) ($row['total_defects'] ?? 0);
                $main = trim((string) ($row['main_defect'] ?? ''));

                ProductionDhuEntry::updateOrCreate(
                    ['report_date' => $date, 'line_no' => (int) $row['line_no'], 'style' => trim($row['style']), 'colour' => trim((string) ($row['colour'] ?? '')), 'source' => 'entry'],
                    [
                        'floor' => $row['floor'] ?? null, 'buyer' => $row['buyer'] ?? null, 'check_qty' => (int) $row['check_qty'],
                        'pass_qty' => (int) ($row['pass_qty'] ?? 0), 'total_defects' => $defects,
                        'defects' => $defects > 0 ? [($main !== '' ? $main : 'Not specified') => $defects] : [],
                        'status' => $status, 'entered_by' => $request->user()->id,
                    ]
                );
                $saved++;
            }
        });

        if ($saved === 0) {
            return back()->withInput()->withErrors(['rows' => 'Enter Checked pieces for at least one line.']);
        }

        return redirect()->route('production_reports.dhu.entry', ['date' => $date])->with('success', $saved.' line(s) '.($status === 'submitted' ? 'submitted. The reports now include them.' : 'saved as draft. Drafts are not counted in the reports until you submit.'));
    }

    public function dhuEntryApprove(Request $request)
    {
        $date = Carbon::parse($request->validate(['report_date' => ['required', 'date']])['report_date'])->toDateString();
        $n = ProductionDhuEntry::whereDate('report_date', $date)->where('source', 'entry')->where('status', 'submitted')->update(['status' => 'approved']);

        return redirect()->route('production_reports.dhu.entry', ['date' => $date])->with($n ? 'success' : 'error', $n ? "{$n} line(s) approved." : 'Nothing is waiting for approval on this day.');
    }

    // --------------------------------------------------------------- Shipment

    public function shipment(Request $request)
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $latest = ProductionShipmentRow::max('ex_factory_date');
        $month = $request->query('month') ?: ($latest ? Carbon::parse($latest)->format('Y-m') : now('Asia/Dhaka')->format('Y-m'));
        $start = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();

        return view('production-reports.shipment', [
            'd' => $this->service->shipment($month), 'canCreate' => $request->user()->can('production_reports.shipment.create'),
            'canUpload' => \App\Models\ProductionReportUpload::mayUpload($request->user(), 'shipment'),
            'rows' => ProductionShipmentRow::whereBetween('ex_factory_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()])->orderBy('ex_factory_date')->orderBy('buyer')->get(),
        ]);
    }

    public function shipmentStore(Request $request)
    {
        $d = $request->validate([
            'ex_factory_date' => ['required', 'date'], 'buyer' => ['nullable', 'string', 'max:255'], 'style' => ['required', 'string', 'max:255'],
            'order_qty' => ['required', 'integer', 'min:0', 'max:10000000'], 'cutting_qty' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'input_qty' => ['nullable', 'integer', 'min:0', 'max:10000000'], 'output_qty' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'pack_qty' => ['nullable', 'integer', 'min:0', 'max:10000000'], 'ship_qty' => ['nullable', 'integer', 'min:0', 'max:10000000'],
        ]);

        ProductionShipmentRow::updateOrCreate(
            ['ex_factory_date' => $d['ex_factory_date'], 'buyer' => trim((string) ($d['buyer'] ?? '')), 'style' => trim($d['style']), 'source' => 'entry'],
            [
                'order_qty' => $d['order_qty'], 'cutting_qty' => (int) ($d['cutting_qty'] ?? 0), 'input_qty' => (int) ($d['input_qty'] ?? 0),
                'output_qty' => (int) ($d['output_qty'] ?? 0), 'pack_qty' => (int) ($d['pack_qty'] ?? 0), 'ship_qty' => (int) ($d['ship_qty'] ?? 0),
                'created_by' => $request->user()->id,
            ]
        );

        return redirect()->route('production_reports.shipment', ['month' => substr($d['ex_factory_date'], 0, 7)])->with('success', 'Shipment row saved.');
    }

    public function shipmentDestroy(ProductionShipmentRow $row)
    {
        abort_unless($row->source === 'entry', 403, 'Rows that came from an Excel upload can only be replaced by uploading again.');
        $row->delete();

        return back()->with('success', 'Shipment row removed.');
    }
}
