<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\GsComparativeStatement;
use App\Models\GsPurchaseOrder;
use App\Services\PurchaseOrderService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/**
 * General Stock purchasing: the Internal PO ("booking" with an internal PO
 * number). Made from an approved Comparative Statement; its number is what
 * Store picks on Record Receiving.
 */
class InternalPurchaseOrderController extends Controller
{
    public function __construct(private readonly PurchaseOrderService $service, private readonly \App\Services\PurchaseQueueService $queue)
    {
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', 'max:30'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $orders = GsPurchaseOrder::query()
            ->with(['statement:id,cs_no', 'creator:id,name'])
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

        // What this user may do to each row, so the list can offer Edit / Check / Authorise.
        $actions = $orders->getCollection()->mapWithKeys(
            fn ($po) => [$po->id => $this->service->allowed($po, $request->user())]
        );

        return view('store.purchasing.po-index', [
            'orders' => $orders,
            'actions' => $actions,
            'filters' => $filters,
            'statusLabels' => GsPurchaseOrder::statusLabels(),
        ]);
    }

    /** Keep the ticked To Purchase items and open the direct-PO form. */
    public function directStart(Request $request)
    {
        abort_unless($request->user()->can('store.purchase_po.create'), 403);

        $ids = $request->validate(['lines' => ['required', 'array', 'min:1'], 'lines.*' => ['integer']], [
            'lines.required' => 'Tick at least one item on the To Purchase list first.',
        ])['lines'];

        $request->session()->put('po_direct_lines', array_values($ids));

        return redirect()->route('store.purchasing.po.direct');
    }

    /** One supplier, the ticked items: quantity and rate for each, then Create PO. No Comparative Statement. */
    public function directCreate(Request $request)
    {
        abort_unless($request->user()->can('store.purchase_po.create'), 403);

        $lines = $this->directLines($request);
        if ($lines->isEmpty()) {
            return redirect()->route('store.purchasing.queue')->with('warning', 'Tick at least one item on the To Purchase list first.');
        }

        return view('store.purchasing.po-direct', [
            'lines' => $lines,
            'suppliers' => \App\Models\GeneralStockSupplier::query()->selectable()->get(['id', 'name', 'phone', 'address', 'contact_person']),
        ]);
    }

    public function directStore(Request $request)
    {
        abort_unless($request->user()->can('store.purchase_po.create'), 403);

        $data = $request->validate([
            'supplier' => ['required', 'integer'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'payment_terms' => ['nullable', 'string', 'max:2000'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'supplier_phone' => ['nullable', 'string', 'max:50'],
            'supplier_address' => ['nullable', 'string', 'max:1000'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'save_supplier' => ['nullable', 'boolean'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.qty' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'lines.*.rate' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'lines.*.remarks' => ['nullable', 'string', 'max:500'],
        ], ['supplier.required' => 'Choose the supplier.']);

        $supplier = \App\Models\GeneralStockSupplier::query()->selectable()->findOrFail((int) $data['supplier']);
        $ids = array_map('intval', array_keys($data['lines']));
        $lines = $this->queue->lines()->whereIn('id', $ids)->values();

        if ($lines->count() !== count($ids)) {
            return redirect()->route('store.purchasing.queue')->with('warning', 'Some of those items are no longer waiting to be purchased. Tick them again.');
        }

        // The supplier's phone / address / contact can be corrected here; ticking "save" keeps the change on the supplier.
        if ($request->boolean('save_supplier')) {
            $supplier->update([
                'phone' => $data['supplier_phone'] ?? null,
                'address' => $data['supplier_address'] ?? null,
                'contact_person' => $data['contact_person'] ?? null,
            ]);
        }

        $po = $this->service->createDirect($request->user(), $supplier, $lines, $data['lines'], $data);
        $request->session()->forget('po_direct_lines');

        return redirect()->route('store.purchasing.po.show', $po)
            ->with('success', $po->po_no.($po->status === 'checked' ? ' created and checked. It now needs to be authorised.' : ' created as a draft. It needs to be checked, then authorised.'));
    }

    private function directLines(Request $request)
    {
        $ids = collect((array) $request->session()->get('po_direct_lines', []))->map(fn ($v) => (int) $v)->filter()->unique()->all();
        $lines = $this->queue->lines()->whereIn('id', $ids)->values();
        $request->session()->put('po_direct_lines', $lines->pluck('id')->all());

        return $lines->sortBy(fn ($l) => $l->category_name.'|'.$l->purchase_requisition_id.'|'.$l->sort_order)->values();
    }

    /**
     * STEP BEFORE GENERATING: show the purchase orders exactly as they would be made, with
     * the numbers and the printed layout, and write nothing. Generate is a second, deliberate
     * press on the preview screen.
     */
    public function previewFromStatement(Request $request, GsComparativeStatement $cs)
    {
        abort_unless($request->user()->can('store.purchase_po.create'), 403);

        $data = $request->validate([
            'supplier' => ['nullable', 'integer'],
            'basis' => ['nullable', 'string', 'in:lowest,chosen'],
            'qty' => ['nullable', 'array'],
            'qty.*' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            // Set by the item list: order only the lines sent in `qty`, never the rest.
            'selected_only' => ['nullable', 'boolean'],
            'stamp' => ['nullable', 'string', 'max:64'],
        ]);
        $selectedOnly = (bool) ($data['selected_only'] ?? false);

        $orders = $this->service->previewFromStatement(
            $cs, $request->user(),
            isset($data['supplier']) ? (int) $data['supplier'] : null,
            (array) ($data['qty'] ?? []),
            \App\Services\PurchaseOrderService::cleanBasis($data['basis'] ?? null),
            $selectedOnly
        );

        // "Back to change items" opens the statement with the same ticks and quantities.
        $request->session()->put('po_pick.'.$cs->id, (array) ($data['qty'] ?? []));

        return view('store.purchasing.po-preview', [
            'cs' => $cs,
            'orders' => $orders,
            'carry' => [
                'supplier' => $data['supplier'] ?? null,
                'basis' => \App\Services\PurchaseOrderService::cleanBasis($data['basis'] ?? null),
                'qty' => (array) ($data['qty'] ?? []),
                'selected_only' => $selectedOnly,
                'stamp' => $this->service->stamp($cs, array_keys((array) ($data['qty'] ?? []))),
            ],
        ]);
    }

    /**
     * Cancel a draft / checked PO that is not on the lowest price and send the user back to the
     * statement, where its items are to be ordered again (Preview Purchase Order).
     */
    public function replaceNotLowest(Request $request, GsPurchaseOrder $order)
    {
        abort_unless(isset($this->service->allowed($order, $request->user())['cancel']), 403);
        abort_unless(in_array($order->status, [GsPurchaseOrder::STATUS_DRAFT, GsPurchaseOrder::STATUS_CHECKED], true), 422, 'Only a draft or checked PO can be replaced.');

        $this->service->cancel($order, 'Replaced: another supplier has the lowest price.');

        return redirect()->route('store.purchasing.cs.show', $order->gs_comparative_statement_id)
            ->with('success', $order->po_no . ' was cancelled. Its items are back in the order list: press Preview Purchase Order to order them from the lowest price.');
    }

    /** One draft PO per supplier chosen on the approved CS. */
    public function storeFromStatement(Request $request, GsComparativeStatement $cs)
    {
        abort_unless($request->user()->can('store.purchase_po.create'), 403);

        $data = $request->validate([
            'supplier' => ['nullable', 'integer'],
            'basis' => ['nullable', 'string', 'in:lowest,chosen'],
            'qty' => ['nullable', 'array'],
            'qty.*' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            // Set by the item list: order only the lines sent in `qty`, never the rest.
            'selected_only' => ['nullable', 'boolean'],
            'stamp' => ['nullable', 'string', 'max:64'],
        ]);
        $selectedOnly = (bool) ($data['selected_only'] ?? false);
        $supplierId = $data['supplier'] ?? null;
        try {
            $orders = $this->service->createFromStatement($cs, $request->user(), $supplierId !== null ? (int) $supplierId : null, (array) ($data['qty'] ?? []), \App\Services\PurchaseOrderService::cleanBasis($data['basis'] ?? null), $selectedOnly, $data['stamp'] ?? null);
        } catch (\Illuminate\Validation\ValidationException $e) {
            // The page before this one is the preview, which cannot be opened by a redirect.
            return redirect()->route('store.purchasing.cs.show', $cs)->withErrors($e->errors());
        }
        $request->session()->forget('po_pick.'.$cs->id);

        return $orders->count() === 1
            ? redirect()->route('store.purchasing.po.show', $orders->first())->with('success', $orders->first()->po_no.($orders->first()->status === 'checked' ? ' created and checked. It now needs to be authorised.' : ' created as a draft. It needs to be checked, then authorised.'))
            : redirect()->route('store.purchasing.po.index', ['search' => $cs->cs_no])->with('success', $orders->count().' purchase orders created as drafts, one per supplier.');
    }

    public function show(Request $request, GsPurchaseOrder $order)
    {
        $order->load(['items', 'statement', 'creator:id,name', 'checkedBy:id,name', 'authorisedBy:id,name']);

        return view('store.purchasing.po-show', [
            'order' => $order,
            'allowed' => $this->service->allowed($order, $request->user()),
            'received' => $this->service->receivedByLine($order),
            'amendments' => \App\Models\GsPurchaseOrderAmendment::query()->where('gs_purchase_order_id', $order->id)->latest('id')->get(),
        ]);
    }

    public function edit(Request $request, GsPurchaseOrder $order)
    {
        abort_unless(isset($this->service->allowed($order, $request->user())['edit']), 403, 'This purchase order can no longer be edited.');
        $order->load('items');

        return view('store.purchasing.po-edit', [
            'approved' => $this->service->approvedByLine($order),
            'maxQty' => $order->items->mapWithKeys(fn ($i) => [$i->id => $this->service->maxQtyFor($i)])->all(),
            'received' => $this->service->receivedByLine($order),
            'amending' => ! $order->isDraft(),
            'amendments' => \App\Models\GsPurchaseOrderAmendment::query()->where('gs_purchase_order_id', $order->id)->latest('id')->get(),
            'order' => $order,
            'presets' => \App\Models\GsPoTermPreset::grouped(),
        ]);
    }

    public function update(Request $request, GsPurchaseOrder $order)
    {
        abort_unless(isset($this->service->allowed($order, $request->user())['edit']), 403, 'This purchase order can no longer be edited.');

        // The edit form posts Terms of Delivery and Remarks one line per box.
        foreach (['delivery_lines' => 'delivery_terms', 'remark_lines' => 'remarks'] as $lines => $field) {
            if (is_array($request->input($lines))) {
                $kept = array_values(array_filter(array_map(fn ($l) => trim((string) $l), $request->input($lines)), fn ($l) => $l !== ''));
                $request->merge([$field => $kept === [] ? null : implode("\n", $kept)]);
            }
        }

        $data = $request->validate([
            'po_date' => ['required', 'date'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'invoice_to' => ['nullable', 'string', 'max:1000'],
            'consignee' => ['nullable', 'string', 'max:1000'],
            'dispatched_through' => ['nullable', 'string', 'max:150'],
            'destination' => ['nullable', 'string', 'max:255'],
            'payment_terms' => ['nullable', 'string', 'max:1000'],
            'delivery_terms' => ['nullable', 'string', 'max:1000'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'lines' => ['nullable', 'array'],
            'lines.*.remove' => ['nullable', 'boolean'],
            'lines.*.qty' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'lines.*.rate' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'lines.*.due_on' => ['nullable', 'string', 'max:60'],
            'lines.*.remarks' => ['nullable', 'string', 'max:500'],
            'amend_reason' => ['nullable', 'string', 'max:500'],
            'allow_over' => ['nullable', 'boolean'],
        ]);

        // Terms of Delivery print in a fixed box: five lines at most.
        $deliveryLines = array_filter(preg_split('/\r\n|\r|\n/', (string) ($data['delivery_terms'] ?? '')), fn ($l) => trim($l) !== '');
        if (count($deliveryLines) > 5) {
            return back()->withInput()->withErrors(['delivery_terms' => 'Terms of delivery can have up to 5 lines.']);
        }

        $this->service->update($order, \Illuminate\Support\Arr::except($data, ['lines', 'amend_reason', 'allow_over']), $request->user(), $data['lines'] ?? [], $data['amend_reason'] ?? null, (bool) ($data['allow_over'] ?? false));

        return redirect()->route('store.purchasing.po.show', $order)->with('success', $order->po_no.' saved.');
    }

    public function updateReference(Request $request, GsPurchaseOrder $order)
    {
        abort_unless(isset($this->service->allowed($order, $request->user())['reference']), 403, 'You cannot change this purchase order.');
        $data = $request->validate(['reference_no' => ['nullable', 'string', 'max:100']]);
        $this->service->updateReference($order, $data['reference_no'] ?? null);

        return back()->with('success', $order->po_no.': Reference No. saved.');
    }

    public function check(Request $request, GsPurchaseOrder $order)
    {
        abort_unless(isset($this->service->allowed($order, $request->user())['check']), 403, 'You cannot check this purchase order.');
        $this->service->check($order, $request->user());

        return back()->with('success', $order->po_no.' checked. It now waits for the Authorised Signatory.');
    }

    public function sendBack(Request $request, GsPurchaseOrder $order)
    {
        abort_unless(isset($this->service->allowed($order, $request->user())['send_back']), 403, 'You cannot send this purchase order back.');
        $this->service->sendBack($order);

        return back()->with('success', $order->po_no.' sent back to draft.');
    }

    public function authorise(Request $request, GsPurchaseOrder $order)
    {
        abort_unless(isset($this->service->allowed($order, $request->user())['authorise']), 403, 'You cannot authorise this purchase order.');
        $this->service->authorise($order, $request->user());

        return back()->with('success', $order->po_no.' authorised and issued. Store can now receive goods against it.');
    }

    public function unauthorise(Request $request, GsPurchaseOrder $order)
    {
        abort_unless(isset($this->service->allowed($order, $request->user())['undo_authorise']), 403, 'You cannot take back this authorisation.');
        $this->service->unauthorise($order);

        return back()->with('success', $order->po_no.' is back to Checked. Authorise it again when it is ready.');
    }

    public function cancel(Request $request, GsPurchaseOrder $order)
    {
        abort_unless(isset($this->service->allowed($order, $request->user())['cancel']), 403, 'This purchase order cannot be cancelled.');
        $reason = $request->validate(['reason' => ['required', 'string', 'max:1000']], ['reason.required' => 'Write why it is being cancelled.'])['reason'];
        $this->service->cancel($order, $reason);

        return back()->with('success', $order->po_no.' cancelled.');
    }

    /** The same PO as an Excel file. */
    public function excel(GsPurchaseOrder $order)
    {
        $book = app(\App\Services\PurchaseOrderExcel::class)->build($order);
        $name = 'PO-'.str_replace(['/', '\\'], '-', $order->po_no).'.xlsx';

        return response()->streamDownload(function () use ($book) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output');
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Admin only: remove a PO for good (test data). See PurchaseOrderService::delete(). */
    public function destroy(Request $request, GsPurchaseOrder $order)
    {
        abort_unless($request->user()->hasRole('admin'), 403, 'Only Admin can delete a purchase order.');

        $this->service->delete($order);

        return redirect()->route('store.purchasing.po.index')->with('success', $order->po_no.' deleted.');
    }

    /** The printed PO: A4 portrait. Only an authorised PO prints as final; a draft or checked one is marked. */
    public function pdf(GsPurchaseOrder $order)
    {
        $order->load(['items', 'creator:id,name', 'checkedBy:id,name', 'authorisedBy:id,name']);

        return Pdf::loadView('store.purchasing.po-pdf', ['order' => $order])
            ->setPaper('a4', 'portrait')
            ->stream('PO-'.str_replace(['/', '\\'], '-', $order->po_no).'.pdf');
    }
}
