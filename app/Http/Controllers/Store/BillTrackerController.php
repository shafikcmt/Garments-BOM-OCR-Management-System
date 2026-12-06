<?php

namespace App\Http\Controllers\Store;

use App\Exports\BillTrackerExport;
use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\GeneralStockSupplier;
use App\Models\GsBillTracking;
use App\Services\BillTracker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Bill Tracker: supplier bills from Receiving to the cheque, for the Supply
 * Chain General desk. The rows are made from Receiving (App\Services\BillTracker);
 * SCM enters the stage dates here.
 */
class BillTrackerController extends Controller
{
    public function __construct(private readonly BillTracker $tracker)
    {
    }

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $bills = $this->query($filters)->paginate(30)->withQueryString();

        return view('store.purchasing.bill-tracker', [
            'bills' => $bills,
            'filters' => $filters,
            'summary' => $this->summary(),
            'suppliers' => GeneralStockSupplier::selectable()->get(['id', 'name']),
            'canEdit' => $request->user()->can('store.bill_tracker.edit'),
            'warnDays' => BillTracker::warnDays(),
            'lateDays' => BillTracker::lateDays(),
        ]);
    }

    public function export(Request $request)
    {
        $filters = $this->filters($request);

        return Excel::download(new BillTrackerExport($this->query($filters)->get()), 'Bill-Tracker-'.now()->format('Y-m-d').'.xlsx');
    }

    /** The warning shown under the Challan / Invoice No box: is this number already in the tracker? */
    public function checkChallan(Request $request)
    {
        $v = $request->validate([
            'challan_no' => ['nullable', 'string', 'max:100'],
            'supplier_id' => ['nullable', 'integer'],
            'supplier_name' => ['nullable', 'string', 'max:255'],
            'except' => ['nullable', 'integer'],
        ]);

        $supplier = ($v['supplier_id'] ?? null) ? GeneralStockSupplier::find($v['supplier_id']) : null;

        return response()->json($this->tracker->matchesFor(
            $v['challan_no'] ?? null,
            $supplier?->id,
            $supplier?->name ?: ($v['supplier_name'] ?? null),
            $v['except'] ?? null,
        ));
    }

    /** Save the stage dates, the amount on the supplier's bill and the remarks of one bill. */
    public function update(Request $request, GsBillTracking $bill)
    {
        $rules = ['challan_no' => ['nullable', 'string', 'max:100'], 'bill_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999'], 'remarks' => ['nullable', 'string', 'max:1000']];
        foreach (array_keys(GsBillTracking::STAGES) as $column) {
            $rules[$column] = ['nullable', 'date'];
        }

        $data = $request->validate($rules);
        $dates = array_intersect_key($data, GsBillTracking::STAGES);

        $this->tracker->assertDates($bill, $dates);

        if ($request->has('challan_no') && ($error = $this->tracker->changeChallan($bill, $data['challan_no'] ?? null))) {
            return back()->withInput()->withErrors(['challan_no' => $error]);
        }

        $bill->forceFill($dates + [
            'bill_amount' => ($data['bill_amount'] ?? '') === '' ? null : $data['bill_amount'],
            'remarks' => trim((string) ($data['remarks'] ?? '')) ?: null,
            'updated_by' => $request->user()->id,
        ])->save();

        return back()->with('success', 'Bill '.($bill->challan_no ?: '#'.$bill->id).' updated.');
    }

    /** "Done today": date the step the bill is waiting for as today. */
    public function advance(Request $request, GsBillTracking $bill)
    {
        $stage = $bill->currentStage();

        if ($stage === null) {
            return back()->with('error', 'This bill is already completed.');
        }

        $dates = [];
        foreach (array_keys(GsBillTracking::STAGES) as $column) {
            $dates[$column] = $bill->{$column}?->toDateString();
        }
        $dates[$stage] = Carbon::today()->toDateString();

        $this->tracker->assertDates($bill, $dates);
        $bill->forceFill([$stage => Carbon::today(), 'updated_by' => $request->user()->id])->save();

        return back()->with('success', GsBillTracking::STAGES[$stage].' done for '.($bill->challan_no ?: 'bill #'.$bill->id).'.');
    }

    /** A bill that has no receiving (a service bill, for example). */
    public function store(Request $request)
    {
        $data = $request->validate([
            'challan_date' => ['required', 'date', 'before_or_equal:today'],
            'challan_no' => ['nullable', 'string', 'max:100'],
            'general_stock_supplier_id' => ['nullable', 'integer', 'exists:general_stock_suppliers,id'],
            'supplier_name' => ['nullable', 'string', 'max:255'],
            'bill_amount' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ], [
            'challan_date.required' => 'Enter the bill date.',
            'bill_amount.required' => 'Enter the amount of the bill.',
        ]);

        $supplier = ($data['general_stock_supplier_id'] ?? null) ? GeneralStockSupplier::find($data['general_stock_supplier_id']) : null;
        $name = $supplier?->name ?: trim((string) ($data['supplier_name'] ?? ''));

        if ($name === '') {
            return back()->withInput()->withErrors(['supplier_name' => 'Choose the supplier or type its name.']);
        }

        // The same supplier's same challan / invoice no is one bill: update that one, never add a second.
        $twin = $this->tracker->findExisting($supplier?->id, $name, $data['challan_no'] ?? null);
        if ($twin) {
            return back()->withInput()->withErrors(['challan_no' => 'Challan / Invoice No "'.trim((string) $data['challan_no']).'" of '.$name.' is already in the tracker. Press Update on that bill instead.']);
        }

        GsBillTracking::create([
            'link_key' => 'm|'.\Illuminate\Support\Str::uuid(),
            'source' => GsBillTracking::SOURCE_MANUAL,
            'general_stock_supplier_id' => $supplier?->id,
            'supplier_name' => $name,
            'challan_no' => trim((string) ($data['challan_no'] ?? '')) ?: null,
            'challan_date' => $data['challan_date'],
            'bill_amount' => $data['bill_amount'],
            'remarks' => trim((string) ($data['remarks'] ?? '')) ?: null,
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Bill added to the tracker.');
    }

    /** Only a bill added by hand can be removed; one made from Receiving follows its receiving. */
    public function destroy(GsBillTracking $bill)
    {
        abort_unless($bill->source === GsBillTracking::SOURCE_MANUAL, 422, 'A bill made from Receiving cannot be deleted here.');

        $bill->delete();

        return back()->with('success', 'Bill removed from the tracker.');
    }

    /** The days after which an open bill turns amber, and red (and is reminded). */
    public function settings(Request $request)
    {
        $data = $request->validate([
            'warn_days' => ['required', 'integer', 'min:1', 'max:365'],
            'late_days' => ['required', 'integer', 'min:1', 'max:365', 'gte:warn_days'],
        ], ['late_days.gte' => 'The red-alert days cannot be fewer than the amber days.']);

        AppSetting::put(BillTracker::WARN_KEY, $data['warn_days']);
        AppSetting::put(BillTracker::LATE_KEY, $data['late_days']);

        return back()->with('success', 'Alert days saved.');
    }

    /** @return array{month: string, supplier: string, stage: string, status: string, delay: string, q: string} */
    private function filters(Request $request): array
    {
        $v = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'supplier' => ['nullable', 'integer'],
            'stage' => ['nullable', 'in:'.implode(',', array_keys(GsBillTracking::STAGES))],
            'status' => ['nullable', 'in:open,closed,all'],
            'delay' => ['nullable', 'in:warn,late'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        return [
            'month' => $v['month'] ?? '',
            'supplier' => (string) ($v['supplier'] ?? ''),
            'stage' => $v['stage'] ?? '',
            'status' => $v['status'] ?? 'open',
            'delay' => $v['delay'] ?? '',
            'q' => trim((string) ($v['q'] ?? '')),
        ];
    }

    /** The newest date a bill has: its last stage date, else its challan date. */
    private function lastDateSql(): string
    {
        return 'COALESCE(account_submission_date, audit_release_date, audit_submission_date, bill_release_date, bill_check_date, bill_process_date, store_to_scm_date, challan_date)';
    }

    private function query(array $f): Builder
    {
        $columns = array_keys(GsBillTracking::STAGES);

        return GsBillTracking::query()
            ->with('supplier:id,name')
            ->when($f['status'] === 'open', fn ($q) => $q->whereNull('cheque_received_date'))
            ->when($f['status'] === 'closed', fn ($q) => $q->whereNotNull('cheque_received_date'))
            ->when($f['month'] !== '', function ($q) use ($f) {
                $start = Carbon::createFromFormat('Y-m-d', $f['month'].'-01')->startOfMonth();
                $q->whereBetween('challan_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()]);
            })
            ->when($f['supplier'] !== '', fn ($q) => $q->where('general_stock_supplier_id', (int) $f['supplier']))
            // Waiting at a step: the one before it is done and it is not.
            ->when($f['stage'] !== '', function ($q) use ($f, $columns) {
                $i = array_search($f['stage'], $columns, true);
                $q->whereNull($f['stage']);
                if ($i > 0) {
                    $q->whereNotNull($columns[$i - 1]);
                }
            })
            ->when($f['delay'] !== '', function ($q) use ($f) {
                $days = $f['delay'] === 'late' ? BillTracker::lateDays() : BillTracker::warnDays();
                $q->whereNull('cheque_received_date')
                    ->whereRaw($this->lastDateSql().' <= ?', [Carbon::today()->subDays($days)->toDateString()]);
            })
            ->when($f['q'] !== '', function ($q) use ($f) {
                $like = '%'.$f['q'].'%';
                $q->where(fn ($w) => $w->whereLike('challan_no', $like)->orWhereLike('supplier_name', $like)
                    ->orWhereLike('grn_nos', $like)->orWhereLike('po_nos', $like)->orWhereLike('remarks', $like));
            })
            ->orderBy('challan_date', $f['status'] === 'open' ? 'asc' : 'desc')
            ->orderBy('id');
    }

    /**
     * The numbers above the table, over every bill (not the filter): how many
     * are open and for how much, how many are amber / red, how many wait at
     * each step, and the average days each step has taken on completed bills.
     *
     * @return array<string, mixed>
     */
    private function summary(): array
    {
        $open = GsBillTracking::open()->get();
        $warn = BillTracker::warnDays();
        $late = BillTracker::lateDays();
        $waiting = $open->map(fn (GsBillTracking $b) => $b->waitingDays());

        $perStage = [];
        foreach (GsBillTracking::STAGES as $column => $label) {
            $at = $open->filter(fn (GsBillTracking $b) => $b->currentStage() === $column);
            $perStage[$column] = ['label' => $label, 'count' => $at->count(), 'amount' => $at->sum(fn ($b) => $b->amount())];
        }

        $closed = GsBillTracking::query()->whereNotNull('cheque_received_date')
            ->where('cheque_received_date', '>=', Carbon::today()->subMonths(12)->toDateString())->get();
        $avg = [];
        foreach (GsBillTracking::STAGES as $column => $label) {
            $days = $closed->map(fn (GsBillTracking $b) => $b->daysAt($column))->filter(fn ($d) => $d !== null);
            $avg[$column] = $days->isEmpty() ? null : round($days->avg(), 1);
        }

        return [
            'open' => $open->count(),
            'open_amount' => $open->sum(fn ($b) => $b->amount()),
            'warn' => $waiting->filter(fn ($d) => $d >= $warn && $d < $late)->count(),
            'late' => $waiting->filter(fn ($d) => $d >= $late)->count(),
            'per_stage' => $perStage,
            'avg_total' => $closed->isEmpty() ? null : round($closed->avg(fn ($b) => $b->daysGiven()), 1),
            'avg_steps' => $avg,
            'closed_count' => $closed->count(),
        ];
    }
}
