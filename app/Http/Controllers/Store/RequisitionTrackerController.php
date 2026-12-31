<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\GsTrackerHold;
use App\Models\GsTrackerLine;
use App\Models\GsTrackerPayment;
use App\Models\PurchaseRequisitionItem;
use App\Services\RequisitionTracker;
use App\Services\RequisitionTrackerImport;
use App\Support\TableXlsx;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Requisition Tracker (Supply Chain General): every requisition line from request to payment,
 * a dashboard of it, and the payments SCM types. See App\Services\RequisitionTracker.
 * Viewing: Admin, Management, store.req_tracker.view. Changing: Admin, store.req_tracker.edit.
 */
class RequisitionTrackerController extends Controller
{
    private const FILTERS = ['q', 'month', 'department', 'category', 'supplier', 'status', 'pay', 'source'];
    private const PER_PAGE = 100;

    public function __construct(private readonly RequisitionTracker $tracker)
    {
    }

    private function canEdit(Request $request): bool
    {
        return $request->user()->can('store.req_tracker.edit');
    }

    public function index(Request $request)
    {
        $filters = array_filter($request->only(self::FILTERS), fn ($v) => $v !== null && $v !== '');
        $all = $this->tracker->rows();
        $rows = $this->tracker->filter($all, $filters);
        $page = max(1, (int) $request->query('page', 1));

        return view('store.purchasing.req-tracker', [
            'rows' => new LengthAwarePaginator($rows->forPage($page, self::PER_PAGE)->values(), $rows->count(), self::PER_PAGE, $page, ['path' => $request->url(), 'query' => $filters]),
            'filters' => $filters,
            'options' => $this->options($all),
            'totals' => [
                'lines' => $rows->count(),
                'required' => (float) $rows->sum('req_amount'),
                'paid' => (float) $rows->sum('paid'),
                'pending' => $rows->where('group', 'Pending')->count(),
            ],
            'canEdit' => $this->canEdit($request),
            'hasImported' => GsTrackerLine::where('source', 'import')->exists(),
        ]);
    }

    public function export(Request $request)
    {
        $rows = $this->tracker->filter($this->tracker->rows(), array_filter($request->only(self::FILTERS)));

        $headings = ['Requisition Date', 'Requisition No', 'CS No', 'PO No', 'GRN', 'Requested By', 'Item Name', 'Unit', 'Specification', 'Department', 'Category',
            'Req. Qty', 'Unit Price', 'Required Amount', 'Challan / Bill No', 'Supplier', 'PO Qty', 'PO Pending Qty', 'Received Qty', 'Status', 'Completion Date', 'Days Given', 'Days Elapsed',
            'Amount Paid', 'Last Paid On', 'Payment Type', 'Amount Adjusted'];

        $body = $rows->map(fn (array $r) => [$r['date'], $r['req_no'], $r['cs_no'], $r['po_no'], $r['grn'], $r['requested_by'], $r['item'], $r['unit'], $r['spec'],
            $r['department'], $r['category'], $r['req_qty'], $r['unit_price'], $r['req_amount'], $r['challan'], $r['supplier'], $r['po_qty'], $r['po_pending'], $r['recv_qty'], $r['status'],
            $r['completion'], $r['days_given'], $r['days_elapsed'], $r['paid'] ?: null, $r['last_paid_on'], $r['pay_types'], $r['adjusted'] ?: null])->all();

        return TableXlsx::download('Requisition-Tracker-'.now()->format('Y-m-d').'.xlsx', 'Requisition Tracker', $headings, $body,
            [11 => '#,##0.####', 12 => '#,##0.00', 13 => '#,##0.00', 16 => '#,##0.####', 17 => '#,##0.####', 18 => '#,##0.####', 23 => '#,##0.00', 26 => '#,##0.00']);
    }

    public function dashboard(Request $request)
    {
        $filters = array_filter($request->only(['month', 'department', 'category']));
        $all = $this->tracker->rows();

        return view('store.purchasing.req-dashboard', [
            'summary' => $this->tracker->summary($this->tracker->filter($all, $filters)),
            'filters' => $filters,
            'options' => $this->options($all),
            'highValue' => RequisitionTracker::HIGH_VALUE,
        ]);
    }

    public function payments(Request $request, string $key)
    {
        $row = $this->tracker->rows()->firstWhere('key', $key);
        abort_if($row === null, 404);

        return view('store.purchasing.req-payments', [
            'row' => $row,
            'types' => GsTrackerPayment::TYPES,
            'canEdit' => $this->canEdit($request),
            'isSystem' => $row['source'] === 'system',
        ]);
    }

    public function storePayment(Request $request, string $key)
    {
        $owner = $this->owner($key);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'paid_on' => ['nullable', 'date', 'before_or_equal:today'],
            'payment_type' => ['nullable', 'in:'.implode(',', GsTrackerPayment::TYPES)],
            'paid_to' => ['nullable', 'string', 'max:255'],
            'adjusted_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'adjusted_on' => ['nullable', 'date', 'before_or_equal:today'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ], ['amount.required' => 'Enter the amount paid.']);

        GsTrackerPayment::create(array_map(fn ($v) => $v === '' ? null : $v, $data) + $owner + ['created_by' => $request->user()->id]);

        return redirect()->route('store.purchasing.tracker.payments', $key)->with('success', 'Payment saved.');
    }

    public function destroyPayment(GsTrackerPayment $payment)
    {
        $key = $payment->purchase_requisition_item_id ? 's'.$payment->purchase_requisition_item_id : 'l'.$payment->gs_tracker_line_id;
        $payment->delete();

        return redirect()->route('store.purchasing.tracker.payments', $key)->with('success', 'Payment removed.');
    }

    /** Put a line on hold or suspend it; an empty status brings it back. */
    public function hold(Request $request, string $key)
    {
        $data = $request->validate([
            'status' => ['nullable', 'in:'.implode(',', GsTrackerHold::STATUSES)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $owner = $this->owner($key);
        $status = $data['status'] ?? null;

        if (isset($owner['purchase_requisition_item_id'])) {
            $status
                ? GsTrackerHold::updateOrCreate(['purchase_requisition_item_id' => $owner['purchase_requisition_item_id']], ['status' => $status, 'note' => $data['note'] ?? null, 'updated_by' => $request->user()->id])
                : GsTrackerHold::where('purchase_requisition_item_id', $owner['purchase_requisition_item_id'])->delete();
        } else {
            $line = GsTrackerLine::findOrFail($owner['gs_tracker_line_id']);
            if ($status) {
                $line->update(['rcv_status' => $status]);
            } elseif (in_array($line->rcv_status, GsTrackerHold::STATUSES, true)) {
                $line->update(['rcv_status' => 'Pending']);
            }
        }

        return back()->with('success', $status ? 'Line marked '.$status.'.' : 'Line is active again.');
    }

    /** Bring in the lines of the old Excel workbook (replaces an earlier import). */
    public function import(Request $request, RequisitionTrackerImport $import)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xlsm', 'max:20480']], [
            'file.required' => 'Choose the Excel file.',
            'file.mimes' => 'The file must be an Excel workbook (.xlsx).',
        ]);

        try {
            $result = $import->run($request->file('file')->getRealPath(), $request->user()->id);
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('store.purchasing.tracker.index')
            ->with('success', $result['lines'].' lines and '.$result['payments'].' payments imported.'.($result['skipped'] ? ' '.$result['skipped'].' rows without an item name were skipped.' : ''));
    }

    /** @return array<string, int> the column that ties a payment to its line */
    private function owner(string $key): array
    {
        abort_unless(preg_match('/^([sl])(\d+)$/', $key, $m) === 1, 404);

        if ($m[1] === 's') {
            abort_unless(PurchaseRequisitionItem::whereKey($m[2])->exists(), 404);

            return ['purchase_requisition_item_id' => (int) $m[2]];
        }

        abort_unless(GsTrackerLine::whereKey($m[2])->exists(), 404);

        return ['gs_tracker_line_id' => (int) $m[2]];
    }

    private function options($all): array
    {
        $names = fn (string $field) => $all->pluck($field)->map(fn ($v) => trim((string) $v))->filter()->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();

        return [
            'departments' => $names('department'),
            'categories' => $names('category'),
            'suppliers' => $names('supplier'),
            'months' => $all->pluck('date')->filter()->map(fn ($d) => substr($d, 0, 7))->unique()->sortDesc()->values(),
        ];
    }
}
