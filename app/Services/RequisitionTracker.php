<?php

namespace App\Services;

use App\Models\GsCsItem;
use App\Models\GsPurchaseOrderItem;
use App\Models\GsTrackerHold;
use App\Models\GsTrackerLine;
use App\Models\GsTrackerPayment;
use App\Models\PurchaseRequisition;
use App\Models\PurchaseRequisitionItem;
use App\Models\StockPurchase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The Requisition Tracker (Supply Chain General), the replacement of the manual
 * "requisition tracker" workbook: one row per requisition line.
 *
 * A line raised in the system is read from the requisition, its Comparative Statement, its Internal PO
 * and Receiving, so nobody types it twice. Lines from before the system (gs_tracker_lines) are rows of
 * their own. Payments are typed by SCM (gs_tracker_payments), as many as a line needs.
 *
 * Row keys: "s<id>" for a system line, "l<id>" for an imported / typed one.
 */
class RequisitionTracker
{
    /** A spend above this is a "high value" line on the dashboard (Taka). */
    public const HIGH_VALUE = 50000;

    /** Department spellings seen in the old workbook, folded into one name at import. */
    private const DEPARTMENT_ALIASES = [
        'maintanance' => 'Maintenance',
        'maintainance' => 'Maintenance',
        'cutting' => 'Production - Cutting',
        'finishing' => 'Production - Finishing',
        'quilting' => 'Production - Quilting',
        'hrac' => 'HRAC',
    ];

    public static function department(?string $name): string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) $name));

        return self::DEPARTMENT_ALIASES[mb_strtolower($name)] ?? $name;
    }

    /** Cash / BEFTN / Cheque / Other, whatever way it was spelt. */
    public static function paymentType(?string $value): ?string
    {
        $v = mb_strtolower(trim((string) $value));

        return match (true) {
            $v === '' || $v === '-' => null,
            str_starts_with($v, 'cash') => 'Cash',
            in_array($v, ['beftn', 'bftn', 'eftn', 'bank', 'bank transfer'], true) => 'BEFTN',
            in_array($v, ['cheque', 'chaque', 'check', 'chq'], true) => 'Cheque',
            default => 'Other',
        };
    }

    /** @return Collection<int, array<string, mixed>> newest first */
    public function rows(): Collection
    {
        // Oldest payment first; one with no date goes last.
        $payments = GsTrackerPayment::query()->orderBy('id')->get()->sortBy(fn ($p) => ($p->paid_on?->toDateString() ?? '9999-12-31').'|'.str_pad((string) $p->id, 12, '0', STR_PAD_LEFT))->values();
        $byItem = $payments->whereNotNull('purchase_requisition_item_id')->groupBy('purchase_requisition_item_id');
        $byLine = $payments->whereNotNull('gs_tracker_line_id')->groupBy('gs_tracker_line_id');

        return $this->systemRows($byItem)
            ->merge($this->importedRows($byLine))
            ->sortByDesc(fn ($r) => ($r['date'] ?? '0000-00-00').'|'.str_pad((string) ($r['sort'] ?? 0), 12, '0', STR_PAD_LEFT))
            ->values();
    }

    /** @param Collection<int|string, Collection<int, GsTrackerPayment>> $byItem */
    private function systemRows(Collection $byItem): Collection
    {
        $items = PurchaseRequisitionItem::query()
            ->whereHas('requisition', fn ($q) => $q->whereNotIn('status', [PurchaseRequisition::STATUS_DRAFT, PurchaseRequisition::STATUS_CANCELLED]))
            ->with(['requisition.indentPerson', 'stockItem', 'itemCategory'])
            ->get();

        if ($items->isEmpty()) {
            return collect();
        }

        $ids = $items->pluck('id');
        $cs = GsCsItem::query()->whereIn('purchase_requisition_item_id', $ids)
            ->whereHas('statement', fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->with('statement:id,cs_no')->get()->groupBy('purchase_requisition_item_id');
        $poLines = GsPurchaseOrderItem::query()->whereIn('purchase_requisition_item_id', $ids)
            ->whereHas('order', fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->with('order:id,po_no,supplier_name')->get();
        $poByItem = $poLines->groupBy('purchase_requisition_item_id');
        $received = StockPurchase::query()->whereIn('gs_purchase_order_item_id', $poLines->pluck('id'))
            ->get(['gs_purchase_order_item_id', 'qty', 'unit_price', 'rv_no', 'challan_no', 'purchase_date', 'rcv_date'])
            ->groupBy('gs_purchase_order_item_id');
        $holds = GsTrackerHold::query()->get()->keyBy('purchase_requisition_item_id');
        $today = Carbon::today();

        return $items->map(function (PurchaseRequisitionItem $item) use ($cs, $poByItem, $received, $holds, $byItem, $today) {
            $req = $item->requisition;
            $po = $poByItem->get($item->id, collect());
            $recv = $po->flatMap(fn ($l) => $received->get($l->id, collect()));
            $poQty = (float) $po->sum(fn ($l) => (float) $l->qty);
            $recvQty = (float) $recv->sum(fn ($r) => (float) $r->qty);
            // Same rule as the Store's Requisition to PO Report: what is approved to buy less what live POs hold.
            $approved = in_array($req?->status, [PurchaseRequisition::STATUS_APPROVED, PurchaseRequisition::STATUS_PURCHASE_ACTION_TAKEN], true);
            $poPending = $approved ? round(max(0.0, (float) $item->to_be_procured_qty - $poQty), 4) : 0.0;
            $hold = $holds->get($item->id);
            $reqQty = (float) $item->qty_requested;
            $rate = $po->isNotEmpty() && $poQty > 0 ? (float) $po->sum(fn ($l) => (float) $l->amount) / $poQty : (float) $item->rate_appx;
            $lastRcv = $recv->map(fn ($r) => $r->rcv_date ?: $r->purchase_date)->filter()->max();

            $status = match (true) {
                $hold !== null => $hold->status,
                $poQty > 0 && $recvQty >= $poQty && $poPending <= 0 => 'Received',
                $recvQty > 0 => 'Partly Received',
                $po->isNotEmpty() && $poPending > 0 => 'Part Ordered',
                $po->isNotEmpty() => 'PO Issued',
                $cs->has($item->id) => 'In CS',
                default => 'Requested',
            };

            return $this->build('s'.$item->id, 'system', [
                'sort' => $item->id,
                'item_id' => $item->id,
                'date' => $req?->requisition_date?->toDateString(),
                'req_no' => $req?->requisition_no,
                'cs_no' => $cs->get($item->id, collect())->map(fn ($c) => $c->statement?->cs_no)->filter()->unique()->implode(', '),
                'po_no' => $po->map(fn ($l) => $l->order?->po_no)->filter()->unique()->implode(', '),
                'factory_ho' => null,
                'monthly_extra' => null,
                'requested_by' => $req?->indentPerson?->name,
                'item' => $item->displayName(),
                'unit' => $item->uom_snapshot ?: $item->stockItem?->uom,
                'spec' => $item->specification,
                'type' => $item->type ? ucfirst($item->type) : null,
                'department' => trim((string) $item->user_dept) ?: ($req ? $req->departmentLabel() : ''),
                'category' => $item->itemCategory?->name,
                'req_qty' => $reqQty,
                'unit_price' => $rate ?: null,
                'req_amount' => (float) $item->amount ?: round($reqQty * (float) $item->rate_appx, 2),
                'challan' => $recv->pluck('challan_no')->filter()->unique()->implode(', '),
                'grn' => $recv->pluck('rv_no')->filter()->unique()->sort(SORT_NATURAL)->implode(', '),
                'supplier' => $po->map(fn ($l) => $l->order?->supplier_name)->filter()->unique()->implode(', '),
                'po_qty' => $poQty ?: null,
                'po_pending' => $poPending ?: null,
                'recv_qty' => $recvQty ?: null,
                'completion' => $status === 'Received' && $lastRcv ? Carbon::parse($lastRcv)->toDateString() : null,
                'status' => $status,
                'hold_note' => $hold?->note,
            ], $byItem->get($item->id, collect()), $today);
        });
    }

    /** @param Collection<int|string, Collection<int, GsTrackerPayment>> $byLine */
    private function importedRows(Collection $byLine): Collection
    {
        $today = Carbon::today();

        return GsTrackerLine::query()->get()->map(function (GsTrackerLine $l) use ($byLine, $today) {
            $status = match ($l->rcv_status) {
                'Done' => 'Received',
                default => $l->rcv_status ?: 'Pending',
            };

            return $this->build('l'.$l->id, $l->source, [
                'sort' => $l->id,
                'line_id' => $l->id,
                'date' => $l->requisition_date?->toDateString(),
                'req_no' => $l->requisition_no,
                'cs_no' => $l->cs_no,
                'po_no' => $l->po_no,
                'factory_ho' => $l->factory_ho,
                'monthly_extra' => $l->monthly_extra,
                'requested_by' => $l->requested_by,
                'item' => $l->item_name,
                'unit' => $l->unit,
                'spec' => $l->specification,
                'type' => $l->item_type,
                'department' => $l->department,
                'category' => $l->category,
                'req_qty' => $l->req_qty,
                'unit_price' => $l->unit_price,
                'req_amount' => $l->required_amount ?? round((float) $l->req_qty * (float) $l->unit_price, 2),
                'challan' => $l->challan_no,
                'grn' => null,
                'supplier' => $l->supplier_name,
                'po_qty' => null,
                'po_pending' => null,
                'recv_qty' => $l->purchase_qty,
                'completion' => $l->completion_date?->toDateString(),
                'status' => $status,
                'hold_note' => null,
            ], $byLine->get($l->id, collect()), $today);
        });
    }

    /**
     * @param  array<string, mixed>  $r
     * @param  Collection<int, GsTrackerPayment>  $payments
     */
    private function build(string $key, string $source, array $r, Collection $payments, Carbon $today): array
    {
        $date = $r['date'] ? Carbon::parse($r['date']) : null;
        $done = $r['completion'] ? Carbon::parse($r['completion']) : null;
        $paid = (float) $payments->sum('amount');
        $adjusted = (float) $payments->sum(fn ($p) => (float) $p->adjusted_amount);
        $status = $r['status'];

        return $r + [
            'key' => $key,
            'source' => $source,
            'group' => match (true) {
                $status === 'Received' => 'Done',
                $status === 'Hold' => 'Hold',
                $status === 'Suspended' => 'Suspended',
                default => 'Pending',
            },
            'days_given' => $date && $done ? (int) $date->diffInDays($done) : null,
            'days_elapsed' => $date ? (int) $date->diffInDays($done ?? $today) : null,
            'paid' => $paid,
            'adjusted' => $adjusted,
            'last_paid_on' => $payments->pluck('paid_on')->filter()->max()?->toDateString(),
            'pay_types' => $payments->pluck('payment_type')->filter()->unique()->implode(', '),
            'payments' => $payments->values(),
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $f  q, month, department, category, supplier, status, pay, source
     */
    public function filter(Collection $rows, array $f): Collection
    {
        $terms = collect(explode(',', (string) ($f['q'] ?? '')))->map(fn ($t) => mb_strtolower(trim($t)))->filter()->values();

        return $rows->filter(function (array $r) use ($f, $terms) {
            if (filled($f['month'] ?? null) && ! str_starts_with((string) $r['date'], $f['month'])) {
                return false;
            }
            foreach (['department', 'category', 'supplier'] as $field) {
                if (filled($f[$field] ?? null) && mb_strtolower(trim((string) $r[$field])) !== mb_strtolower(trim($f[$field]))) {
                    return false;
                }
            }
            if (filled($f['status'] ?? null) && ! in_array($f['status'], [$r['status'], $r['group']], true)) {
                return false;
            }
            if (($f['pay'] ?? '') === 'unpaid' && $r['paid'] > 0) {
                return false;
            }
            if (($f['pay'] ?? '') === 'paid' && $r['paid'] <= 0) {
                return false;
            }
            if (filled($f['source'] ?? null) && ($f['source'] === 'system') !== ($r['source'] === 'system')) {
                return false;
            }
            if ($terms->isNotEmpty()) {
                $hay = mb_strtolower(implode(' ', [$r['req_no'], $r['cs_no'], $r['po_no'], $r['item'], $r['spec'], $r['supplier'], $r['challan'], $r['grn'], $r['requested_by'], $r['department'], $r['category']]));

                return $terms->contains(fn ($t) => str_contains($hay, $t));
            }

            return true;
        })->values();
    }

    /**
     * The dashboard figures of a set of rows.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    public function summary(Collection $rows): array
    {
        $payments = $rows->flatMap(fn ($r) => $r['payments']);
        $paid = (float) $payments->sum('amount');
        $required = (float) $rows->sum('req_amount');
        $group = fn (string $field) => $rows->groupBy(fn ($r) => trim((string) $r[$field]) ?: 'Not set');
        $spend = fn (Collection $set) => (float) $set->sum('paid');
        $breakdown = function (string $field) use ($group, $spend, $paid) {
            return $group($field)->map(fn ($set, $name) => [
                'name' => $name, 'lines' => $set->count(), 'required' => (float) $set->sum('req_amount'), 'paid' => $spend($set),
                'share' => $paid > 0 ? $spend($set) / $paid : 0,
            ])->sortByDesc('paid')->values();
        };

        $byType = $payments->groupBy(fn ($p) => $p->payment_type ?: 'Not set')
            ->map(fn ($set, $name) => ['name' => $name, 'paid' => (float) $set->sum('amount'), 'share' => $paid > 0 ? (float) $set->sum('amount') / $paid : 0])
            ->sortByDesc('paid')->values();

        $monthly = $rows->filter(fn ($r) => $r['date'])->groupBy(fn ($r) => substr($r['date'], 0, 7))
            ->map(fn ($set, $month) => ['month' => $month, 'lines' => $set->count(), 'required' => (float) $set->sum('req_amount'), 'paid' => $spend($set)])
            ->sortKeys()->values();

        $done = $rows->filter(fn ($r) => $r['days_given'] !== null);
        $high = $rows->filter(fn ($r) => max($r['paid'], $r['req_amount']) > self::HIGH_VALUE);
        $pending = $rows->where('group', 'Pending');

        return [
            'lines' => $rows->count(),
            'required' => $required,
            'paid' => $paid,
            'adjusted' => (float) $rows->sum('adjusted'),
            'variance' => $required > 0 ? ($paid - $required) / $required : null,
            'statuses' => collect(['Done', 'Pending', 'Hold', 'Suspended'])->mapWithKeys(fn ($g) => [$g => $rows->where('group', $g)->count()])->all(),
            'completion_rate' => $rows->count() ? $rows->where('group', 'Done')->count() / $rows->count() : 0,
            'avg_days' => $done->isNotEmpty() ? round($done->avg('days_given'), 1) : null,
            'categories' => $breakdown('category'),
            'departments' => $breakdown('department'),
            'suppliers' => $breakdown('supplier')->reject(fn ($s) => $s['name'] === 'Not set' || $s['paid'] <= 0)->take(10)->values(),
            'types' => $byType,
            'monthly' => $monthly,
            'high_count' => $high->count(),
            'high_value' => (float) $high->sum(fn ($r) => max($r['paid'], $r['req_amount'])),
            'pending_count' => $pending->count(),
            'pending_value' => (float) $pending->sum('req_amount'),
            'factory_ho' => $rows->groupBy(fn ($r) => $r['factory_ho'] ?: 'Not set')->map->count()->all(),
            'monthly_extra' => $rows->groupBy(fn ($r) => $r['monthly_extra'] ?: 'Not set')->map->count()->all(),
            'abc' => $this->abc($rows),
        ];
    }

    /**
     * ABC analysis of what was paid, per item: A is the items that make the first 70% of the spend,
     * B the next 20%, C the last 10%.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array{items: Collection<int, array<string, mixed>>, classes: array<string, array<string, float|int>>}
     */
    public function abc(Collection $rows): array
    {
        $items = $rows->filter(fn ($r) => $r['paid'] > 0)
            ->groupBy(fn ($r) => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $r['item']))))
            ->map(fn ($set) => ['item' => $set->first()['item'], 'lines' => $set->count(), 'paid' => (float) $set->sum('paid')])
            ->sortByDesc('paid')->values();

        $total = (float) $items->sum('paid');
        $running = 0.0;
        $items = $items->map(function ($row) use (&$running, $total) {
            $before = $total > 0 ? $running / $total : 0;
            $running += $row['paid'];
            $row['cumulative'] = $total > 0 ? $running / $total : 0;
            // The line that carries the total over a limit still belongs to the class it started in.
            $row['class'] = $before < 0.7 ? 'A' : ($before < 0.9 ? 'B' : 'C');

            return $row;
        });

        $classes = [];
        foreach (['A', 'B', 'C'] as $c) {
            $set = $items->where('class', $c);
            $classes[$c] = ['items' => $set->count(), 'paid' => (float) $set->sum('paid'), 'share' => $total > 0 ? (float) $set->sum('paid') / $total : 0];
        }

        return ['items' => $items, 'classes' => $classes];
    }
}
