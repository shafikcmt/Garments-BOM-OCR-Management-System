<?php

namespace App\Services;

use App\Models\GsComparativeStatement;
use App\Models\GsCsItem;
use App\Models\GsPurchaseOrder;
use App\Models\GsPurchaseOrderItem;
use App\Models\PurchaseRequisition;
use App\Models\PurchaseRequisitionItem;
use App\Models\StockPurchase;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * General Stock purchasing: makes the Internal PO (the "booking" with an
 * internal PO number) from an APPROVED Comparative Statement, and follows it to
 * the Store's receiving.
 *
 *   one approved CS --> one PO per chosen supplier --> Draft
 *   Draft --(Checked By)--> Checked --(Authorised Signatory)--> Issued --(Store receives)--> Partly Received --> Received
 *
 * Two approval points after the maker: Checked By, then Authorised Signatory.
 * Three different people: whoever made the PO cannot check or authorise it, and
 * whoever checked it cannot authorise it.
 *
 * Rate and quantity are copied from the approved CS and locked: a PO cannot
 * quietly differ from what was approved. Only the header and each line's
 * due-on / remark are edited, and only while the PO is a Draft.
 */
class PurchaseOrderService
{
    public function __construct(private readonly GsDocumentNumberGenerator $numbers)
    {
    }

    /** Order from whoever quoted the lowest price on each line (the default)... */
    public const BASIS_LOWEST = 'lowest';

    /** ...or from the supplier the committee chose on the Comparative Statement. */
    public const BASIS_CHOSEN = 'chosen';

    public static function cleanBasis(?string $basis): string
    {
        return $basis === self::BASIS_LOWEST ? self::BASIS_LOWEST : self::BASIS_CHOSEN;
    }

    /**
     * The quote a line is ordered on, or null when nobody gave a usable price.
     *
     * A price that is blank or 0 means "did not quote", so that supplier is IGNORED for
     * the line: it can neither win it nor get a purchase order for it. On the lowest-price
     * basis the cheapest real quote wins (the chosen supplier on a tie); on the chosen
     * basis it is the committee's supplier, and only if that supplier really quoted.
     */
    public function orderingQuote(GsCsItem $item, string $basis = self::BASIS_LOWEST): ?\App\Models\GsCsQuote
    {
        $real = $item->quotes->filter(fn ($q) => $q->unit_price !== null && (float) $q->unit_price > 0);

        if ($real->isEmpty()) {
            return null;
        }

        if ($basis === self::BASIS_CHOSEN) {
            return $real->firstWhere('gs_cs_supplier_id', (int) $item->selected_supplier_id);
        }

        $lowest = $real->min(fn ($q) => (float) $q->unit_price);
        $ties = $real->filter(fn ($q) => (float) $q->unit_price === (float) $lowest);

        return $ties->firstWhere('gs_cs_supplier_id', (int) $item->selected_supplier_id)
            ?? $ties->sortBy('gs_cs_supplier_id')->first();
    }

    /**
     * Quantity of each line already on a live (not cancelled) PO.
     *
     * @return array<int, float> gs_cs_items.id => qty
     */
    private function orderedQty(GsComparativeStatement $cs): array
    {
        return GsPurchaseOrderItem::query()
            ->whereIn('gs_cs_item_id', $cs->items->pluck('id'))
            ->whereHas('order', fn ($q) => $q->where('status', '<>', GsPurchaseOrder::STATUS_CANCELLED))
            ->get(['gs_cs_item_id', 'qty'])
            ->groupBy('gs_cs_item_id')
            ->map(fn (Collection $rows) => (float) $rows->sum(fn ($r) => (float) $r->qty))
            ->all();
    }

    /** What is left to order of a line: its approved quantity less what live POs already take. */
    private static function remaining(GsCsItem $item, array $ordered): float
    {
        return max(0.0, round((float) $item->qty - ($ordered[$item->id] ?? 0.0), 4));
    }

    /**
     * How far the ordering of a statement has come, and which PO each line is on.
     *
     * @return array{total: int, done: int, lines: Collection<int, array{item: GsCsItem, ordered: float, left: float, orders: Collection}>}
     *         `lines` holds only the lines on at least one live PO, keyed by gs_cs_items.id
     */
    public function progress(GsComparativeStatement $cs): array
    {
        $cs->loadMissing('items');
        $ordered = $this->orderedQty($cs);

        $orders = GsPurchaseOrderItem::query()
            ->with('order:id,po_no,status')
            ->whereIn('gs_cs_item_id', $cs->items->pluck('id'))
            ->whereHas('order', fn ($q) => $q->where('status', '<>', GsPurchaseOrder::STATUS_CANCELLED))
            ->orderBy('id')
            ->get()
            ->groupBy('gs_cs_item_id');

        return [
            'total' => $cs->items->count(),
            'done' => $cs->items->filter(fn (GsCsItem $i) => self::remaining($i, $ordered) <= 0)->count(),
            'lines' => $cs->items->filter(fn (GsCsItem $i) => $orders->has($i->id))->mapWithKeys(fn (GsCsItem $i) => [$i->id => [
                'item' => $i,
                'ordered' => $ordered[$i->id],
                'left' => self::remaining($i, $ordered),
                'orders' => $orders[$i->id]->map->order->unique('id')->values(),
            ]]),
        ];
    }

    /**
     * A fingerprint of what the given lines still have to order. The preview carries it to
     * Generate, so a second press (or somebody else's PO made meanwhile) is refused instead of
     * ordering the balance of a part-ordered line by accident.
     *
     * @param  iterable<int>  $itemIds
     */
    public function stamp(GsComparativeStatement $cs, iterable $itemIds): string
    {
        $cs->loadMissing('items');
        $ordered = $this->orderedQty($cs);
        $ids = collect($itemIds)->map(fn ($id) => (int) $id)->all();

        return sha1($cs->items->whereIn('id', $ids)->sortBy('id')
            ->map(fn (GsCsItem $i) => $i->id.':'.number_format(self::remaining($i, $ordered), 4, '.', ''))->implode('|'));
    }

    /**
     * The items still to order, grouped by the supplier each is ordered from: the lines with a
     * usable price and a quantity no live PO has taken yet. Each carries it as `remaining_qty`.
     *
     * @return Collection<int|string, Collection<int, GsCsItem>> supplier id => items
     */
    private function pendingGroups(GsComparativeStatement $cs, string $basis = self::BASIS_LOWEST): Collection
    {
        $cs->loadMissing(['items.quotes', 'suppliers']);

        $ordered = $this->orderedQty($cs);

        return $cs->items
            ->each(fn (GsCsItem $i) => $i->setAttribute('remaining_qty', self::remaining($i, $ordered)))
            ->reject(fn (GsCsItem $i) => $i->remaining_qty <= 0 || ! $this->orderingQuote($i, $basis))
            ->groupBy(fn (GsCsItem $i) => (int) $this->orderingQuote($i, $basis)->gs_cs_supplier_id);
    }

    /**
     * Active draft / checked POs of this statement that go to a supplier who is NOT the lowest
     * on some of their lines and was not the supplier chosen on the CS for that line. Each entry names the better supplier and how many lines it concerns.
     *
     * @return array<int, array{supplier: string, lines: int}> keyed by purchase order id
     */
    public function notLowestOrders(GsComparativeStatement $cs): array
    {
        $cs->loadMissing(['items.quotes', 'suppliers', 'purchaseOrders.items']);
        $itemsById = $cs->items->keyBy('id');
        $found = [];

        foreach ($cs->purchaseOrders->whereIn('status', [GsPurchaseOrder::STATUS_DRAFT, GsPurchaseOrder::STATUS_CHECKED]) as $po) {
            $better = collect();

            foreach ($po->items as $line) {
                $csItem = $itemsById->get($line->gs_cs_item_id);
                // A supplier the committee chose on purpose is not a mistake, even if dearer.
                if ($csItem && (int) $csItem->selected_supplier_id === (int) $po->gs_cs_supplier_id) {
                    continue;
                }

                $best = $csItem ? $this->orderingQuote($csItem, self::BASIS_LOWEST) : null;

                if ($best && (int) $best->gs_cs_supplier_id !== (int) $po->gs_cs_supplier_id
                    && (float) $best->unit_price < (float) $line->rate - 0.00005) {
                    $better->push((int) $best->gs_cs_supplier_id);
                }
            }

            if ($better->isNotEmpty()) {
                $topId = $better->countBy()->sortDesc()->keys()->first();
                $found[$po->id] = [
                    'supplier' => (string) ($cs->suppliers->firstWhere('id', $topId)?->name ?? 'another supplier'),
                    'lines' => $better->count(),
                ];
            }
        }

        return $found;
    }

    /** Lines still untaken that nobody priced, so no PO can be made for them. @return Collection<int, GsCsItem> */
    public function unpricedLines(GsComparativeStatement $cs, string $basis = self::BASIS_LOWEST): Collection
    {
        $cs->loadMissing(['items.quotes']);

        $ordered = $this->orderedQty($cs);

        return $cs->items->reject(fn (GsCsItem $i) => self::remaining($i, $ordered) <= 0 || $this->orderingQuote($i, $basis))->values();
    }

    /**
     * The lines still to order (priced, supplier chosen, some quantity not on a live PO), flat, for the
     * "quantity to order" step before the POs are made.
     *
     * @return Collection<int, GsCsItem>
     */
    public function pendingLines(GsComparativeStatement $cs, string $basis = self::BASIS_LOWEST): Collection
    {
        return $this->pendingGroups($cs, $basis)->flatten(1)
            ->each(function (GsCsItem $i) use ($basis) {
                $q = $this->orderingQuote($i, $basis);
                // Not saved: what the screen shows for this line under the chosen basis.
                $i->setAttribute('order_supplier_id', (int) $q->gs_cs_supplier_id);
                $i->setAttribute('order_rate', (float) $q->unit_price);
            })
            ->sortBy('sort_order')->values();
    }

    /**
     * What can be ordered from each chosen supplier of an approved statement:
     * the lines and the amount still to order, and the POs already made.
     *
     * @return Collection<int, array{supplier: \App\Models\GsCsSupplier, items: int, amount: float, orders: list<string>}>
     */
    public function plan(GsComparativeStatement $cs, string $basis = self::BASIS_LOWEST): Collection
    {
        $cs->loadMissing(['items.quotes', 'suppliers', 'purchaseOrders']);
        $pending = $this->pendingGroups($cs, $basis);

        // Every supplier that has, or already had, a line on this basis.
        $supplierIds = $pending->keys()
            ->merge($cs->purchaseOrders->where('status', '<>', GsPurchaseOrder::STATUS_CANCELLED)->pluck('gs_cs_supplier_id'))
            ->filter()->unique()->values();

        return $supplierIds->map(function ($supplierId) use ($cs, $pending, $basis) {
            $items = $pending->get((int) $supplierId, collect());

            return [
                'supplier' => $cs->suppliers->firstWhere('id', (int) $supplierId),
                'items' => $items->count(),
                'amount' => round((float) $items->sum(fn (GsCsItem $i) => (float) $i->remaining_qty * (float) $this->orderingQuote($i, $basis)->unit_price), 2),
                'orders' => $cs->purchaseOrders->where('gs_cs_supplier_id', (int) $supplierId)->where('status', '<>', GsPurchaseOrder::STATUS_CANCELLED)->pluck('po_no')->values()->all(),
            ];
        })->filter(fn ($row) => $row['supplier'])->values();
    }

    /**
     * Make the draft POs: one per chosen supplier, or only the given supplier's.
     *
     * @param  int|null  $supplierId  a supplier of this statement (gs_cs_suppliers.id); null = every chosen supplier
     * @param  array<int|string, mixed>  $qtyOverrides  gs_cs_items.id => quantity to order
     * @param  bool  $onlyListed  order only the lines named in $qtyOverrides; the others stay on the statement
     * @param  string|null  $stamp  from stamp() at preview time; refused when those lines changed since
     * @return Collection<int, GsPurchaseOrder> the draft POs created
     */
    public function createFromStatement(GsComparativeStatement $cs, User $user, ?int $supplierId = null, array $qtyOverrides = [], string $basis = self::BASIS_LOWEST, bool $onlyListed = false, ?string $stamp = null): Collection
    {
        return DB::transaction(function () use ($cs, $user, $supplierId, $qtyOverrides, $basis, $onlyListed, $stamp) {
            // One at a time per statement, so two presses cannot both order the same quantity.
            GsComparativeStatement::query()->whereKey($cs->id)->lockForUpdate()->first();

            if ($stamp !== null && ! hash_equals($this->stamp($cs, array_keys($qtyOverrides)), $stamp)) {
                throw ValidationException::withMessages(['cs' => 'Some of these items were ordered after this preview was opened. Check what is left to order and select again.']);
            }

            $built = $this->buildOrders($cs, $user, $supplierId, $qtyOverrides, $basis, $onlyListed);

            return $built->map(function (GsPurchaseOrder $po) use ($user) {
                $lines = $po->items;

                $po->po_no = $poNo = $this->numbers->nextPo(now(), ['supplier' => $po->supplier_name, 'user' => $user->name]);
                // An old-style number (PO-26-27/T-080) carries its own reference, T-080. The
                // standard NOV-26-KTC-SS-009 has none: the maker types the supplier's reference.
                $po->reference_no = str_contains($poNo, '/') ? substr($poNo, strrpos($poNo, '/') + 1) : null;
                $po->save();
                $po->items()->saveMany($lines);

                return $po;
            });
        });
    }

    /**
     * The purchase orders createFromStatement() WOULD make, built in memory with the same
     * rules and NOTHING saved: no PO number is used up and no row is written. This is what
     * the preview screen shows, so what is previewed is exactly what is generated.
     *
     * @return Collection<int, GsPurchaseOrder> each with its lines loaded as the `items` relation
     */
    public function previewFromStatement(GsComparativeStatement $cs, User $user, ?int $supplierId = null, array $qtyOverrides = [], string $basis = self::BASIS_LOWEST, bool $onlyListed = false): Collection
    {
        return $this->buildOrders($cs, $user, $supplierId, $qtyOverrides, $basis, $onlyListed)->each(function (GsPurchaseOrder $po) {
            $po->po_no = 'To be assigned';
            $po->reference_no = null;
        });
    }

    /** @return Collection<int, GsPurchaseOrder> unsaved, in supplier order, each with unsaved `items` */
    private function buildOrders(GsComparativeStatement $cs, User $user, ?int $supplierId, array $qtyOverrides, string $basis, bool $onlyListed = false): Collection
    {
        if (! $cs->isApproved()) {
            throw ValidationException::withMessages(['cs' => 'A purchase order can only be made from an approved Comparative Statement.']);
        }

        $cs->load(['items.quotes', 'suppliers']);

        $groups = $this->pendingGroups($cs, $basis);
        if ($supplierId !== null) {
            if (! $cs->suppliers->contains('id', $supplierId)) {
                throw ValidationException::withMessages(['cs' => 'That supplier is not on this Comparative Statement.']);
            }
            $groups = $groups->filter(fn ($items, $key) => (int) $key === $supplierId);
        }

        if ($groups->isEmpty()) {
            throw ValidationException::withMessages(['cs' => $supplierId !== null
                ? 'Nothing is left to order from this supplier on this Comparative Statement.'
                : 'Every item of this Comparative Statement already has a purchase order.']);
        }

        // Quantity to order per line, chosen on the CS page before the POs are made. A line
        // left out keeps all it has left to order (or is not ordered at all with $onlyListed); 0 leaves that line out of this PO.
        $qtyOverrides = collect($qtyOverrides)
            ->mapWithKeys(fn ($qty, $id) => [(int) $id => is_numeric($qty) ? round((float) $qty, 4) : null])
            ->filter(fn ($qty) => $qty !== null);

        foreach ($qtyOverrides as $id => $qty) {
            if ($qty < 0) {
                throw ValidationException::withMessages(['cs' => 'A quantity to order cannot be negative.']);
            }
        }

        if ($onlyListed) {
            $groups = $groups->map(fn ($items) => $items->filter(fn (GsCsItem $i) => $qtyOverrides->has($i->id))->values())
                ->filter(fn ($items) => $items->isNotEmpty());

            if ($groups->isEmpty()) {
                throw ValidationException::withMessages(['cs' => 'Select at least one item that is still to order.']);
            }
        }

        // The balance of a part-ordered line cannot be exceeded: the rest is on another PO.
        foreach ($groups->flatten(1) as $item) {
            if ($item->remaining_qty < (float) $item->qty && ($qtyOverrides[$item->id] ?? 0) > $item->remaining_qty + 0.00005) {
                throw ValidationException::withMessages(['cs' => $item->item_name.': only '.rtrim(rtrim(number_format($item->remaining_qty, 4, '.', ''), '0'), '.').' is left to order.']);
            }
        }

        $groups = $groups
            ->map(fn ($items) => $items->filter(fn (GsCsItem $i) => (float) ($qtyOverrides[$i->id] ?? $i->remaining_qty) > 0)->values())
            ->filter(fn ($items) => $items->isNotEmpty());

        if ($groups->isEmpty()) {
            throw ValidationException::withMessages(['cs' => 'Every quantity to order is 0, so there is nothing to order.']);
        }

        // Config values, overridden by what Admin / a department head saved on the PO Setup screen.
        $defaults = \App\Support\PurchasingSettings::poDefaults() + (array) config('purchasing.po_defaults');

        // A wording marked as default on the PO edit screen wins over the PO format setting.
        foreach (['payment_terms' => 'payment', 'delivery_terms' => 'delivery', 'remarks' => 'remark', 'dispatched_through' => 'dispatch', 'destination' => 'destination'] as $field => $kind) {
            if (($preset = \App\Models\GsPoTermPreset::defaultBody($kind)) !== null) {
                $defaults[$field] = $preset;
            }
        }

        $orders = collect();

        foreach ($groups as $groupSupplierId => $items) {
            $supplier = $cs->suppliers->firstWhere('id', (int) $groupSupplierId);

            $po = new GsPurchaseOrder([
                'po_date' => now()->toDateString(),
                'status' => GsPurchaseOrder::STATUS_DRAFT,
                'gs_comparative_statement_id' => $cs->id,
                'gs_cs_supplier_id' => $supplier?->id,
                'general_stock_supplier_id' => $supplier?->general_stock_supplier_id,
                'supplier_name' => $supplier?->name ?? '—',
                'supplier_address' => $supplier?->address,
                'supplier_phone' => $supplier?->phone,
                'bin_number' => $defaults['bin_number'] ?? null,
                'invoice_to' => $defaults['invoice_to'] ?? null,
                'consignee' => $defaults['consignee'] ?? null,
                'dispatched_through' => $defaults['dispatched_through'] ?? null,
                'destination' => $defaults['destination'] ?? null,
                'payment_terms' => filled($supplier?->terms) ? $supplier->terms : ($defaults['payment_terms'] ?? null),
                'delivery_terms' => $defaults['delivery_terms'] ?? null,
                'remarks' => $defaults['remarks'] ?? null,
                'created_by' => $user->id,
            ]);

            $total = 0.0;
            $lines = collect();

            foreach ($items->values() as $i => $item) {
                /** @var GsCsItem $item */
                $rate = (float) $this->orderingQuote($item, $basis)->unit_price;
                $orderQty = (float) ($qtyOverrides[$item->id] ?? $item->remaining_qty);
                $amount = round($orderQty * $rate, 4);
                $total += $amount;

                $lines->push(new GsPurchaseOrderItem([
                    'gs_cs_item_id' => $item->id,
                    'purchase_requisition_item_id' => $item->purchase_requisition_item_id,
                    'stock_item_id' => $item->stock_item_id,
                    'item_name' => $item->item_name,
                    'uom' => $item->uom,
                    'qty' => $orderQty,
                    'rate' => $rate,
                    'amount' => $amount,
                    'due_on' => $defaults['due_on'] ?? null,
                    'remarks' => $item->remarks,
                    'sort_order' => $i,
                ]));
            }

            // A designated PO Checker who makes the PO has done the check by making it:
            // it goes straight to the Authorise step. Admin and everyone else still need a separate checker.
            if ($this->makerIsChecker($user)) {
                $po->status = GsPurchaseOrder::STATUS_CHECKED;
                $po->checked_by = $user->id;
                $po->checked_at = now();
            }

            $po->total_amount = round($total, 2);
            $po->setRelation('items', $lines);
            $orders->push($po);
        }

        return $orders;
    }

    /**
     * A purchase order made straight from To Purchase items, with no Comparative Statement
     * (a repeat buy from a known supplier, an urgent item). It follows the same road after
     * this: Draft, Check, Authorise, Receive. Its lines count as ordered on the To Purchase
     * list; cancelling or deleting the PO gives them back.
     *
     * @param  Collection<int, \App\Models\PurchaseRequisitionItem>  $lines  from PurchaseQueueService::lines()
     * @param  array<int|string, array{qty?: mixed, rate?: mixed}>  $inputs  by requisition line id
     */
    public function createDirect(User $user, \App\Models\GeneralStockSupplier $supplier, Collection $lines, array $inputs, array $header = []): GsPurchaseOrder
    {
        $defaults = \App\Support\PurchasingSettings::poDefaults() + (array) config('purchasing.po_defaults');
        foreach (['payment_terms' => 'payment', 'delivery_terms' => 'delivery', 'remarks' => 'remark', 'dispatched_through' => 'dispatch', 'destination' => 'destination'] as $field => $kind) {
            if (($preset = \App\Models\GsPoTermPreset::defaultBody($kind)) !== null) {
                $defaults[$field] = $preset;
            }
        }

        $rows = [];
        foreach ($lines->values() as $line) {
            $in = $inputs[$line->id] ?? [];
            $qty = is_numeric($in['qty'] ?? null) ? round((float) $in['qty'], 4) : (float) $line->outstanding_qty;
            $rate = is_numeric($in['rate'] ?? null) ? round((float) $in['rate'], 4) : 0.0;

            if ($qty <= 0) {
                continue;
            }
            if ($qty > (float) $line->outstanding_qty + 0.00005) {
                throw ValidationException::withMessages(['lines' => $line->displayName().': only '.rtrim(rtrim(number_format((float) $line->outstanding_qty, 4, '.', ''), '0'), '.').' is still left to buy.']);
            }
            if ($rate <= 0) {
                throw ValidationException::withMessages(['lines' => $line->displayName().': enter the rate.']);
            }
            $rows[] = [$line, $qty, $rate, filled($in['remarks'] ?? null) ? mb_substr(trim((string) $in['remarks']), 0, 500) : null];
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['lines' => 'Every quantity is 0, so there is nothing to order.']);
        }

        return DB::transaction(function () use ($user, $supplier, $rows, $defaults, $header) {
            $po = new GsPurchaseOrder([
                'po_date' => now()->toDateString(),
                'status' => GsPurchaseOrder::STATUS_DRAFT,
                'general_stock_supplier_id' => $supplier->id,
                'supplier_name' => $supplier->name,
                'supplier_address' => array_key_exists('supplier_address', $header) ? $header['supplier_address'] : $supplier->address,
                'supplier_phone' => array_key_exists('supplier_phone', $header) ? $header['supplier_phone'] : $supplier->phone,
                'bin_number' => $defaults['bin_number'] ?? null,
                'invoice_to' => $defaults['invoice_to'] ?? null,
                'consignee' => $defaults['consignee'] ?? null,
                'dispatched_through' => $defaults['dispatched_through'] ?? null,
                'destination' => $defaults['destination'] ?? null,
                'payment_terms' => filled($header['payment_terms'] ?? null) ? $header['payment_terms'] : ($defaults['payment_terms'] ?? null),
                'delivery_terms' => $defaults['delivery_terms'] ?? null,
                'remarks' => filled($header['remarks'] ?? null) ? $header['remarks'] : ($defaults['remarks'] ?? null),
                'reference_no' => filled($header['reference_no'] ?? null) ? trim($header['reference_no']) : null,
                'created_by' => $user->id,
            ]);

            if ($this->makerIsChecker($user)) {
                $po->status = GsPurchaseOrder::STATUS_CHECKED;
                $po->checked_by = $user->id;
                $po->checked_at = now();
            }

            $total = 0.0;
            $items = collect();
            foreach ($rows as $i => [$line, $qty, $rate, $remark]) {
                $amount = round($qty * $rate, 4);
                $total += $amount;
                $items->push(new GsPurchaseOrderItem([
                    'purchase_requisition_item_id' => $line->id,
                    'stock_item_id' => $line->stock_item_id,
                    'item_name' => $line->displayName(),
                    'uom' => $line->uom_snapshot ?: $line->stockItem?->uom,
                    'qty' => $qty,
                    'rate' => $rate,
                    'amount' => $amount,
                    'due_on' => $defaults['due_on'] ?? null,
                    // Only what the maker types: the requisition's specification is not a PO remark.
                    'remarks' => $remark,
                    'sort_order' => $i,
                ]));
            }

            $po->total_amount = round($total, 2);
            $po->po_no = $poNo = $this->numbers->nextPo(now(), ['supplier' => $po->supplier_name, 'user' => $user->name]);
            if (! filled($po->reference_no)) {
                $po->reference_no = str_contains($poNo, '/') ? substr($poNo, strrpos($poNo, '/') + 1) : null;
            }
            $po->save();
            $po->items()->saveMany($items);

            return $po;
        });
    }

    /**
     * True for a user who is DESIGNATED as a PO checker: the Internal PO: Check grant is really
     * assigned to them (on PO format & approvers, or their role). Admin passes every permission
     * check automatically, so an Admin counts only when the grant is actually given to them;
     * an Admin who is not designated keeps the usual two-person control.
     */
    public static function isDesignatedChecker(User $user): bool
    {
        return $user->getAllPermissions()->contains('name', 'store.purchase_po.review');
    }

    private function makerIsChecker(User $user): bool
    {
        return self::isDesignatedChecker($user);
    }

    /**
     * Most that may be ordered on one PO line: what the requisition line still needs, after
     * every OTHER live PO's quantity. Null when the line is not tied to a requisition line.
     */
    public function maxQtyFor(GsPurchaseOrderItem $item): ?float
    {
        if (! $item->purchase_requisition_item_id) {
            return null;
        }

        $need = (float) PurchaseRequisitionItem::query()->whereKey($item->purchase_requisition_item_id)->value('to_be_procured_qty');
        $others = (float) GsPurchaseOrderItem::query()
            ->where('purchase_requisition_item_id', $item->purchase_requisition_item_id)
            ->where('id', '<>', $item->id)
            ->whereHas('order', fn ($q) => $q->where('status', '<>', GsPurchaseOrder::STATUS_CANCELLED))
            ->sum('qty');

        return max(0.0, round($need - $others, 4));
    }

    /**
     * What the approved statement says about each line of this PO, to compare while editing.
     *
     * @return array<int, array{qty: float, rate: ?float, room: float}> by PO line id. `room` is the
     *         approved quantity no other live PO has taken: this PO's quantity plus what is still pending.
     */
    public function approvedByLine(GsPurchaseOrder $po): array
    {
        $cs = $po->statement;
        if (! $cs) {
            return [];
        }

        $cs->loadMissing('items.quotes');
        $ordered = $this->orderedQty($cs);
        $here = $po->items->groupBy('gs_cs_item_id')->map(fn (Collection $rows) => (float) $rows->sum(fn ($r) => (float) $r->qty));
        $found = [];

        foreach ($po->items as $line) {
            if ($item = $cs->items->firstWhere('id', $line->gs_cs_item_id)) {
                $quote = $item->quoteFor((int) $po->gs_cs_supplier_id);
                $found[$line->id] = [
                    'qty' => (float) $item->qty,
                    'rate' => $quote?->unit_price !== null ? (float) $quote->unit_price : null,
                    'room' => max(0.0, round((float) $item->qty - (($ordered[$item->id] ?? 0.0) - $here[$item->id]), 4)),
                ];
            }
        }

        return $found;
    }

    /**
     * Edit a PO: the header, and (when given) the item lines — quantity, rate, due on, remarks.
     * A Draft is edited by whoever may make POs. A Checked / Issued / Partly Received PO is
     * edited only by someone holding Internal PO: Edit after approval; it keeps its approvals,
     * a reason is required, and the change is written to the PO's amendment history.
     *
     * @param  array<string, mixed>  $data   header fields
     * @param  array<int|string, array<string, mixed>>  $lines  item id => [qty, rate, due_on, remarks]
     * @param  bool  $allowOver  the user ticked "Allow more than the requisition": a quantity above
     *                           what the requisition still needs is accepted (e.g. a full pack or box)
     */
    public function update(GsPurchaseOrder $po, array $data, ?User $user = null, array $lines = [], ?string $reason = null, bool $allowOver = false): GsPurchaseOrder
    {
        $amending = ! $po->isDraft();

        if (! $po->isDraft() && ! in_array($po->status, [GsPurchaseOrder::STATUS_CHECKED, GsPurchaseOrder::STATUS_ISSUED, GsPurchaseOrder::STATUS_PARTIAL], true)) {
            throw ValidationException::withMessages(['po' => 'This purchase order can no longer be edited.']);
        }

        if ($amending && mb_strlen(trim((string) $reason)) < 3) {
            throw ValidationException::withMessages(['amend_reason' => 'Write a short reason for the change.']);
        }

        $po->loadMissing('items');
        $received = $this->receivedByLine($po);
        $changes = [];
        $newRows = [];
        $removeIds = [];

        foreach ($lines as $itemId => $in) {
            /** @var GsPurchaseOrderItem|null $item */
            $item = $po->items->firstWhere('id', (int) $itemId);
            if (! $item) {
                continue;
            }

            // Take the item off the PO: its quantity goes back to the statement (or To Purchase).
            if (! empty($in['remove'])) {
                if ($amending) {
                    throw ValidationException::withMessages(['lines' => $item->item_name.': an item can be removed only while the purchase order is a draft.']);
                }
                $removeIds[] = $item->id;

                continue;
            }

            $qty = round((float) ($in['qty'] ?? $item->qty), 4);
            $rate = round((float) ($in['rate'] ?? $item->rate), 4);
            $dueOn = array_key_exists('due_on', $in) ? (filled($in['due_on']) ? trim((string) $in['due_on']) : null) : $item->due_on;
            $remarks = array_key_exists('remarks', $in) ? (filled($in['remarks']) ? trim((string) $in['remarks']) : null) : $item->remarks;
            $label = $item->item_name;

            if ($qty <= 0) {
                throw ValidationException::withMessages(['lines' => $label.': quantity must be more than 0.']);
            }
            if ($rate <= 0) {
                throw ValidationException::withMessages(['lines' => $label.': enter the rate.']);
            }
            $got = (float) ($received[$item->id] ?? 0);
            if ($qty + 0.00005 < $got) {
                throw ValidationException::withMessages(['lines' => $label.': Store has already received '.rtrim(rtrim(number_format($got, 4, '.', ''), '0'), '.').', so the quantity cannot go below that.']);
            }
            $max = $this->maxQtyFor($item);
            if (! $allowOver && $max !== null && $qty > $max + 0.00005) {
                throw ValidationException::withMessages(['lines' => $label.': the requisition needs only '.rtrim(rtrim(number_format($max, 4, '.', ''), '0'), '.').'. To order more, tick "Allow more than the requisition".']);
            }

            foreach (['qty' => [(float) $item->qty, $qty], 'rate' => [(float) $item->rate, $rate]] as $field => [$was, $now]) {
                if (abs($was - $now) > 0.00005) {
                    $changes[] = ['item' => $label, 'field' => $field, 'from' => $was, 'to' => $now];
                }
            }
            if ((string) $item->due_on !== (string) $dueOn) {
                $changes[] = ['item' => $label, 'field' => 'due_on', 'from' => $item->due_on, 'to' => $dueOn];
            }
            if ((string) $item->remarks !== (string) $remarks) {
                $changes[] = ['item' => $label, 'field' => 'remarks', 'from' => $item->remarks, 'to' => $remarks];
            }

            $newRows[$item->id] = ['qty' => $qty, 'rate' => $rate, 'amount' => round($qty * $rate, 4), 'due_on' => $dueOn, 'remarks' => $remarks];
        }

        if ($removeIds !== [] && count($removeIds) >= $po->items->count()) {
            throw ValidationException::withMessages(['lines' => 'A purchase order needs at least one item. To remove them all, cancel the purchase order.']);
        }

        $header = array_intersect_key($data, array_flip([
            'po_date', 'reference_no', 'invoice_to', 'consignee', 'dispatched_through',
            'destination', 'payment_terms', 'delivery_terms', 'remarks',
        ]));

        foreach ($header as $field => $value) {
            if ((string) $po->{$field} !== (string) $value && ! ($field === 'po_date' && (string) $po->po_date?->toDateString() === (string) $value)) {
                $changes[] = ['item' => 'PO', 'field' => $field, 'from' => $po->{$field} instanceof \Carbon\CarbonInterface ? $po->{$field}->toDateString() : $po->{$field}, 'to' => $value];
            }
        }

        DB::transaction(function () use ($po, $header, $newRows, $removeIds, $amending, $user, $reason, $changes) {
            $po->update($header);

            foreach ($newRows as $itemId => $row) {
                GsPurchaseOrderItem::query()->whereKey($itemId)->update($row);
            }

            if ($removeIds !== []) {
                GsPurchaseOrderItem::query()->where('gs_purchase_order_id', $po->id)->whereIn('id', $removeIds)->delete();
            }

            if ($newRows !== [] || $removeIds !== []) {
                $po->update(['total_amount' => round((float) GsPurchaseOrderItem::query()->where('gs_purchase_order_id', $po->id)->sum('amount'), 2)]);
            }

            if ($amending && $changes !== []) {
                \App\Models\GsPurchaseOrderAmendment::create([
                    'gs_purchase_order_id' => $po->id,
                    'user_id' => $user?->id,
                    'user_name' => $user?->name,
                    'status_at_time' => $po->status,
                    'reason' => trim((string) $reason),
                    'changes' => $changes,
                ]);
            }

            $po->unsetRelation('items');
            $this->syncReceiving($po->fresh());
            $this->syncRequisitions($po);
        });

        return $po->fresh('items');
    }

    /** Change only the Reference No. — allowed at any status but Cancelled. */
    public function updateReference(GsPurchaseOrder $po, ?string $reference): GsPurchaseOrder
    {
        if ($po->status === GsPurchaseOrder::STATUS_CANCELLED) {
            throw ValidationException::withMessages(['reference_no' => 'A cancelled purchase order cannot be changed.']);
        }

        $po->update(['reference_no' => filled($reference) ? trim($reference) : null]);

        return $po;
    }

    /** Draft -> Checked: the Checked By box (approval point 1 of 2). */
    public function check(GsPurchaseOrder $po, User $user): GsPurchaseOrder
    {
        if (! $po->isDraft()) {
            throw ValidationException::withMessages(['po' => 'Only a draft purchase order can be checked.']);
        }

        // A designated checker who made the PO has checked it by making it (an older draft of
        // theirs can still be checked by them); everyone else needs a separate checker.
        if ((int) $po->created_by === (int) $user->id && ! $this->makerIsChecker($user)) {
            throw ValidationException::withMessages(['po' => 'You made this purchase order, so someone else has to check it.']);
        }

        $po->forceFill([
            'status' => GsPurchaseOrder::STATUS_CHECKED,
            'checked_by' => $user->id,
            'checked_at' => now(),
        ])->save();

        return $po;
    }

    /** Checked -> Draft: the checker sends it back to its maker to be corrected. */
    public function sendBack(GsPurchaseOrder $po): GsPurchaseOrder
    {
        if ($po->status !== GsPurchaseOrder::STATUS_CHECKED) {
            throw ValidationException::withMessages(['po' => 'Only a checked purchase order can be sent back.']);
        }

        $po->forceFill(['status' => GsPurchaseOrder::STATUS_DRAFT, 'checked_by' => null, 'checked_at' => null])->save();

        return $po;
    }

    /** Checked -> Issued: the Authorised Signatory box (approval point 2 of 2). */
    public function authorise(GsPurchaseOrder $po, User $user): GsPurchaseOrder
    {
        if ($po->status !== GsPurchaseOrder::STATUS_CHECKED) {
            throw ValidationException::withMessages(['po' => 'A purchase order has to be checked before it is authorised.']);
        }

        if ((int) $po->created_by === (int) $user->id || (int) $po->checked_by === (int) $user->id) {
            throw ValidationException::withMessages(['po' => 'You made or checked this purchase order, so someone else has to authorise it.']);
        }

        $po->forceFill([
            'status' => GsPurchaseOrder::STATUS_ISSUED,
            'authorised_by' => $user->id,
            'authorised_at' => now(),
        ])->save();

        $this->syncRequisitions($po);

        return $po;
    }

    /** Issued -> Checked: take back an authorisation made by mistake. Refused once Store has received goods. */
    public function unauthorise(GsPurchaseOrder $po): GsPurchaseOrder
    {
        if ($po->status !== GsPurchaseOrder::STATUS_ISSUED) {
            throw ValidationException::withMessages(['po' => 'Only an issued purchase order can be taken back to Checked.']);
        }

        if ($po->receivings()->exists()) {
            throw ValidationException::withMessages(['po' => 'Store has already received goods against this purchase order, so the authorisation cannot be taken back.']);
        }

        $po->forceFill(['status' => GsPurchaseOrder::STATUS_CHECKED, 'authorised_by' => null, 'authorised_at' => null])->save();
        $this->syncRequisitions($po);

        return $po;
    }

    /** A PO nobody has received against can be cancelled; its quantity goes back to the queue only through a new CS. */
    public function cancel(GsPurchaseOrder $po, string $reason): GsPurchaseOrder
    {
        if ($po->status === GsPurchaseOrder::STATUS_CANCELLED) {
            return $po;
        }

        if ($po->receivings()->exists()) {
            throw ValidationException::withMessages(['po' => 'Store has already received goods against this purchase order.']);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Write why it is being cancelled.']);
        }

        $po->forceFill(['status' => GsPurchaseOrder::STATUS_CANCELLED, 'cancel_reason' => trim($reason)])->save();

        $this->syncRequisitions($po);

        return $po;
    }

    /**
     * Remove a PO for good (Admin, test data). Refused once Store has received
     * goods against it, because those receivings and the stock they added belong
     * to it. The requisitions it had covered are re-read so they fall back from
     * "Purchase Action Taken" when nothing else covers them; its CS stays.
     */
    public function delete(GsPurchaseOrder $po): void
    {
        if ($po->receivings()->exists()) {
            throw ValidationException::withMessages(['po' => $po->po_no.' has goods received against it, so it cannot be deleted. Remove the receivings first.']);
        }

        DB::transaction(function () use ($po) {
            // Read as cancelled, so its quantities no longer count as ordered.
            $po->forceFill(['status' => GsPurchaseOrder::STATUS_CANCELLED])->save();
            $this->syncRequisitions($po);
            $po->delete();
        });
    }

    /** @return array<string, bool> what this user may do to this PO now */
    public function allowed(GsPurchaseOrder $po, ?User $user): array
    {
        if (! $user) {
            return [];
        }

        return array_filter([
            // A Draft: whoever may make POs. After Check / Authorise: whoever makes, checks or authorises POs, or holds
            // Internal PO: Edit after approval. A reason is required and every change is recorded.
            'edit' => ($po->isDraft() && $user->can('store.purchase_po.create'))
                || (in_array($po->status, [GsPurchaseOrder::STATUS_CHECKED, GsPurchaseOrder::STATUS_ISSUED, GsPurchaseOrder::STATUS_PARTIAL], true)
                    && ($user->can('store.purchase_po.edit_approved') || $user->can('store.purchase_po.create')
                        || $user->can('store.purchase_po.review') || $user->can('store.purchase_po.approve'))),
            // Reference No. alone stays editable after the PO is checked or
            // issued (a supplier's quotation ref often comes later); not once cancelled.
            'reference' => $po->status !== GsPurchaseOrder::STATUS_CANCELLED && $user->can('store.purchase_po.create'),
            'check' => $po->isDraft() && $user->can('store.purchase_po.review')
                && ((int) $po->created_by !== (int) $user->id || self::isDesignatedChecker($user)),
            'send_back' => $po->status === GsPurchaseOrder::STATUS_CHECKED
                && ($user->can('store.purchase_po.review') || $user->can('store.purchase_po.approve')),
            // Undo a wrong Authorise: Admin only, while nothing is received.
            'undo_authorise' => $po->status === GsPurchaseOrder::STATUS_ISSUED && $user->hasRole('admin')
                && ! $po->receivings()->exists(),
            'authorise' => $po->status === GsPurchaseOrder::STATUS_CHECKED && $user->can('store.purchase_po.approve')
                && (int) $po->created_by !== (int) $user->id && (int) $po->checked_by !== (int) $user->id,
            'cancel' => in_array($po->status, [GsPurchaseOrder::STATUS_DRAFT, GsPurchaseOrder::STATUS_CHECKED, GsPurchaseOrder::STATUS_ISSUED], true)
                && $user->can('store.purchase_po.create') && ! $po->receivings()->exists(),
        ]);
    }

    /**
     * Quantity received so far per PO line.
     *
     * @return array<int, float> gs_purchase_order_item_id => qty
     */
    public function receivedByLine(GsPurchaseOrder $po): array
    {
        return StockPurchase::query()
            ->where('gs_purchase_order_id', $po->id)
            ->whereNotNull('gs_purchase_order_item_id')
            ->selectRaw('gs_purchase_order_item_id, SUM(qty) as received')
            ->groupBy('gs_purchase_order_item_id')
            ->pluck('received', 'gs_purchase_order_item_id')
            ->map(fn ($v) => (float) $v)
            ->all();
    }

    /** Move Issued / Partly Received / Received to match what Store has recorded. */
    public function syncReceiving(GsPurchaseOrder $po): void
    {
        if (! in_array($po->status, [GsPurchaseOrder::STATUS_ISSUED, GsPurchaseOrder::STATUS_PARTIAL, GsPurchaseOrder::STATUS_RECEIVED], true)) {
            return;
        }

        $received = $this->receivedByLine($po);
        $po->loadMissing('items');

        $all = $po->items->isNotEmpty() && $po->items->every(
            fn (GsPurchaseOrderItem $i) => ($received[$i->id] ?? 0.0) + 0.00005 >= (float) $i->qty
        );

        $status = $all
            ? GsPurchaseOrder::STATUS_RECEIVED
            : (array_sum($received) > 0 ? GsPurchaseOrder::STATUS_PARTIAL : GsPurchaseOrder::STATUS_ISSUED);

        if ($status !== $po->status) {
            $po->forceFill(['status' => $status])->save();
        }
    }

    /**
     * Mark a requisition "Purchase Action Taken" once every line to be bought
     * is on an issued PO, and back to Approved if a PO is cancelled. Uses the
     * status the requisition flow already defines; nothing else about the
     * requisition changes.
     */
    public function syncRequisitions(GsPurchaseOrder $po): void
    {
        $requisitionIds = PurchaseRequisitionItem::query()
            ->whereIn('id', $po->items()->whereNotNull('purchase_requisition_item_id')->pluck('purchase_requisition_item_id'))
            ->pluck('purchase_requisition_id')
            ->unique();

        foreach (PurchaseRequisition::query()->whereIn('id', $requisitionIds)
            ->whereIn('status', [PurchaseRequisition::STATUS_APPROVED, PurchaseRequisition::STATUS_PURCHASE_ACTION_TAKEN])->get() as $req) {
            $lines = $req->items()->where('to_be_procured_qty', '>', 0)->get(['id', 'to_be_procured_qty']);

            $ordered = GsPurchaseOrderItem::query()
                ->whereIn('purchase_requisition_item_id', $lines->pluck('id'))
                ->whereHas('order', fn ($q) => $q->whereNotIn('status', [GsPurchaseOrder::STATUS_DRAFT, GsPurchaseOrder::STATUS_CHECKED, GsPurchaseOrder::STATUS_CANCELLED]))
                ->selectRaw('purchase_requisition_item_id, SUM(qty) as ordered')
                ->groupBy('purchase_requisition_item_id')
                ->pluck('ordered', 'purchase_requisition_item_id');

            $covered = $lines->isNotEmpty() && $lines->every(
                fn ($l) => (float) ($ordered[$l->id] ?? 0) + 0.00005 >= (float) $l->to_be_procured_qty
            );

            if ($covered && $req->status === PurchaseRequisition::STATUS_APPROVED) {
                $req->forceFill(['status' => PurchaseRequisition::STATUS_PURCHASE_ACTION_TAKEN])->save();
            } elseif (! $covered && $req->status === PurchaseRequisition::STATUS_PURCHASE_ACTION_TAKEN) {
                $req->forceFill(['status' => PurchaseRequisition::STATUS_APPROVED])->save();
            }
        }
    }
}
