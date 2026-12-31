<?php

namespace App\Services;

use App\Models\GsComparativeStatement;
use App\Models\GsCsItem;
use App\Models\GsPurchaseOrder;
use App\Models\GsPurchaseOrderAmendment;
use App\Models\GsPurchaseOrderItem;
use App\Models\PurchaseRequisition;
use App\Models\PurchaseRequisitionItem;
use App\Models\StockPurchase;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Requisition to PO Report: for every requisition, how much was requested, approved to buy,
 * approved on a Comparative Statement, put on a PO and received, and what is still pending.
 * Read-only, and quantities only: it is the Store's report, and prices are not Store's to see. The
 * purchasing desk follows the same lines, with money, on the Requisition Tracker.
 *
 * The requisitions are the ones purchasing buys from (PurchaseQueueService): Final sheets and
 * Individual ones. A department's monthly sheet is counted through the Final sheet it was merged into.
 *
 * RULES, per requisition line
 *  - To buy   = To Be Procured, once the requisition is approved.
 *  - Ordered  = qty on every PO that is not cancelled (a draft PO holds its items).
 *  - PO pending    = To buy - Ordered, so an item left out of a PO, or put on it in part, stays pending.
 *  - Goods pending = Ordered - Received.
 */
class PurchaseProgress
{
    /** Quantities are kept to 4 decimals; anything smaller is rounding. */
    private const TINY = 0.00005;

    /** line stage => [label, badge tone] */
    public const STAGES = [
        'approval' => ['In Approval', 'secondary'],
        'none' => ['No Purchase Needed', 'light'],
        'queue' => ['To Purchase', 'danger'],
        'cs' => ['CS in Progress', 'warning'],
        'cs_approved' => ['CS Approved, No PO', 'danger'],
        'part_po' => ['Part Ordered', 'warning'],
        'po' => ['PO in Approval', 'info'],
        'issued' => ['Waiting for Goods', 'primary'],
        'part_received' => ['Part Received', 'info'],
        'received' => ['Received', 'success'],
    ];

    /** The Show filter. */
    public const SHOW = [
        'pending_po' => 'PO pending',
        'pending_goods' => 'Goods pending',
        'cs_approved' => 'CS approved',
        'po_made' => 'PO made',
        'received' => 'Received',
        'approval' => 'Requisition in approval',
    ];

    /** The Store, Admin and Management. The purchasing desk has the Requisition Tracker. */
    public static function canOpen(?User $user): bool
    {
        return $user !== null
            && (PurchaseRequisition::worksStoreDesk($user) || $user->can('store.receiving.view'));
    }

    /**
     * @param  array{month?: ?string, requisition?: ?int}  $scope
     * @return Collection<int, array<string, mixed>> one row per requisition line, newest requisition first
     */
    public function lines(array $scope = []): Collection
    {
        $requisitions = PurchaseRequisition::query()->countedInTotals()
            ->where(fn ($q) => $q->where('level', PurchaseRequisition::LEVEL_FINAL)
                ->orWhere('requisition_type', PurchaseRequisition::TYPE_INDIVIDUAL))
            ->whereNull('merged_into_id')
            ->when($scope['month'] ?? null, fn ($q, $month) => $q->forMonth($month))
            ->when($scope['requisition'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->with(['indentPerson:id,name', 'items' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'), 'items.stockItem:id,name,uom,category', 'items.itemCategory'])
            ->orderByDesc('requisition_date')->orderByDesc('id')
            ->get();

        $ids = $requisitions->flatMap(fn ($r) => $r->items->pluck('id'));

        if ($ids->isEmpty()) {
            return collect();
        }

        // In chunks: one IN list of every line ever raised would pass the database's parameter limit.
        $csLines = $ids->chunk(1000)->flatMap(fn ($some) => GsCsItem::query()->whereIn('purchase_requisition_item_id', $some)
            ->whereHas('statement', fn ($q) => $q->where('status', '<>', GsComparativeStatement::STATUS_CANCELLED))
            ->with('statement:id,cs_no,status')->get())->groupBy('purchase_requisition_item_id');
        $poLines = $ids->chunk(1000)->flatMap(fn ($some) => GsPurchaseOrderItem::query()->whereIn('purchase_requisition_item_id', $some)
            ->whereHas('order', fn ($q) => $q->where('status', '<>', GsPurchaseOrder::STATUS_CANCELLED))
            ->with('order:id,po_no,status,supplier_name')->get());
        $receipts = $poLines->pluck('id')->chunk(1000)->flatMap(fn ($some) => StockPurchase::query()
            ->whereIn('gs_purchase_order_item_id', $some)->get(['id', 'gs_purchase_order_item_id', 'qty', 'rv_no', 'challan_no']))
            ->groupBy('gs_purchase_order_item_id');
        $poByItem = $poLines->groupBy('purchase_requisition_item_id');

        return $requisitions->flatMap(fn (PurchaseRequisition $r) => $r->items->map(
            fn (PurchaseRequisitionItem $i) => $this->line($r, $i, $csLines->get($i->id, collect()), $poByItem->get($i->id, collect()), $receipts)
        ))->values();
    }

    /** @return array<string, mixed> */
    private function line(PurchaseRequisition $r, PurchaseRequisitionItem $i, Collection $cs, Collection $po, Collection $receipts): array
    {
        $approved = in_array($r->status, [PurchaseRequisition::STATUS_APPROVED, PurchaseRequisition::STATUS_PURCHASE_ACTION_TAKEN], true);
        $sum = fn (Collection $rows) => (float) $rows->sum(fn ($row) => (float) $row->qty);
        $got = $po->flatMap(fn ($l) => $receipts->get($l->id, collect()));

        $toBuy = $approved ? (float) $i->to_be_procured_qty : 0.0;
        $csApproved = $sum($cs->filter(fn ($c) => $c->statement->status === GsComparativeStatement::STATUS_APPROVED));
        $ordered = $sum($po);
        $received = $sum($got);
        // Per PO line, so goods over-received on one PO do not hide what another still owes.
        $pendingGoods = (float) $po->sum(fn ($l) => max(0.0, (float) $l->qty - $sum($receipts->get($l->id, collect()))));
        $pendingPo = max(0.0, $toBuy - $ordered);
        $pendingPo = $pendingPo > self::TINY ? $pendingPo : 0.0;
        $pendingGoods = $pendingGoods > self::TINY ? $pendingGoods : 0.0;

        return [
            'id' => $i->id,
            'requisition' => $r,
            'approved' => $approved,
            'item' => $i->displayName(),
            'spec' => $i->specification,
            'uom' => $i->uom_snapshot ?: $i->stockItem?->uom,
            'category' => PurchaseQueueService::categoryOf($i),
            'department' => trim((string) $i->user_dept) ?: $r->departmentLabel(),
            'requested' => (float) $i->qty_requested,
            'to_buy' => $toBuy,
            'cs_approved' => $csApproved,
            'ordered' => $ordered,
            'received' => $received,
            'pending_po' => $pendingPo,
            'pending_goods' => $pendingGoods,
            'cs' => $cs->map(fn ($c) => ['id' => $c->statement->id, 'no' => $c->statement->cs_no, 'status' => $c->statement->statusLabel()])->unique('id')->values(),
            'po' => $po->map(fn ($l) => ['id' => $l->order->id, 'no' => $l->order->po_no, 'status' => $l->order->status, 'label' => $l->order->statusLabel(), 'supplier' => $l->order->supplier_name, 'qty' => (float) $l->qty])->values(),
            'grn' => $got->map(fn ($g) => $g->rv_no ?: $g->challan_no)->filter()->unique()->sort(SORT_NATURAL)->implode(', '),
            'stage' => match (true) {
                ! $approved => 'approval',
                $pendingPo > 0 && $ordered > 0 => 'part_po',
                $pendingPo > 0 && $csApproved > 0 => 'cs_approved',
                $pendingPo > 0 && $cs->isNotEmpty() => 'cs',
                $pendingPo > 0 => 'queue',
                $ordered <= 0 => 'none',
                $pendingGoods <= 0 => 'received',
                $received > 0 => 'part_received',
                $po->contains(fn ($l) => $l->order->isPending()) => 'po',
                default => 'issued',
            },
        ];
    }

    /** Whether a line answers one choice of the Show filter. */
    public function shows(array $line, ?string $show): bool
    {
        return match ($show) {
            'pending_po' => $line['pending_po'] > 0,
            'pending_goods' => $line['pending_goods'] > 0,
            'cs_approved' => $line['cs_approved'] > 0,
            'po_made' => $line['ordered'] > 0,
            'received' => $line['stage'] === 'received',
            'approval' => $line['stage'] === 'approval',
            default => true,
        };
    }

    /** Several words separated by a comma find any of them. */
    public function search(Collection $lines, ?string $q): Collection
    {
        $terms = collect(explode(',', mb_strtolower((string) $q)))->map(fn ($t) => trim($t))->filter();

        return $terms->isEmpty() ? $lines : $lines->filter(function (array $l) use ($terms) {
            $hay = mb_strtolower(implode(' ', [$l['requisition']->requisition_no, $l['requisition']->indentPerson?->name, $l['item'], $l['spec'],
                $l['cs']->implode('no', ' '), $l['po']->implode('no', ' '), $l['po']->implode('supplier', ' '), $l['grn']]));

            return $terms->contains(fn ($t) => str_contains($hay, $t));
        })->values();
    }

    /**
     * Counts, in ITEMS: quantities are in different units (pieces, kg, sets) and do not add up.
     *
     * @return array<string, int>
     */
    public function counts(Collection $lines): array
    {
        $n = fn (string $show) => $lines->filter(fn ($l) => $this->shows($l, $show))->count();
        $sheets = $lines->unique(fn ($l) => $l['requisition']->id);

        return [
            'requisitions' => $sheets->count(),
            'requisitions_approved' => $sheets->where('approved', true)->count(),
            'items' => $lines->count(),
            'to_buy' => $lines->where('to_buy', '>', 0)->count(),
            'cs_approved' => $n('cs_approved'),
            'po_made' => $n('po_made'),
            'received' => $n('received'),
            'pending_po' => $n('pending_po'),
            'pending_goods' => $n('pending_goods'),
            'part_ordered' => $lines->where('stage', 'part_po')->count(),
            'cs' => $lines->flatMap(fn ($l) => $l['cs'])->where('status', 'Approved')->unique('id')->count(),
            'po' => $lines->flatMap(fn ($l) => $l['po'])->unique('id')->count(),
        ];
    }

    /** One row per requisition of these lines, in their order. */
    public function requisitions(Collection $lines): Collection
    {
        return $lines->groupBy(fn ($l) => $l['requisition']->id)->map(function (Collection $set) {
            $counts = $this->counts($set);

            return $counts + [
                'requisition' => $set->first()['requisition'],
                'departments' => $set->pluck('department')->filter()->unique()->values(),
                'cs_list' => $set->flatMap(fn ($l) => $l['cs'])->unique('id')->values(),
                'po_list' => $set->flatMap(fn ($l) => $l['po'])->unique('id')->values(),
                'status' => match (true) {
                    $counts['requisitions_approved'] === 0 => ['In Approval', 'secondary'],
                    $counts['pending_po'] > 0 => ['PO Pending', 'danger'],
                    $counts['pending_goods'] > 0 => ['Goods Pending', 'primary'],
                    $counts['po_made'] > 0 => ['Completed', 'success'],
                    default => ['No Purchase Needed', 'light'],
                },
            ];
        })->values();
    }

    /**
     * Everything that happened to one requisition, oldest first: its approvals, then every
     * statement, PO and receipt made for it, cancelled ones included.
     *
     * @return Collection<int, array{at: ?Carbon, step: string, what: string, no: ?string, by: ?string, note: ?string, tone: string}>
     */
    public function history(PurchaseRequisition $r): Collection
    {
        $events = collect();
        $add = function ($at, string $step, string $what, ?string $no, ?string $by, ?string $note = null, string $tone = 'secondary') use ($events) {
            if ($at) {
                $events->push(['at' => Carbon::parse($at), 'step' => $step, 'what' => $what, 'no' => $no, 'by' => $by, 'note' => $note, 'tone' => $tone]);
            }
        };

        $department = $r->isDepartmentLevel();
        // The relation is newest first; reversed so events of the same second keep their order.
        foreach ($r->actions()->with('user:id,name')->get()->reverse() as $a) {
            $label = $a->actionLabel($department);
            $add($a->created_at, 'Requisition', $label.($a->stageLabel() && ! str_contains($label, $a->stageLabel()) ? ' ('.$a->stageLabel().')' : ''), $r->requisition_no, $a->actorName(), $a->comment,
                str_contains($label, 'Return') || $label === 'Cancelled' ? 'danger' : ($label === 'Approved' ? 'success' : 'secondary'));
        }

        $itemIds = $r->items()->pluck('id');
        $items = fn (int $n) => $n.' '.($n === 1 ? 'item' : 'items');

        $csItems = GsCsItem::query()->whereIn('purchase_requisition_item_id', $itemIds)->get(['id', 'gs_comparative_statement_id'])->countBy('gs_comparative_statement_id');
        $statements = GsComparativeStatement::query()->whereIn('id', $csItems->keys())->orderBy('id')
            ->with(['creator:id,name', 'preparedBy:id,name', 'checkedBy:id,name', 'approvedBy:id,name', 'returnedBy:id,name'])->get();
        foreach ($statements as $cs) {
            $add($cs->created_at, 'CS', 'CS made', $cs->cs_no, $cs->creator?->name, $items($csItems[$cs->id]).' of this requisition');
            $add($cs->returned_at, 'CS', 'CS sent back', $cs->cs_no, $cs->returnedBy?->name, $cs->return_note, 'danger');
            $add($cs->prepared_at, 'CS', 'CS prepared', $cs->cs_no, $cs->preparedBy?->name);
            $add($cs->checked_at, 'CS', 'CS checked', $cs->cs_no, $cs->checkedBy?->name);
            $add($cs->approved_at, 'CS', 'CS approved', $cs->cs_no, $cs->approvedBy?->name, $cs->approver_note, 'success');
            if ($cs->status === GsComparativeStatement::STATUS_CANCELLED) {
                $add($cs->updated_at, 'CS', 'CS cancelled', $cs->cs_no, null, $cs->cancel_reason, 'danger');
            }
        }

        $poItems = GsPurchaseOrderItem::query()->whereIn('purchase_requisition_item_id', $itemIds)->get(['id', 'gs_purchase_order_id']);
        $perPo = $poItems->countBy('gs_purchase_order_id');
        $orders = GsPurchaseOrder::query()->whereIn('id', $perPo->keys())->orderBy('id')
            ->with(['creator:id,name', 'checkedBy:id,name', 'authorisedBy:id,name'])->get();
        foreach ($orders as $po) {
            $add($po->created_at, 'PO', 'PO made', $po->po_no, $po->creator?->name, $items($perPo[$po->id]).' of this requisition, '.$po->supplier_name);
            $add($po->checked_at, 'PO', 'PO checked', $po->po_no, $po->checkedBy?->name);
            $add($po->authorised_at, 'PO', 'PO authorised', $po->po_no, $po->authorisedBy?->name, null, 'success');
            if ($po->status === GsPurchaseOrder::STATUS_CANCELLED) {
                $add($po->updated_at, 'PO', 'PO cancelled', $po->po_no, null, $po->cancel_reason, 'danger');
            }
        }
        foreach (GsPurchaseOrderAmendment::query()->whereIn('gs_purchase_order_id', $perPo->keys())->orderBy('id')->get() as $change) {
            $add($change->created_at, 'PO', 'PO changed', $orders->firstWhere('id', $change->gs_purchase_order_id)?->po_no, $change->user_name, $change->reason, 'warning');
        }

        $receipts = StockPurchase::query()->whereIn('gs_purchase_order_item_id', $poItems->pluck('id'))->with('createdBy:id,name')->orderBy('id')->get();
        $poOfLine = $poItems->pluck('gs_purchase_order_id', 'id');
        foreach ($receipts->groupBy(fn ($g) => $poOfLine[$g->gs_purchase_order_item_id].'|'.$g->rv_no.'|'.$g->challan_no.'|'.$g->purchase_date) as $delivery) {
            $first = $delivery->first();
            $add($first->created_at, 'Receiving', 'Goods received', $first->rv_no ?: $first->challan_no, $first->createdBy?->name,
                $items($delivery->count()).' against '.$orders->firstWhere('id', $poOfLine[$first->gs_purchase_order_item_id])?->po_no, 'success');
        }

        return $events->sortBy(fn ($e) => $e['at']->getTimestamp())->values();
    }
}
