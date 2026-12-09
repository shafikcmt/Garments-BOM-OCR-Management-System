<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\GsPurchaseOrder;
use App\Services\PurchaseOrderService;
use Illuminate\Http\Request;

/**
 * PO List inside General Stock: a read-only look at the purchase orders Store
 * receives against. No edit, check, authorise, cancel or delete lives here; those
 * stay on Internal POs under Purchasing. Only issued POs are shown (a draft or
 * checked PO is not yet an order, and a cancelled one is not one any more).
 */
class StockPurchaseOrderListController extends Controller
{
    /** Statuses Store can see. */
    private const VISIBLE = [
        GsPurchaseOrder::STATUS_ISSUED,
        GsPurchaseOrder::STATUS_PARTIAL,
        GsPurchaseOrder::STATUS_RECEIVED,
    ];

    public function __construct(private readonly PurchaseOrderService $service)
    {
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', 'in:'.implode(',', self::VISIBLE)],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $orders = GsPurchaseOrder::query()
            ->whereIn('status', self::VISIBLE)
            ->withCount('items')
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['search'] ?? null, function ($q, $s) {
                $q->where(fn ($w) => $w->whereLike('po_no', "%{$s}%")
                    ->orWhereLike('supplier_name', "%{$s}%")
                    ->orWhereHas('items', fn ($i) => $i->whereLike('item_name', "%{$s}%")));
            })
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('store.stock.po-list', [
            'orders' => $orders,
            'filters' => $filters,
            'statusLabels' => array_intersect_key(GsPurchaseOrder::statusLabels(), array_flip(self::VISIBLE)),
        ]);
    }

    public function show(GsPurchaseOrder $order)
    {
        abort_unless(in_array($order->status, self::VISIBLE, true), 404);

        $order->load('items');

        return view('store.stock.po-view', [
            'order' => $order,
            'received' => $this->service->receivedByLine($order),
        ]);
    }

    /** The same printed PO as Internal POs, for Store to print or save. */
    public function pdf(GsPurchaseOrder $order)
    {
        abort_unless(in_array($order->status, self::VISIBLE, true), 404);

        $order->load(['items', 'creator:id,name', 'checkedBy:id,name', 'authorisedBy:id,name']);

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('store.purchasing.po-pdf', ['order' => $order])
            ->setPaper('a4', 'portrait')
            ->stream('PO-'.str_replace(['/', '\\'], '-', $order->po_no).'.pdf');
    }

    public function excel(GsPurchaseOrder $order)
    {
        abort_unless(in_array($order->status, self::VISIBLE, true), 404);

        $book = app(\App\Services\PurchaseOrderExcel::class)->build($order);
        $name = 'PO-'.str_replace(['/', '\\'], '-', $order->po_no).'.xlsx';

        return response()->streamDownload(function () use ($book) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output');
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
