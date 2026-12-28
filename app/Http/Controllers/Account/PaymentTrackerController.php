<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\PaymentRequest;
use App\Models\SalesContract;
use App\Services\B2bDashboard;
use App\Services\PaymentTracker;
use App\Support\Concerns\ScopesToAssignedBuyers;
use App\Support\TableXlsx;
use Illuminate\Http\Request;

/**
 * Accounts' payment tracker (the manual "Payment Summary Tracker" workbook, built from the PRAs
 * and the Workspace) and the back-to-back limit dashboard that sums it up per SC/LC.
 * Viewing: Accounts, Admin, Management. Typing the payment details: Accounts and Admin.
 */
class PaymentTrackerController extends Controller
{
    use ScopesToAssignedBuyers;

    public function __construct(private PaymentTracker $tracker, private B2bDashboard $b2b)
    {
    }

    private function scope(): callable
    {
        return fn ($query) => $this->applyBuyerScopeToPaymentRequests($query);
    }

    public function tracker(Request $request)
    {
        $filters = $request->only(['q', 'buyer', 'season', 'sc', 'state']);
        $all = $this->tracker->rows($this->scope());
        $rows = $this->tracker->filter($all, $filters)->values();

        return view('account.tracker', [
            'rows' => $rows,
            'filters' => $filters,
            'buyers' => $all->pluck('buyer')->filter()->unique()->sort()->values(),
            'seasons' => $all->pluck('season')->filter()->unique()->sort()->values(),
            'scNos' => $all->pluck('sc_no')->filter()->unique()->sort()->values(),
            'types' => PaymentTracker::PAYMENT_TYPES,
            'canEdit' => $request->user()->hasAnyRole(['account', 'admin']),
            'totals' => [
                'lines' => $rows->count(),
                'value' => (float) $rows->sum('pi_value'),
                'done' => (float) $rows->where('done', true)->sum('pi_value'),
                'pending' => (float) $rows->where('done', false)->sum('pi_value'),
            ],
        ]);
    }

    public function trackerExport(Request $request)
    {
        $rows = $this->tracker->filter($this->tracker->rows($this->scope()), $request->only(['q', 'buyer', 'season', 'sc', 'state']))->values();

        $headings = ['SL NO', 'PI Summary Serial No', 'Buyer', 'Season', 'Supplier Name', 'Style', 'PO Number', 'PI No.', 'Item', 'Qty', 'PI Value',
            'Delivery Term', 'Payment Terms', 'SC/LC NO.', 'Payment Type', 'LC Open Date', 'Payment Ref No.', 'Submitted to AC',
            'Payment Summary Approved Date', 'LC Opening Commission', 'Swift Charge', 'Stamp Duty', 'Acceptance Commission', 'Total Cost', 'Remarks', 'Payment Status'];

        $body = $rows->map(function (array $r) {
            $a = $r['account'];
            $charges = [(float) ($a['lc_commission'] ?? 0), (float) ($a['swift_charge'] ?? 0), (float) ($a['stamp_duty'] ?? 0), (float) ($a['acceptance_commission'] ?? 0)];

            return [$r['sl'], $r['pra_no'], $r['buyer'], $r['season'], $r['supplier'], $r['style'], $r['po_no'], $r['pi_no'], $r['item'], $r['qty'], $r['pi_value'],
                $r['delivery_term'], $r['payment_term'], $r['sc_no'], $a['payment_type'] ?? '', $a['lc_open_date'] ?? '', $r['payment_ref'], $r['submitted'],
                $r['approved'], $charges[0] ?: null, $charges[1] ?: null, $charges[2] ?: null, $charges[3] ?: null, array_sum($charges) ?: null, $a['remarks'] ?? '', $r['status']];
        })->all();

        return TableXlsx::download('Payment-Summary-Tracker.xlsx', 'Payment Summary Tracker', $headings, $body,
            [9 => '#,##0.####', 10 => '#,##0.00', 19 => '#,##0.00', 20 => '#,##0.00', 21 => '#,##0.00', 22 => '#,##0.00', 23 => '#,##0.00']);
    }

    /** Save the hand-typed payment details, per PRA, from the tracker table. */
    public function saveDetails(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['account', 'admin']), 403);

        $request->validate([
            'details' => ['required', 'array', 'max:2000'],
            'details.*.payment_type' => ['nullable', 'string', 'in:'.implode(',', PaymentTracker::PAYMENT_TYPES)],
            'details.*.lc_open_date' => ['nullable', 'date'],
            'details.*.lc_commission' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'details.*.swift_charge' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'details.*.stamp_duty' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'details.*.acceptance_commission' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'details.*.remarks' => ['nullable', 'string', 'max:500'],
        ]);

        $ids = collect(array_keys((array) $request->input('details')))->map(fn ($id) => (int) $id);
        $pras = PaymentRequest::query()->whereIn('id', $ids)->tap($this->scope())->get()->keyBy('id');

        $saved = 0;
        foreach ((array) $request->input('details') as $praId => $fields) {
            $pra = $pras->get((int) $praId);
            if (! $pra) {
                continue;
            }

            $clean = [];
            foreach (PaymentTracker::DETAIL_FIELDS as $field) {
                $value = $fields[$field] ?? null;
                if ($value !== null && trim((string) $value) !== '') {
                    $clean[$field] = trim((string) $value);
                }
            }

            $data = (array) $pra->data;
            if (($data['account'] ?? []) == $clean) {
                continue;
            }
            if ($clean === []) {
                unset($data['account']);
            } else {
                $data['account'] = $clean;
            }
            $pra->forceFill(['data' => $data])->save();
            $saved++;
        }

        return back()->with('success', $saved > 0 ? "Payment details saved for {$saved} payment request(s)." : 'No change to save.');
    }

    public function b2b(Request $request)
    {
        $status = in_array($request->query('status'), ['running', 'closed'], true) ? $request->query('status') : '';
        $contracts = SalesContract::query()
            ->tap(fn ($q) => $this->applyBuyerScopeToNames($q))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->orderBy('lc_date')->orderBy('id')->get();

        $result = $this->b2b->build($contracts, $this->tracker->rows($this->scope()));

        return view('account.b2b', $result + ['status' => $status, 'canEdit' => $request->user()->hasAnyRole(['account', 'admin'])]);
    }

    public function b2bExport(Request $request)
    {
        $status = in_array($request->query('status'), ['running', 'closed'], true) ? $request->query('status') : '';
        $contracts = SalesContract::query()->tap(fn ($q) => $this->applyBuyerScopeToNames($q))->when($status !== '', fn ($q) => $q->where('status', $status))->orderBy('lc_date')->orderBy('id')->get();
        $result = $this->b2b->build($contracts, $this->tracker->rows($this->scope()));

        $body = collect($result['lines'])->values()->map(fn ($l, $i) => [$i + 1, $l['sc_no'], $l['lc_date'], $l['last_shipment_date'], $l['amount'], $l['importer'], $l['buyer'], $l['season'],
            $l['btb_percent'] / 100, $l['eligible'], $l['approved'], $l['pending'], $l['done'], $l['opened_pct'], $l['remaining'], $l['remain_pct'], $l['status'],
            $l['approved_pct'], $l['lien_bank'], $l['season_status'], $l['shipped_qty'], $l['shipped_value']])->all();
        $t = $result['totals'];

        return TableXlsx::download('Back-to-Back-Limit-Utilization.xlsx', 'Back-to-Back Limit Utilization',
            ['SL', 'Export LC/SC Number', 'LC Date', 'Last Shipment Date', 'SC/LC Amount', 'Importer', 'Buyer', 'Season', 'BTB %', 'Eligible B2B', 'Approved for Payment',
                'LC/TT Pending', 'LC/TT Done', 'Opened %', 'Remaining', 'Remain %', 'Status', 'Total B2B Approved %', 'Lien Bank', 'Season Status', 'Total Shipped Qty', 'Total Shipped Value'],
            $body,
            [4 => '#,##0.00', 8 => '0%', 9 => '#,##0.00', 10 => '#,##0.00', 11 => '#,##0.00', 12 => '#,##0.00', 13 => '0.0%', 14 => '#,##0.00', 15 => '0.0%', 17 => '0.0%', 20 => '#,##0', 21 => '#,##0.00'],
            ['TOTAL', '', '', '', $t['amount'], '', '', '', '', $t['eligible'], $t['approved'], $t['pending'], $t['done'], $t['opened_pct'], $t['remaining'], $t['remain_pct'], '', '', '', '', $t['shipped_qty'], $t['shipped_value']]);
    }
}
