<?php

namespace App\Services;

use App\Models\GsPurchaseOrder;
use App\Models\GsPurchaseOrderItem;
use App\Models\StockItem;
use App\Models\StockPurchase;
use App\Models\User;
use App\Support\ReceivingPoSettings;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Which Internal PO line a received item answers. One set of rules for the
 * Record Receiving form, the Edit box and the Excel import: the PO is open,
 * from the same supplier, has the item, and still expects that quantity.
 * An item with no PO needs a reason and a user who may receive without one.
 *
 * Every refusal is thrown as a ValidationException on the field it concerns.
 */
class ReceivingPoLinker
{
    /** What the PO dropdown posts for "Independent" (no PO). */
    public const NO_PO = 'none';

    public const MSG_CHOOSE = 'Select the PO, or choose Independent.';

    public const MSG_REASON = 'Enter the reason for the Independent receiving.';

    public const MSG_NOT_ALLOWED = 'You cannot receive an item as Independent. Select its PO, or ask Admin.';

    public function __construct(private readonly PurchaseOrderService $orders)
    {
    }

    /**
     * The PO line of every item on a new receiving.
     *
     * An item that is not on the chosen PO is an Independent item of the same challan.
     *
     * @param  array<int|string, array<string, mixed>>  $lines  stock_item_id, qty, gs_purchase_order_item_id
     * @return array{order: ?GsPurchaseOrder, links: array<int|string, ?int>, reason: ?string}
     */
    public function forNewReceiving(string|int|null $choice, int $supplierId, array $lines, ?string $reason, ?User $user): array
    {
        $reason = filled($reason) ? trim($reason) : null;
        $links = array_fill_keys(array_keys($lines), null);

        if (blank($choice) && ReceivingPoSettings::required()) {
            throw ValidationException::withMessages(['gs_purchase_order_id' => self::MSG_CHOOSE]);
        }

        $order = null;

        if (filled($choice) && $choice !== self::NO_PO) {
            $order = $this->openOrder((int) $choice);
            $errors = [];

            if ($message = $this->supplierMismatch($order, $supplierId)) {
                $errors['general_stock_supplier_id'] = $message;
            }

            $received = $this->orders->receivedByLine($order);
            $items = StockItem::query()->whereIn('id', array_column($lines, 'stock_item_id'))->get(['id', 'name'])->keyBy('id');

            foreach ($lines as $i => $line) {
                $item = $items->get((int) $line['stock_item_id']);
                $askedFor = (int) ($line['gs_purchase_order_item_id'] ?? 0);

                if ($askedFor) {
                    $poLine = $order->items->firstWhere('id', $askedFor);

                    if (! $poLine) {
                        $errors["items.$i.stock_item_id"] = 'This item is not on '.$order->po_no.'.';

                        continue;
                    }
                    if ($poLine->stock_item_id && (int) $poLine->stock_item_id !== (int) $line['stock_item_id']) {
                        $errors["items.$i.stock_item_id"] = 'This line is for '.$poLine->item_name.' on '.$order->po_no.'.';

                        continue;
                    }
                } else {
                    $poLine = $item ? $this->matchLine($order, $item, (float) $line['qty'], $received) : null;
                }

                if (! $poLine) {
                    continue;
                }

                $left = $this->left($poLine, $received);
                if ((float) $line['qty'] > $left + 0.00005) {
                    $errors["items.$i.qty"] = $this->overMessage($order, $poLine, $left);
                }

                $received[$poLine->id] = ($received[$poLine->id] ?? 0.0) + (float) $line['qty'];
                $links[$i] = $poLine->id;
            }

            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
        }

        $without = array_keys(array_filter($links, fn ($id) => $id === null));

        if ($without && ReceivingPoSettings::required()) {
            if (! ReceivingPoSettings::mayReceiveWithoutPo($user)) {
                throw ValidationException::withMessages($order
                    ? collect($without)->mapWithKeys(fn ($i) => ["items.$i.stock_item_id" => 'This item is not on '.$order->po_no.'. '.self::MSG_NOT_ALLOWED])->all()
                    : ['gs_purchase_order_id' => self::MSG_NOT_ALLOWED]);
            }
            if ($reason === null) {
                throw ValidationException::withMessages(['no_po_reason' => self::MSG_REASON]);
            }
        }

        return ['order' => $order, 'links' => $links, 'reason' => $without ? $reason : null];
    }

    /**
     * The PO columns of one recorded line after an edit.
     *
     * @param  bool  $mayChange  false keeps the line's PO whatever was posted
     * @param  bool  $supplierChanged  whether the delivery is moving to another supplier
     * @return array{gs_purchase_order_id: ?int, gs_purchase_order_item_id: ?int, no_po_reason: ?string}
     */
    public function forEdit(StockPurchase $line, string|int|null $choice, ?string $reason, float $qty, int $supplierId, bool $supplierChanged, bool $mayChange, ?User $user): array
    {
        $currentPo = $line->gs_purchase_order_id ? (int) $line->gs_purchase_order_id : null;
        $reason = filled($reason) ? trim($reason) : null;

        if (! $mayChange) {
            $choice = $currentPo ?? '';
            $reason = $line->no_po_reason;
        }

        if (blank($choice) || $choice === self::NO_PO) {
            $required = ReceivingPoSettings::required();

            if ($currentPo && blank($choice) && $required) {
                throw ValidationException::withMessages(['gs_purchase_order_id' => self::MSG_CHOOSE]);
            }
            // A line already without a PO may stay so; taking a PO off is a new Independent receiving.
            if ($currentPo && ! ReceivingPoSettings::mayReceiveWithoutPo($user)) {
                throw ValidationException::withMessages(['gs_purchase_order_id' => self::MSG_NOT_ALLOWED]);
            }
            if ($mayChange && $choice === self::NO_PO && $required && $reason === null) {
                throw ValidationException::withMessages(['no_po_reason' => self::MSG_REASON]);
            }

            return ['gs_purchase_order_id' => null, 'gs_purchase_order_item_id' => null,
                'no_po_reason' => blank($choice) ? $line->no_po_reason : $reason];
        }

        $samePo = (int) $choice === $currentPo;
        $order = $samePo ? GsPurchaseOrder::with('items')->find($currentPo) : $this->openOrder((int) $choice);

        // Its PO is no longer in the system: nothing to check against, leave it be.
        if (! $order) {
            return $line->only(['gs_purchase_order_id', 'gs_purchase_order_item_id', 'no_po_reason']);
        }

        if ((! $samePo || $supplierChanged) && ($message = $this->supplierMismatch($order, $supplierId))) {
            throw ValidationException::withMessages(['general_stock_supplier_id' => $message]);
        }

        $received = $this->orders->receivedByLine($order);

        if ($samePo && $line->gs_purchase_order_item_id) {
            $received[$line->gs_purchase_order_item_id] = ($received[$line->gs_purchase_order_item_id] ?? 0.0) - (float) $line->getOriginal('qty');
        }

        $poLine = ($samePo ? $order->items->firstWhere('id', (int) $line->gs_purchase_order_item_id) : null)
            ?? ($line->stockItem ? $this->matchLine($order, $line->stockItem, $qty, $received) : null);

        if (! $poLine) {
            throw ValidationException::withMessages(['gs_purchase_order_id' => ($line->stockItem?->name ?? 'This item').' is not on '.$order->po_no.'.']);
        }

        // An old line already above its PO may be lowered, just not raised.
        $left = $this->left($poLine, $received);
        $lowering = $samePo && $qty <= (float) $line->getOriginal('qty') + 0.00005;

        if ($qty > $left + 0.00005 && ! $lowering) {
            throw ValidationException::withMessages(['qty' => $this->overMessage($order, $poLine, $left)]);
        }

        return ['gs_purchase_order_id' => $order->id, 'gs_purchase_order_item_id' => $poLine->id, 'no_po_reason' => null];
    }

    /**
     * Apply the same rules to the deliveries read from an Excel file. Each line
     * may name its own PO No. A delivery with a refused line is left out whole.
     *
     * @param  list<array<string, mixed>>  $challans  from ReceivingImport::parse()
     * @return array{challans: list<array<string, mixed>>, errors: list<string>}
     */
    public function forImport(array $challans, ?User $user): array
    {
        $required = ReceivingPoSettings::required();
        $mayWithout = ReceivingPoSettings::mayReceiveWithoutPo($user);
        $orders = [];
        $received = [];
        $kept = [];
        $errors = [];

        $names = StockItem::query()
            ->whereIn('id', collect($challans)->flatMap(fn ($c) => array_column($c['lines'], 'stock_item_id'))->unique()->values())
            ->get(['id', 'name'])->keyBy('id');

        foreach ($challans as $challan) {
            $problems = [];
            // Counted for good only when the whole delivery goes in.
            $trial = $received;

            foreach ($challan['lines'] as $k => $line) {
                $row = 'Row '.$line['line'].': ';
                $poNo = $line['po_no'] ?? null;
                $reason = $line['no_po_reason'] ?? null;
                $challan['lines'][$k] += ['gs_purchase_order_id' => null, 'gs_purchase_order_item_id' => null];

                if ($poNo === null) {
                    if ($required && ! $mayWithout) {
                        $problems[] = $row.'PO No is required. '.self::MSG_NOT_ALLOWED;
                    } elseif ($required && $reason === null) {
                        $problems[] = $row.'enter the PO No, or an Independent Reason if the item has no PO.';
                    }

                    continue;
                }

                $key = mb_strtolower($poNo);
                $order = $orders[$key] ??= GsPurchaseOrder::with('items')->whereRaw('LOWER(TRIM(po_no)) = ?', [$key])->first();

                if (! $order || ! $order->isReceivable()) {
                    $problems[] = $row.($order ? $order->po_no.' is not open for receiving.' : 'PO No "'.$poNo.'" was not found.');

                    continue;
                }
                if ($message = $this->supplierMismatch($order, (int) $challan['general_stock_supplier_id'])) {
                    $problems[] = $row.$message;

                    continue;
                }

                $trial[$order->id] ??= $this->orders->receivedByLine($order);
                $item = $names->get($line['stock_item_id']);
                $poLine = $item ? $this->matchLine($order, $item, (float) $line['qty'], $trial[$order->id]) : null;

                if (! $poLine) {
                    $problems[] = $row.($item?->name ?? 'This item').' is not on '.$order->po_no.'.';

                    continue;
                }

                $left = $this->left($poLine, $trial[$order->id]);
                if ((float) $line['qty'] > $left + 0.00005) {
                    $problems[] = $row.$this->overMessage($order, $poLine, $left);

                    continue;
                }

                $trial[$order->id][$poLine->id] = ($trial[$order->id][$poLine->id] ?? 0.0) + (float) $line['qty'];
                $challan['lines'][$k]['gs_purchase_order_id'] = $order->id;
                $challan['lines'][$k]['gs_purchase_order_item_id'] = $poLine->id;
                $challan['lines'][$k]['no_po_reason'] = null;
            }

            if ($problems) {
                $errors[] = $challan['label'].' was not imported:';
                foreach ($problems as $problem) {
                    $errors[] = '   '.$problem;
                }

                continue;
            }

            $received = $trial;
            $kept[] = $challan;
        }

        return ['challans' => $kept, 'errors' => $errors];
    }

    /** Bring these POs' Issued / Partly Received / Received status up to date. */
    public function sync(iterable $orderIds): void
    {
        $ids = collect($orderIds)->filter()->unique()->values();

        GsPurchaseOrder::query()->whereIn('id', $ids)->get()->each(fn (GsPurchaseOrder $po) => $this->orders->syncReceiving($po));
    }

    /**
     * The POs the dropdowns offer, plus the ones still waiting for approval, so
     * the screen can say why a PO is not in the list.
     *
     * @return array{open: Collection<int, array<string, mixed>>, waiting: Collection<int, array<string, mixed>>}
     */
    public function options(): array
    {
        $rows = fn ($query) => $query->latest('id')->get()->map(fn (GsPurchaseOrder $po) => [
            'id' => $po->id,
            'no' => $po->po_no,
            'supplier_id' => $po->general_stock_supplier_id,
            'supplier' => $po->supplier_name,
            // Null when a line is not tied to the item master: then it may hold any item.
            'items' => $po->items->contains(fn ($i) => ! $i->stock_item_id) ? null : $po->items->pluck('stock_item_id')->unique()->values(),
            'waiting' => $po->waitingFor(),
        ]);

        return [
            'open' => $rows(GsPurchaseOrder::query()->receivable()->with('items:id,gs_purchase_order_id,stock_item_id')),
            'waiting' => $rows(GsPurchaseOrder::query()->whereIn('status', [GsPurchaseOrder::STATUS_DRAFT, GsPurchaseOrder::STATUS_CHECKED])->with('items:id,gs_purchase_order_id,stock_item_id')),
        ];
    }

    private function openOrder(int $id): GsPurchaseOrder
    {
        $order = GsPurchaseOrder::with('items')->find($id);

        if (! $order || ! $order->isReceivable()) {
            throw ValidationException::withMessages(['gs_purchase_order_id' => 'This purchase order is not open for receiving.']);
        }

        return $order;
    }

    private function supplierMismatch(GsPurchaseOrder $order, int $supplierId): ?string
    {
        return $order->general_stock_supplier_id && (int) $order->general_stock_supplier_id !== $supplierId
            ? $order->po_no.' is for '.$order->supplier_name.'. Choose that supplier, or change the PO.'
            : null;
    }

    /**
     * The PO line for an item: one that can still take the quantity, else the one
     * with the most left, else null when the item is not on the PO.
     *
     * @param  array<int, float>  $received
     */
    private function matchLine(GsPurchaseOrder $order, StockItem $item, float $qty, array $received): ?GsPurchaseOrderItem
    {
        $name = mb_strtolower(trim((string) $item->name));
        $matches = $order->items->filter(fn (GsPurchaseOrderItem $i) => $i->stock_item_id
            ? (int) $i->stock_item_id === (int) $item->id
            : mb_strtolower(trim((string) $i->item_name)) === $name);

        return $matches->first(fn ($i) => $this->left($i, $received) + 0.00005 >= $qty)
            ?? $matches->sortByDesc(fn ($i) => $this->left($i, $received))->first();
    }

    /** @param array<int, float> $received */
    private function left(GsPurchaseOrderItem $line, array $received): float
    {
        return max(0.0, (float) $line->qty - ($received[$line->id] ?? 0.0));
    }

    private function overMessage(GsPurchaseOrder $order, GsPurchaseOrderItem $line, float $left): string
    {
        return $order->po_no.' still expects only '.rtrim(rtrim(number_format($left, 4, '.', ','), '0'), '.').' of '.$line->item_name.'.';
    }
}
