<?php

namespace App\Http\Controllers\SupplyChain;

use App\Http\Controllers\Controller;
use App\Mail\PoBookingMail;
use App\Models\ActivityLog;
use App\Models\BookingPo;
use App\Models\BookingInstruction;
use App\Models\BookingDeliveryDestination;
use App\Models\Buyer;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\ExcelCell;
use App\Models\ExcelFile;
use App\Models\ExcelFileChangeLog;
use App\Models\ExcelHeader;
use App\Models\ExcelRow;
use App\Models\Supplier;
use App\Support\Concerns\ScopesToAssignedBuyers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class BookingController extends Controller
{
    use ScopesToAssignedBuyers;

    protected function bookingRoutePrefix(): string
    {
        return 'supply_chain.bookings';
    }

    protected function bookingRouteName(string $action): string
    {
        return $this->bookingRoutePrefix() . '.' . $action;
    }

    protected function bookingRoute(string $action, mixed $parameters = []): string
    {
        return route($this->bookingRouteName($action), $parameters);
    }

    protected function canControlPo(): bool
    {
        return false;
    }

    /**
     * May this user revise (re-generate) this PO: Admin always, and the Supply
     * Chain users Admin authorized on it (PoRevisionAccess). Editing, completing
     * and the like stay with canControlPo().
     */
    protected function canRevisePo(BookingPo $bookingPo): bool
    {
        return $this->canControlPo() || \App\Support\PoRevisionAccess::allows($bookingPo, auth()->user());
    }
    public function index(Request $request)
    {
        [$pendingRows, $generatedPos, $filterOptions] = $this->indexData($request);

        $drafts = auth()->id()
            ? \App\Models\BookingDraft::where('user_id', auth()->id())->whereNotNull('row_ids')->latest('updated_at')->limit(50)->get()
            : collect();

        $orderedRows = $this->alreadyOrderedRows($this->requestedRowIds($request));

        return view('supply-chain.bookings.index', compact('pendingRows', 'generatedPos', 'filterOptions', 'drafts', 'orderedRows'));
    }

    public function data(Request $request)
    {
        [$pendingRows, $generatedPos] = $this->indexData($request, false);

        return response()->json([
            'rows_html' => view('supply-chain.bookings.partials.rows', compact('pendingRows'))->render(),
            'pagination_html' => view('supply-chain.bookings.partials.pagination', compact('pendingRows'))->render(),
            'pending_total' => $pendingRows->total(),
            'recent_total' => $generatedPos->count(),
        ]);
    }

    /** Keys a saved draft may carry; anything else is dropped. */
    private const DRAFT_KEYS = ['booking', 'notes', 'common_instruction_ids', 'save_suggestion', 'item_uom', 'excluded_rows', 'highlight_rows', 'manual_po_no', 'scope_rows'];

    public function saveDraft(Request $request)
    {
        $data = $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:200'],
            'rows.*' => ['integer'],
            'payload' => ['nullable', 'array'],
        ]);

        foreach (ExcelRow::with('excelFile')->whereIn('id', $data['rows'])->get() as $row) {
            $this->assertBuyerAccessForRow($row);
        }

        $payload = \Illuminate\Support\Arr::only($data['payload'] ?? [], self::DRAFT_KEYS);

        if (strlen(json_encode($payload)) > 200000) {
            return response()->json(['success' => false, 'message' => 'This draft is too large to save.'], 422);
        }

        $sample = ExcelRow::with(['cells.header'])->whereIn('id', $data['rows'])->orderBy('id')->first();
        $label = $sample
            ? collect([$this->valueFor($sample, 'vendor'), $this->valueFor($sample, 'buyer'), $this->valueFor($sample, 'style')])
                ->map(fn ($v) => trim((string) $v))->filter()->implode(' / ')
            : '';

        \App\Models\BookingDraft::updateOrCreate(
            ['user_id' => auth()->id(), 'draft_key' => \App\Models\BookingDraft::keyFor($data['rows'])],
            ['payload' => $payload, 'row_ids' => array_values(array_unique(array_map('intval', $data['rows']))), 'label' => mb_substr($label, 0, 250)]
        );

        return response()->json(['success' => true, 'message' => 'Draft saved. Open the same booking later to continue.']);
    }

    public function discardDraft(Request $request)
    {
        $data = $request->validate(['rows' => ['required', 'array', 'min:1'], 'rows.*' => ['integer']]);
        \App\Models\BookingDraft::forget(auth()->id(), $data['rows']);

        return response()->json(['success' => true, 'message' => 'Draft discarded.']);
    }

    /**
     * Lay a saved draft over a preview request that carries no edits of its own.
     * Returns the draft (for the "draft saved" banner) or null.
     */
    protected function mergeDraftIntoRequest(Request $request, array $rowIds): ?\App\Models\BookingDraft
    {
        if ($request->boolean('ignore_draft') || $this->requestHasBookingEdits($request) || $request->has('excluded_rows')) {
            return null;
        }

        $draft = \App\Models\BookingDraft::forUser(auth()->id(), $rowIds);

        if (! $draft) {
            return null;
        }

        // A draft remembers which filtered rows it was made for (scope_rows). If the user is now
        // looking at a different filter, the draft is NOT laid over it: it would bring back the old
        // style/colour set (the whole group) on top of what they just filtered. Compared as sets.
        $ids = fn ($v) => collect((array) $v)->map(fn ($id) => (int) $id)->filter()->unique()->sort()->values()->all();
        $nowScope = $ids($request->input('scope_rows', []));
        $draftScope = $ids(((array) $draft->payload)['scope_rows'] ?? []);

        if ($nowScope !== $draftScope) {
            return null;
        }

        $request->merge(\Illuminate\Support\Arr::only((array) $draft->payload, self::DRAFT_KEYS));

        return $draft;
    }

    public function preview(Request $request, ExcelRow $excelRow)
    {
        $draftRows = [$excelRow->id];
        $draft = $this->mergeDraftIntoRequest($request, $draftRows);

        try {
            [$bookingPo, $bookingData, $groupRows] = $this->previewBookingForRow($excelRow, $request);
        } catch (\App\Exceptions\NothingToBookException $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }

        // "Save & Preview": show the user's unsaved edits on the preview, without making a PO.
        $edited = ! $bookingPo->exists && $this->requestHasBookingEdits($request);
        if (filled($request->input('manual_po_no'))) {
            $bookingData['manual_po_no'] = trim((string) $request->input('manual_po_no'));
            $edited = $edited || $draft !== null;
        }
        if ($edited) {
            $validated = $this->validateBookingEditRequest($request);
            $bookingData = $this->applyEditsToPreviewData($bookingPo, $bookingData, $validated);
            $this->persistPreviewEdits($request, $bookingPo, $bookingData, $validated);
        }

        $previewMode = ! $bookingPo->exists;
        $editPanelOpen = $edited;
        $generateUrl = $previewMode ? $this->bookingRoute('generate', $excelRow) : null;

        $instructionOptions = $this->bookingInstructionOptions($bookingPo, $bookingData);
        $deliveryDestinationOptions = $this->deliveryDestinationOptions();

        return response()->json([
            'success' => true,
            'message' => 'Booking format preview ready. PO number has not been created yet.',
            'group_rows' => $groupRows->count(),
            'preview_html' => view('supply-chain.bookings.partials.preview', compact('bookingPo', 'bookingData', 'previewMode', 'generateUrl', 'instructionOptions', 'deliveryDestinationOptions', 'editPanelOpen', 'draft', 'draftRows'))->render(),
        ]);
    }

    public function bulkPreview(Request $request)
    {
        $rowIds = collect($request->input('rows', []))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->take(50)
            ->values();

        if ($rowIds->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Please select at least one pending order.',
            ], 422);
        }

        $rows = ExcelRow::query()
            ->whereIn('id', $rowIds)
            ->with(['excelFile', 'cells.header', 'bookingPo'])
            ->get();

        $seenGroups = [];
        $previewHtml = '';
        $previewCount = 0;
        $nothingToBook = 0;
        // Instruction options are resolved per booking inside the loop, not once
        // up here: a bulk preview can span several buyers, and one shared list
        // would hand every PO in the batch the first buyer's clauses. The
        // destination list carries no buyer scope, so it stays hoisted.
        $deliveryDestinationOptions = $this->deliveryDestinationOptions();

        foreach ($rows as $row) {
            $rowData = $this->extractRowData($row);
            $groupKey = $this->bookingGroupKey($rowData) ?: 'row-' . $row->id;

            if (isset($seenGroups[$groupKey])) {
                continue;
            }

            $seenGroups[$groupKey] = true;
            try {
                [$bookingPo, $bookingData, $groupRows] = $this->previewBookingForRow($row);
            } catch (\App\Exceptions\NothingToBookException $exception) {
                $nothingToBook++;
                continue;
            }
            $previewMode = ! $bookingPo->exists;
            $generateUrl = $previewMode ? $this->bookingRoute('generate', $row) : null;
            $instructionOptions = $this->bookingInstructionOptions($bookingPo, $bookingData);
            $previewHtml .= view('supply-chain.bookings.partials.preview', compact('bookingPo', 'bookingData', 'previewMode', 'generateUrl', 'instructionOptions', 'deliveryDestinationOptions'))->render();
            $previewCount++;
        }

        if ($previewCount === 0 && $nothingToBook > 0) {
            return response()->json(['success' => false, 'message' => $this->nothingToBookMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => $previewCount . ' booking preview(s) ready. Click Generate PO inside each preview to create PO number.'
                . ($nothingToBook ? ' ' . $nothingToBook . ' order(s) with Materials to be Ordered = 0 were left out.' : ''),
            'preview_html' => $previewHtml,
        ]);
    }

    public function generate(Request $request, ExcelRow $excelRow)
    {
        // Optional gate: no PO for a style whose BOM is not approved (admin switch, off by default).
        if ($blocked = app(\App\Services\BomApprovals::class)->blockReason($excelRow)) {
            return $this->isAjaxRequest($request)
                ? response()->json(['success' => false, 'message' => $blocked], 422)
                : redirect()->route($this->bookingRouteName('index'))->with('warning', e($blocked));
        }

        $editData = $this->requestHasBookingEdits($request) ? $this->validateBookingEditRequest($request) : null;

        try {
            $bookingPo = $this->generateBookingForRow($excelRow, $editData, $request);
        } catch (\App\Exceptions\NothingToBookException $exception) {
            return $this->isAjaxRequest($request)
                ? response()->json(['success' => false, 'message' => $exception->getMessage()], 422)
                : redirect()->route($this->bookingRouteName('index'))->with('warning', e($exception->getMessage()));
        }

        $bookingPo = $this->syncBookingPoSourceControl($bookingPo, true);
        $bookingPo = $this->appendBookingGenerationHistory($bookingPo, 'generated');
        $this->markBookingPoCompleted($bookingPo);
        \App\Models\BookingDraft::forget(auth()->id(), [$excelRow->id]);

        $message = 'PO generated successfully: ' . $bookingPo->po_no . '. Booking completed and hidden from pending list.';

        if ($this->isAjaxRequest($request)) {
            $bookingData = $this->bookingData($bookingPo);

            return response()->json([
                'success' => true,
                'message' => $message,
                'po_no' => $bookingPo->po_no,
                'booking_po_id' => $bookingPo->id,
                'preview_html' => view('supply-chain.bookings.partials.preview', array_merge(
                    compact('bookingPo', 'bookingData'),
                    [
                        'previewMode' => false,
                        'generateUrl' => null,
                        'instructionOptions' => $this->bookingInstructionOptions($bookingPo, $bookingData),
                        'deliveryDestinationOptions' => $this->deliveryDestinationOptions(),
                        'bookingRoutePrefix' => $this->bookingRoutePrefix(),
                        'canControlPo' => $this->canControlPo(),
                    ]
                ))->render(),
            ]);
        }

        return redirect()
            ->route($this->bookingRouteName('index'))
            ->with('success', e($message));
    }


    public function regeneratePreview(Request $request, BookingPo $bookingPo)
    {
        $this->authorizeBookingPo($bookingPo);
        abort_if(! $this->canRevisePo($bookingPo), 403);
        $bookingPo->loadMissing(['excelFile', 'excelRow.cells.header', 'generatedBy']);
        $bookingPo = $this->refreshBookingPoQtyFromSource($bookingPo);
        $bookingPo = $this->syncBookingPoSourceControl($bookingPo);

        $bookingData = $this->bookingDataWithLatestSource($bookingPo);
        $bookingData['po_number'] = $bookingPo->po_no;
        $bookingData['revision_no'] = $this->bookingRevisionNo($bookingPo);

        return response()->json([
            'success' => true,
            'message' => 'Re-generate preview ready. Edit/change first, then click Re-generate PO to confirm.',
            'preview_html' => view('supply-chain.bookings.partials.preview', [
                'bookingPo' => $bookingPo,
                'bookingData' => $bookingData,
                'previewMode' => true,
                'regenerateMode' => true,
                'editPanelOpen' => true,
                'generateUrl' => $this->bookingRoute('regenerate', $bookingPo),
                'instructionOptions' => $this->bookingInstructionOptions($bookingPo, $bookingData),
                'deliveryDestinationOptions' => $this->deliveryDestinationOptions(),
                'bookingRoutePrefix' => $this->bookingRoutePrefix(),
                'canControlPo' => $this->canRevisePo($bookingPo),
            ])->render(),
        ]);
    }

    public function regenerate(Request $request, BookingPo $bookingPo)
    {
        $this->authorizeBookingPo($bookingPo);
        abort_if(! $this->canRevisePo($bookingPo), 403);
        $bookingPo = $this->syncBookingPoSourceControl($bookingPo);
        $beforeAudit = $this->bookingAuditSnapshot($bookingPo->booking_data ?: []);
        $validated = $this->requestHasBookingEdits($request) ? $this->validateBookingEditRequest($request) : null;

        if ($validated !== null) {
            $bookingPo = $this->applyLatestSourceDataToBookingPo($bookingPo);
            $bookingPo = $this->applyBookingEditDataToPo($bookingPo, $validated, $request);
        } else {
            $bookingPo = $this->applyLatestSourceDataToBookingPo($bookingPo);
        }

        $bookingPo = $this->incrementBookingRevision($bookingPo);
        $bookingPo = $this->syncBookingPoSourceControl($bookingPo, true);
        $bookingPo = $this->appendBookingGenerationHistory($bookingPo, 'regenerated', $beforeAudit);
        $bookingData = $this->bookingData($bookingPo);
        $message = 'PO re-generated successfully: ' . $bookingPo->po_no . ' (R-' . $this->bookingRevisionNo($bookingPo) . ').';

        if ($this->isAjaxRequest($request)) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'po_no' => $bookingPo->po_no,
                'revision_no' => $this->bookingRevisionNo($bookingPo),
                'preview_html' => view('supply-chain.bookings.partials.preview', [
                    'bookingPo' => $bookingPo,
                    'bookingData' => $bookingData,
                    'previewMode' => false,
                    'regenerateMode' => false,
                    'generateUrl' => null,
                    'instructionOptions' => $this->bookingInstructionOptions($bookingPo, $bookingData),
                    'deliveryDestinationOptions' => $this->deliveryDestinationOptions(),
                    'bookingRoutePrefix' => $this->bookingRoutePrefix(),
                    'canControlPo' => $this->canRevisePo($bookingPo),
                ])->render(),
            ]);
        }

        return redirect()
            ->route($this->bookingRouteName('show'), $bookingPo)
            ->with('success', $message);
    }

    public function bulkGenerate(Request $request)
    {
        $rowIds = collect($request->input('rows', []))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->take(200)
            ->values();

        if ($rowIds->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Please select at least one pending order.',
            ], 422);
        }

        $rows = ExcelRow::query()
            ->whereIn('id', $rowIds)
            ->with(['excelFile', 'cells.header', 'bookingPo'])
            ->get();

        foreach ($rows as $row) {
            if ($blocked = app(\App\Services\BomApprovals::class)->blockReason($row)) {
                return response()->json(['success' => false, 'message' => $blocked], 422);
            }
        }

        $generated = [];
        $seenGroups = [];
        $previewPo = null;
        $skippedNoQty = 0;

        foreach ($rows as $row) {
            $rowData = $this->extractRowData($row);
            $groupKey = $this->bookingGroupKey($rowData) ?: 'row-' . $row->id;

            if (isset($seenGroups[$groupKey])) {
                continue;
            }

            $seenGroups[$groupKey] = true;
            try {
                $po = $this->generateBookingForRow($row);
            } catch (\App\Exceptions\NothingToBookException $exception) {
                $skippedNoQty++;
                continue;
            }
            $po = $this->syncBookingPoSourceControl($po, true);
            $po = $this->appendBookingGenerationHistory($po, 'generated');
            $this->markBookingPoCompleted($po);
            $generated[] = $po->po_no;
            $previewPo ??= $po;
        }

        if (empty($generated) && $skippedNoQty > 0) {
            return response()->json(['success' => false, 'message' => $this->nothingToBookMessage()], 422);
        }

        $message = count($generated) . ' booking group(s) PO generated and completed successfully.'
            . ($skippedNoQty ? ' ' . $skippedNoQty . ' group(s) with Materials to be Ordered = 0 were left out.' : '');

        $previewHtml = '';
        if ($previewPo) {
            $bookingPo = $previewPo;
            $bookingData = $this->bookingData($bookingPo);
            $previewHtml = view('supply-chain.bookings.partials.preview', compact('bookingPo', 'bookingData'))->render();
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'po_nos' => $generated,
            'preview_html' => $previewHtml,
        ]);
    }

    /**
     * Combined preview for one or many selected pending orders.
     *
     * - One selected order keeps the existing single-order behavior unchanged.
     * - Multiple selected orders are combined into one preview that will
     *   generate a single PO number for the whole selected batch.
     */
    public function batchPreview(Request $request)
    {
        $rowIds = $this->normalizeSelectedRowIds($request->input('rows', []));

        if ($rowIds->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Please select at least one pending order.',
            ], 422);
        }

        // Single order -> reuse the existing single preview formula as-is.
        if ($rowIds->count() === 1) {
            $row = ExcelRow::query()
                ->with(['excelFile', 'cells.header', 'bookingPo'])
                ->find($rowIds->first());

            if (! $row) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unable to generate PO. Please check selected orders and try again.',
                ], 422);
            }

            return $this->preview($request, $row);
        }

        try {
            $rows = $this->collectBatchRows($rowIds);
        } catch (\RuntimeException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 422);
        }

        // Lines with nothing to order are not booked.
        $draftRows = $rowIds->all();
        $draft = $this->mergeDraftIntoRequest($request, $draftRows);
        $excludedIds = $this->excludedRowIds($request);
        $allBatchRows = $rows;
        [$rows, $zeroSkipped] = $this->bookableRows($rows, $excludedIds);

        if ($rows->isEmpty()) {
            return response()->json(['success' => false, 'message' => $this->nothingToBookMessage()], 422);
        }

        $lineData = $this->lineDataForRows($rows);

        if (empty($lineData)) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to generate PO. Please check selected orders and try again.',
            ], 422);
        }

        $primaryRow = $rows->first();
        $primaryData = $this->extractRowData($primaryRow);
        $totalQty = collect($lineData)->sum(fn (array $data) => (float) ($this->numericValue($data['qty'] ?? null) ?? 0));

        $bookingPo = new BookingPo([
            'excel_file_id' => $primaryRow->excel_file_id,
            'excel_row_id' => $primaryRow->id,
            'po_no' => '[Generate after preview]',
            'buyer_code' => $this->makeCode($primaryData['buyer_name'] ?? '', 2),
            'season_code' => $this->makeSeasonCode($primaryData['season_name'] ?? ''),
            'buyer_name' => $primaryData['buyer_name'] ?? null,
            'season_name' => $primaryData['season_name'] ?? null,
            'ihod' => $primaryData['ihod'] ?? null,
            'vendor_name' => $primaryData['vendor_name'] ?? null,
            'style_name' => $primaryData['style_name'] ?? null,
            'item_name' => $primaryData['item_name'] ?? null,
            'qty' => $totalQty ?: $this->numericValue($primaryData['qty'] ?? null),
            'uom' => $primaryData['uom'] ?? null,
            'item_type' => $primaryData['item_type'] ?? null,
            'description' => $primaryData['description'] ?? null,
            'color' => $primaryData['color'] ?? null,
            'size_width' => $primaryData['size_width'] ?? null,
            'supplier_article' => $primaryData['supplier_article'] ?? null,
            'consumption' => $this->numericValue($primaryData['consumption'] ?? null),
            'remarks' => $primaryData['remarks'] ?? null,
            'status' => 'preview',
            'generated_by' => auth()->id(),
            'generated_at' => now(),
        ]);

        $bookingData = $this->defaultBookingData($bookingPo, $lineData);
        $bookingData['po_number'] = 'Will be generated after confirmation';
        $bookingData['zero_qty_skipped'] = $zeroSkipped;
        $bookingData['excluded_rows'] = $excludedIds;
        $this->attachPanelLines($bookingData, $bookingPo, $allBatchRows, $lineData, $excludedIds);

        $edited = $this->requestHasBookingEdits($request);
        if (filled($request->input('manual_po_no'))) {
            $bookingData['manual_po_no'] = trim((string) $request->input('manual_po_no'));
            $edited = $edited || $draft !== null;
        }
        if ($edited) {
            $validated = $this->validateBookingEditRequest($request);
            $bookingData = $this->applyEditsToPreviewData($bookingPo, $bookingData, $validated);
            $this->persistPreviewEdits($request, $bookingPo, $bookingData, $validated);
        }

        $selectedOrderCount = $rowIds->count();

        return response()->json([
            'success' => true,
            'message' => 'Selected orders combined. One PO number will be generated for all selected orders.',
            'multiple' => true,
            'selected_count' => $selectedOrderCount,
            'preview_html' => view('supply-chain.bookings.partials.preview', [
                'bookingPo' => $bookingPo,
                'bookingData' => $bookingData,
                'previewMode' => true,
                'editPanelOpen' => $edited,
                'draft' => $draft,
                'draftRows' => $draftRows,
                'generateUrl' => $this->bookingRoute('batch_generate'),
                'instructionOptions' => $this->bookingInstructionOptions($bookingPo, $bookingData),
                'deliveryDestinationOptions' => $this->deliveryDestinationOptions(),
                'batchMode' => true,
                'batchRowIds' => $rowIds->all(),
                'selectedOrderCount' => $selectedOrderCount,
            ])->render(),
        ]);
    }

    /**
     * Generate a single PO number for many selected orders inside one safe transaction.
     *
     * One selected order is delegated to the existing single-order generate formula.
     */
    public function batchGenerate(Request $request)
    {
        $rowIds = $this->normalizeSelectedRowIds($request->input('rows', []));

        if ($rowIds->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Please select at least one pending order.',
            ], 422);
        }

        // Single order -> reuse the existing single generate formula as-is.
        if ($rowIds->count() === 1) {
            $row = ExcelRow::query()->find($rowIds->first());

            if (! $row) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unable to generate PO. Please check selected orders and try again.',
                ], 422);
            }

            return $this->generate($request, $row);
        }

        $editData = $this->requestHasBookingEdits($request) ? $this->validateBookingEditRequest($request) : null;

        try {
            $bookingPo = DB::transaction(function () use ($rowIds, $editData, $request) {
                $rows = $this->collectBatchRows($rowIds);

                $lockedRows = ExcelRow::query()
                    ->whereIn('id', $rows->pluck('id')->all())
                    ->lockForUpdate()
                    ->with(['excelFile', 'cells.header', 'bookingPo'])
                    ->get()
                    ->sortBy(fn (ExcelRow $row) => $rows->search(fn (ExcelRow $original) => $original->id === $row->id))
                    ->values();

                // Re-validate under lock so no row was generated by a parallel request.
                foreach ($lockedRows as $row) {
                    if ($row->bookingPo) {
                        throw new \RuntimeException('Some selected orders already have PO generated.');
                    }
                }

                // Zero-quantity lines and lines the user removed in the preview stay off the PO
                // and stay pending.
                [$lockedRows] = $this->bookableRows($lockedRows, $this->excludedRowIds($request));

                if ($lockedRows->isEmpty()) {
                    throw new \App\Exceptions\NothingToBookException($this->nothingToBookMessage());
                }

                $primaryRow = $lockedRows->first();
                $primaryData = $this->extractRowData($primaryRow);

                $buyerCode = $this->makeCode($primaryData['buyer_name'] ?? '', 2);
                $seasonCode = $this->makeSeasonCode($primaryData['season_name'] ?? '');
                $generatedAt = now();
                $poNo = $this->resolvePoNo($request, $buyerCode, $seasonCode);

                $lineData = $this->lineDataForRows($lockedRows);

                if (empty($lineData)) {
                    $lineData = [['row_id' => $primaryRow->id] + $primaryData];
                }

                $totalQty = collect($lineData)->sum(fn (array $data) => (float) ($this->numericValue($data['qty'] ?? null) ?? 0));

                $bookingPo = BookingPo::create([
                    'excel_file_id' => $primaryRow->excel_file_id,
                    'excel_row_id' => $primaryRow->id,
                    'po_no' => $poNo,
                    'buyer_code' => $buyerCode,
                    'season_code' => $seasonCode,
                    'buyer_name' => $primaryData['buyer_name'] ?? null,
                    'season_name' => $primaryData['season_name'] ?? null,
                    'ihod' => $primaryData['ihod'] ?? null,
                    'vendor_name' => $primaryData['vendor_name'] ?? null,
                    'style_name' => $primaryData['style_name'] ?? null,
                    'item_name' => $primaryData['item_name'] ?? null,
                    'qty' => $totalQty ?: $this->numericValue($primaryData['qty'] ?? null),
                    'uom' => $primaryData['uom'] ?? null,
                    'item_type' => $primaryData['item_type'] ?? null,
                    'description' => $primaryData['description'] ?? null,
                    'color' => $primaryData['color'] ?? null,
                    'size_width' => $primaryData['size_width'] ?? null,
                    'supplier_article' => $primaryData['supplier_article'] ?? null,
                    'consumption' => $this->numericValue($primaryData['consumption'] ?? null),
                    'remarks' => $primaryData['remarks'] ?? null,
                    'booking_data' => null,
                    'status' => 'applied',
                    'generated_by' => auth()->id(),
                    'generated_at' => $generatedAt,
                ]);

                $bookingPo->booking_data = $this->defaultBookingData($bookingPo, $lineData);
                $bookingPo->save();

                if ($editData !== null) {
                    $bookingPo = $this->applyBookingEditDataToPo($bookingPo, $editData, $request);
                }

                // Assign the same PO number to every selected related row.
                foreach ($lockedRows as $row) {
                    $this->syncPoToWorkspace($row, $poNo, $generatedAt);
                }
                $this->refreshWorkspaceStatus($lockedRows);

                return $bookingPo;
            });
        } catch (\RuntimeException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 422);
        }

        $bookingPo = $this->syncBookingPoSourceControl($bookingPo, true);
        $bookingPo = $this->appendBookingGenerationHistory($bookingPo, 'generated');
        $this->markBookingPoCompleted($bookingPo);
        \App\Models\BookingDraft::forget(auth()->id(), $rowIds->all());

        $bookingData = $this->bookingData($bookingPo);
        $message = 'PO generated successfully. One PO number has been assigned to all selected orders: ' . $bookingPo->po_no . '.';

        return response()->json([
            'success' => true,
            'message' => $message,
            'po_no' => $bookingPo->po_no,
            'booking_po_id' => $bookingPo->id,
            'preview_html' => view('supply-chain.bookings.partials.preview', array_merge(
                compact('bookingPo', 'bookingData'),
                [
                    'previewMode' => false,
                    'generateUrl' => null,
                    'instructionOptions' => $this->bookingInstructionOptions($bookingPo, $bookingData),
                    'deliveryDestinationOptions' => $this->deliveryDestinationOptions(),
                    'bookingRoutePrefix' => $this->bookingRoutePrefix(),
                    'canControlPo' => $this->canControlPo(),
                ]
            ))->render(),
        ]);
    }

    protected function normalizeSelectedRowIds($input): \Illuminate\Support\Collection
    {
        return collect(is_array($input) ? $input : [$input])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->take(200)
            ->values();
    }

    /**
     * Validate selected leader rows and expand them into one combinable batch.
     *
     * Throws a RuntimeException with a friendly message when the selection
     * is invalid, already generated, or spans more than one vendor/supplier.
     */
    protected function collectBatchRows(\Illuminate\Support\Collection $leaderIds): \Illuminate\Support\Collection
    {
        $leaders = ExcelRow::query()
            ->whereIn('id', $leaderIds->all())
            ->with(['excelFile', 'cells.header', 'bookingPo'])
            ->get();

        if ($leaders->count() !== $leaderIds->count()) {
            throw new \RuntimeException('Unable to generate PO. Please check selected orders and try again.');
        }

        foreach ($leaders as $leader) {
            if (! $leader->excelFile) {
                throw new \RuntimeException('Unable to generate PO. Please check selected orders and try again.');
            }

            if ($blocked = app(\App\Services\BomApprovals::class)->blockReason($leader)) {
                throw new \RuntimeException($blocked);
            }

            if ($leader->bookingPo) {
                throw new \RuntimeException('Some selected orders already have PO generated.');
            }

            // Every leader is checked, not only the first: a batch is one PO
            // built from many rows, so one out-of-scope row in the selection
            // refuses the whole batch rather than being quietly dropped from it.
            $this->assertBuyerAccessForRow($leader);
        }

        // Keep the user-selected order and expand each selection to its pending group.
        $rows = collect();
        foreach ($leaderIds as $leaderId) {
            $leader = $leaders->firstWhere('id', $leaderId);
            if (! $leader) {
                continue;
            }

            $groupRows = $this->pendingRowsForSameBookingGroup($leader, $this->extractRowData($leader));
            if ($groupRows->isEmpty()) {
                $groupRows = collect([$leader]);
            }

            foreach ($groupRows as $row) {
                $rows->put($row->id, $row);
            }
        }

        $rows = $rows->values();

        if ($rows->isEmpty()) {
            throw new \RuntimeException('Unable to generate PO. Please check selected orders and try again.');
        }

        foreach ($rows as $row) {
            if ($row->bookingPo) {
                throw new \RuntimeException('Some selected orders already have PO generated.');
            }
        }

        // A PO is issued to a single supplier, so every selected order must share the same vendor.
        $vendors = $rows
            ->map(fn (ExcelRow $row) => $this->normalize($this->extractRowData($row)['vendor_name'] ?? ''))
            ->filter(fn (string $vendor) => $vendor !== '')
            ->unique()
            ->values();

        if ($vendors->count() > 1) {
            throw new \RuntimeException('Selected orders cannot be combined because vendor/supplier is different.');
        }

        return $rows;
    }

    protected function bookingSourceControlFields(): array
    {
        return [
            'buyer_name' => 'Buyer',
            'season_name' => 'Season',
            'ihod' => 'IHOD',
            'vendor_name' => 'Vendor',
            'style_name' => 'Style',
            'item_name' => 'Item',
            'qty' => 'Booking Qty',
            'pp_qty' => 'PP Qty',
            'uom' => 'UOM',
            'item_type' => 'Item Type',
            'description' => 'Description',
            'color' => 'Color',
            'size' => 'Size',
            'width' => 'Width',
            'size_width' => 'Size / Width',
            'supplier_article' => 'Supplier Article',
            'consumption' => 'Consumption',
            'remarks' => 'Remarks',
        ];
    }

    protected function bookingSourceSnapshot(BookingPo $bookingPo): array
    {
        $bookingPo->loadMissing(['excelRow.cells.header']);

        if (! $bookingPo->excelRow) {
            return [];
        }

        $rowData = $this->extractRowData($bookingPo->excelRow);
        $snapshot = [];

        foreach ($this->bookingSourceControlFields() as $key => $label) {
            $snapshot[$key] = [
                'label' => $label,
                'value' => $this->normalizeSnapshotValue($rowData[$key] ?? null),
            ];
        }

        return $snapshot;
    }

    protected function normalizeSnapshotValue($value): string
    {
        if ($value === null) {
            return '';
        }

        return trim(preg_replace('/\s+/', ' ', (string) $value));
    }

    protected function bookingSourceSnapshotChanges(array $baseline, array $current): array
    {
        $changes = [];

        foreach ($this->bookingSourceControlFields() as $key => $label) {
            $before = $this->normalizeSnapshotValue($baseline[$key]['value'] ?? $baseline[$key] ?? null);
            $after = $this->normalizeSnapshotValue($current[$key]['value'] ?? $current[$key] ?? null);

            if ($before === $after) {
                continue;
            }

            $changes[] = [
                'key' => $key,
                'label' => $label,
                'before' => $before,
                'after' => $after,
            ];
        }

        return $changes;
    }

    /**
     * Re-check the booking POs built from the given BOM rows against their
     * stored baseline and return the ones now flagged as needing regeneration.
     *
     * Called when a Merchant saves the workspace, so Supply Chain hears about a
     * source change immediately instead of only when a PO screen is next opened.
     * It reuses the same snapshot comparison as every PO screen — nothing about
     * what counts as a change is decided here.
     */
    public function refreshSourceControlForRows(array $rowIds): \Illuminate\Support\Collection
    {
        if ($rowIds === []) {
            return collect();
        }

        return BookingPo::whereIn('excel_row_id', $rowIds)
            ->get()
            ->map(fn (BookingPo $po) => $this->syncBookingPoSourceControl($po))
            ->filter(fn (BookingPo $po) => $po->needs_regenerate)
            ->values();
    }

    protected function syncBookingPoSourceControl(BookingPo $bookingPo, bool $resetBaseline = false): BookingPo
    {
        $bookingPo = $bookingPo->fresh(['excelRow.cells.header', 'generatedBy', 'completedBy']) ?: $bookingPo;
        $data = $bookingPo->booking_data ?: [];
        $currentSnapshot = $this->bookingSourceSnapshot($bookingPo);

        if (empty($currentSnapshot)) {
            return $bookingPo;
        }

        if ($resetBaseline || empty($data['source_snapshot']) || ! is_array($data['source_snapshot'])) {
            $data['source_snapshot'] = $currentSnapshot;
            $data['source_current_snapshot'] = $currentSnapshot;
            $data['source_change_log'] = [];
            $data['source_changed_at'] = null;
            $data['needs_regenerate'] = false;
        } else {
            $changes = $this->bookingSourceSnapshotChanges($data['source_snapshot'], $currentSnapshot);
            $data['source_current_snapshot'] = $currentSnapshot;
            $data['source_change_log'] = $changes;
            $data['source_changed_at'] = ! empty($changes) ? now()->format('Y-m-d H:i:s') : null;
            $data['needs_regenerate'] = ! empty($changes);
        }

        $bookingPo->booking_data = $data;
        $bookingPo->save();

        return $bookingPo->fresh(['excelRow.cells.header', 'generatedBy', 'completedBy']) ?: $bookingPo;
    }

    protected function bookingAuditSnapshot(array $bookingData): array
    {
        $snapshot = [];
        $scalarLabels = [
            'to' => 'Vendor / To',
            'attn' => 'Attention',
            'email' => 'Email',
            'address' => 'Supplier Address',
            'date' => 'Date',
            'required_ex_mill' => 'Required Ex-mill',
            'buyer' => 'Buyer',
            'season' => 'Season',
            'from' => 'From',
            'po_number' => 'PO Number',
            'supplier' => 'Supplier',
            'incoterm' => 'Incoterm',
            'item_type' => 'Item Type',
            'ship_mode' => 'Ship Mode',
            'order_style_no' => 'Style No',
            'tolerance' => 'Tolerance',
            'consignee' => 'Consignee',
            'delivery_destination_name' => 'Delivery Destination',
            'delivery_destination_details' => 'Delivery Details',
            'best_regards' => 'Best Regards',
        ];

        foreach ($scalarLabels as $key => $label) {
            $snapshot[$key] = [
                'label' => $label,
                'value' => $this->normalizeSnapshotValue($bookingData[$key] ?? null),
            ];
        }

        foreach (($bookingData['items'] ?? []) as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            foreach ([
                'style_order' => 'Style',
                'item_name' => 'Item',
                'description' => 'Description',
                'color' => 'Color',
                'size' => 'Size',
                'width' => 'Width',
                'supplier_article' => 'Supplier Article',
                'booking_qty' => 'Booking Qty',
                'pp_qty' => 'PP Qty',
                'uom' => 'UOM',
                'remarks' => 'Remarks',
            ] as $key => $label) {
                $snapshot['items.' . ($index + 1) . '.' . $key] = [
                    'label' => 'Line ' . ($index + 1) . ' ' . $label,
                    'value' => $this->normalizeSnapshotValue($item[$key] ?? null),
                ];
            }
        }

        return $snapshot;
    }

    protected function bookingAuditChanges(array $before, array $after): array
    {
        $keys = collect(array_keys($before))->merge(array_keys($after))->unique()->values()->all();
        $changes = [];

        foreach ($keys as $key) {
            $beforeValue = $this->normalizeSnapshotValue($before[$key]['value'] ?? null);
            $afterValue = $this->normalizeSnapshotValue($after[$key]['value'] ?? null);

            if ($beforeValue === $afterValue) {
                continue;
            }

            $changes[] = [
                'key' => $key,
                'label' => $after[$key]['label'] ?? $before[$key]['label'] ?? Str::headline(str_replace('.', ' ', $key)),
                'before' => $beforeValue,
                'after' => $afterValue,
            ];
        }

        return $changes;
    }

    protected function appendBookingGenerationHistory(BookingPo $bookingPo, string $action, ?array $beforeAudit = null): BookingPo
    {
        $bookingPo = $bookingPo->fresh(['generatedBy', 'completedBy']) ?: $bookingPo;
        $data = $bookingPo->booking_data ?: [];
        $afterAudit = $this->bookingAuditSnapshot($data);
        $history = collect($data['generation_history'] ?? []);

        if ($action === 'generated' && $history->contains(fn ($entry) => ($entry['action'] ?? '') === 'generated')) {
            return $bookingPo;
        }

        $history->push([
            'action' => $action,
            'revision_no' => $this->bookingRevisionNo($bookingPo),
            'po_no' => $bookingPo->po_no,
            'changed_by' => auth()->id(),
            'changed_by_name' => optional(auth()->user())->name,
            'changed_at' => now()->format('Y-m-d H:i:s'),
            'changes' => $beforeAudit ? $this->bookingAuditChanges($beforeAudit, $afterAudit) : [],
            'source_changes' => $data['source_change_log'] ?? [],
        ]);

        $data['generation_history'] = $history->take(-25)->values()->all();
        $bookingPo->booking_data = $data;
        $bookingPo->save();

        return $bookingPo->fresh(['excelRow.cells.header', 'generatedBy', 'completedBy']) ?: $bookingPo;
    }


    protected function bookingRevisionNo(BookingPo $bookingPo): int
    {
        $data = $bookingPo->booking_data ?: [];
        return max(0, (int) ($data['revision_no'] ?? 0));
    }

    protected function incrementBookingRevision(BookingPo $bookingPo): BookingPo
    {
        $bookingPo = $bookingPo->fresh() ?: $bookingPo;
        $data = $bookingPo->booking_data ?: [];
        $data['revision_no'] = $this->bookingRevisionNo($bookingPo) + 1;
        $data['po_number'] = $bookingPo->po_no;
        $data['needs_regenerate'] = false;

        $bookingPo->booking_data = $data;
        $bookingPo->generated_at = now();
        $bookingPo->generated_by = auth()->id() ?: $bookingPo->generated_by;
        if (($bookingPo->status ?? null) !== 'completed') {
            $bookingPo->status = 'completed';
            $bookingPo->completed_at = $bookingPo->completed_at ?: now();
            $bookingPo->completed_by = $bookingPo->completed_by ?: auth()->id();
        }
        $bookingPo->save();

        return $bookingPo->fresh() ?: $bookingPo;
    }

    protected function markBookingPoCompleted(BookingPo $bookingPo): void
    {
        if (($bookingPo->status ?? null) === 'completed') {
            return;
        }

        $bookingPo->update([
            'status' => 'completed',
            'completed_at' => now(),
            'completed_by' => auth()->id(),
        ]);
    }

    public function complete(Request $request, BookingPo $bookingPo)
    {
        $this->authorizeBookingPo($bookingPo);
        abort_if(! $this->canControlPo(), 403);

        $bookingPo->update([
            'status' => 'completed',
            'completed_at' => now(),
            'completed_by' => auth()->id(),
        ]);

        $message = 'Booking confirmed complete. Order hidden from pending table.';

        if ($this->isAjaxRequest($request)) {
            return response()->json([
                'success' => true,
                'message' => $message,
            ]);
        }

        return redirect()
            ->route($this->bookingRouteName('index'))
            ->with('success', $message);
    }

    public function bulkComplete(Request $request)
    {
        abort_if(! $this->canControlPo(), 403);
        $poIds = collect($request->input('booking_pos', []))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->take(200)
            ->values();

        if ($poIds->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Please select at least one PO applied order.',
            ], 422);
        }

        // Refuse the whole request when the selection reaches past this user's
        // buyers. Completing the in-scope subset silently would report a
        // success count the user cannot reconcile with what they ticked.
        $this->assertBuyerAccessForBookingPoIds($poIds->all());

        $updated = BookingPo::query()
            ->whereIn('id', $poIds)
            ->where(function ($query) {
                $query->whereNull('status')->orWhere('status', '!=', 'completed');
            })
            ->update([
                'status' => 'completed',
                'completed_at' => now(),
                'completed_by' => auth()->id(),
                'updated_at' => now(),
            ]);

        return response()->json([
            'success' => true,
            'message' => $updated . ' booking order(s) confirmed complete and hidden from pending table.',
        ]);
    }

    /**
     * Refuse a bulk action naming any PO outside this user's buyer access.
     *
     * One query rather than one per id, and it runs at all only for a confined
     * user — everyone else returns on the isBuyerConfined() line before a
     * single PO is loaded.
     *
     * @param  list<int>  $poIds
     */
    protected function assertBuyerAccessForBookingPoIds(array $poIds): void
    {
        if ($poIds === [] || ! auth()->user()?->isBuyerConfined()) {
            return;
        }

        BookingPo::query()
            ->whereIn('id', $poIds)
            ->with('excelFile')
            ->get()
            ->each(fn (BookingPo $po) => $this->assertBuyerAccess($this->buyerIdForBookingPo($po)));
    }

    public function show(BookingPo $bookingPo)
    {
        $this->authorizeBookingPo($bookingPo);
        $bookingPo->loadMissing(['excelFile', 'excelRow.cells.header', 'generatedBy']);
        $bookingPo = $this->syncBookingPoSourceControl($bookingPo);

        $bookingData = $this->bookingData($bookingPo);
        $instructionOptions = $this->bookingInstructionOptions($bookingPo, $bookingData);
        $deliveryDestinationOptions = $this->deliveryDestinationOptions();
        $emailDefaults = $this->bookingEmailDefaults($bookingPo, $bookingData);
        $emailLogs = EmailLog::where('booking_po_id', $bookingPo->id)
            ->with('sentBy')
            ->latest('id')
            ->get();

        // Admin, or a Supply Chain user Admin authorized on this PO: shows the Re-generate button.
        $canRevisePo = $this->canRevisePo($bookingPo);

        return view('supply-chain.bookings.show', compact('bookingPo', 'bookingData', 'instructionOptions', 'deliveryDestinationOptions', 'emailDefaults', 'emailLogs', 'canRevisePo'));
    }

    /**
     * Email the generated PO Booking to the supplier with the booking PDF
     * attached. The send is logged for management visibility; failures are
     * recorded without breaking the page.
     */
    public function sendEmail(Request $request, BookingPo $bookingPo)
    {
        $this->authorizeBookingPo($bookingPo);

        $validated = $request->validate([
            'to' => ['required', 'string', 'max:2000'],
            'cc' => ['nullable', 'string', 'max:2000'],
            'from' => ['nullable', 'email', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:20000'],
        ]);

        $to = $this->parseEmailList($validated['to']);
        $cc = $this->parseEmailList($validated['cc'] ?? '');
        $replyTo = $validated['from'] ?? null;

        if (empty($to)) {
            return back()->with('error', 'Please enter at least one valid recipient email address.');
        }

        $pdfData = null;
        if (class_exists('Barryvdh\\DomPDF\\Facade\\Pdf')) {
            $pdfData = $this->buildBookingPdf($bookingPo)->output();
        }
        $pdfName = $bookingPo->po_no . '_booking_format.pdf';

        $status = 'sent';
        $error = null;

        try {
            $mail = new PoBookingMail($validated['subject'], $validated['body'], $pdfData, $pdfName, $replyTo);
            Mail::to($to)->cc($cc)->send($mail);
        } catch (\Throwable $e) {
            $status = 'failed';
            $error = $e->getMessage();
            Log::error('PO Booking email failed: ' . $e->getMessage(), ['booking_po_id' => $bookingPo->id]);
        }

        EmailLog::create([
            'booking_po_id' => $bookingPo->id,
            'recipients' => implode(', ', $to),
            'cc' => $cc ? implode(', ', $cc) : null,
            'subject' => $validated['subject'],
            'body' => $validated['body'],
            'sent_by' => auth()->id(),
            'status' => $status,
            'error' => $error,
        ]);

        if ($status === 'sent') {
            return back()->with('success', 'Email sent successfully to ' . implode(', ', $to) . '.');
        }

        return back()->with('error', 'Email could not be sent. Please check the mail (SMTP) configuration and try again.');
    }

    /**
     * Build the PO Booking PDF (same view/format as the Download PDF action).
     */
    protected function buildBookingPdf(BookingPo $bookingPo)
    {
        return \Barryvdh\DomPDF\Facade\Pdf::loadView('supply-chain.bookings.print', [
            'bookingPo' => $bookingPo,
            'bookingData' => $this->bookingData($bookingPo),
            'autoPrint' => false,
            'isPdf' => true,
        ])->setPaper('a4', 'portrait');
    }

    /**
     * Pre-filled subject/body/recipients for the "Email to Supplier" form,
     * using the admin "po_booking" template with placeholders replaced.
     *
     * @param array<string, mixed> $bookingData
     * @return array{to: string, cc: string, from: string, subject: string, body: string}
     */
    protected function bookingEmailDefaults(BookingPo $bookingPo, array $bookingData): array
    {
        $template = EmailTemplate::forType('po_booking');
        $body = $template->body ?? '<p>Please find attached PO Booking {{po_number}}.</p>';

        $supplierEmail = trim((string) ($bookingData['email'] ?? ''));
        if ($supplierEmail === '' || ! filter_var($supplierEmail, FILTER_VALIDATE_EMAIL)) {
            $supplierEmail = '';
        }

        $placeholders = [
            'supplier_name' => $bookingData['supplier'] ?? ($bookingPo->vendor_name ?: '-'),
            'po_number' => $bookingData['po_number'] ?? ($bookingPo->po_no ?: '-'),
            'buyer' => $bookingData['buyer'] ?? ($bookingPo->buyer_name ?: '-'),
            'style_no' => $bookingData['order_style_no'] ?? ($bookingPo->style_name ?: '-'),
            'season' => $bookingData['season'] ?? ($bookingPo->season_name ?: '-'),
            'date' => optional($bookingPo->generated_at ?: now())->dmy(),
            'sender_name' => $bookingData['from'] ?? (optional(auth()->user())->name ?: '-'),
            'company_name' => 'Humana Apparels Pvt. Ltd.',
        ];

        return [
            'to' => $supplierEmail,
            'cc' => $template->default_cc ?? '',
            'from' => auth()->user()?->email ?? '',
            'subject' => $this->bookingEmailSubject($bookingPo, $bookingData),
            'body' => EmailTemplate::render($body, $placeholders),
        ];
    }

    /**
     * Build the pre-filled PO Booking email subject in the fixed business
     * format: BUYER - SEASON - HUMANA - VENDOR - PO#{PO_NO} (uppercased).
     * This is only the default value; the sender can still edit it freely.
     *
     * @param array<string, mixed> $bookingData
     */
    protected function bookingEmailSubject(BookingPo $bookingPo, array $bookingData): string
    {
        $vendorName = $bookingPo->vendor_name ?: ($bookingData['supplier'] ?? '');

        $parts = array_filter([
            $bookingPo->buyer_name ?: ($bookingData['buyer'] ?? ''),
            $bookingPo->season_name ?: ($bookingData['season'] ?? ''),
            'HUMANA',
            $vendorName,
            $bookingPo->po_no ? 'PO#' . $bookingPo->po_no : '',
        ], fn ($part) => trim((string) $part) !== '');

        return strtoupper(implode(' - ', array_map(fn ($part) => trim((string) $part), $parts)));
    }

    /**
     * Parse a comma / semicolon / newline separated list into valid emails.
     *
     * @return array<int, string>
     */
    protected function parseEmailList(?string $raw): array
    {
        if (! $raw || trim($raw) === '') {
            return [];
        }

        return collect(preg_split('/[,;\r\n]+/', $raw))
            ->map(fn ($email) => trim($email))
            ->filter(fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL))
            ->unique()
            ->values()
            ->all();
    }

    public function update(Request $request, BookingPo $bookingPo)
    {
        $this->authorizeBookingPo($bookingPo);
        abort_if(! $this->canControlPo(), 403);

        $validated = $this->validateBookingEditRequest($request);
        $beforeAudit = $this->bookingAuditSnapshot($bookingPo->booking_data ?: []);
        $bookingPo = $this->applyBookingEditDataToPo($bookingPo, $validated, $request);
        $this->appendBookingGenerationHistory($bookingPo, 'updated', $beforeAudit);

        return redirect()
            ->route($this->bookingRouteName('show'), $bookingPo)
            ->with('success', 'Booking format updated successfully.');
    }

    public function print(BookingPo $bookingPo)
    {
        $this->authorizeBookingPo($bookingPo);

        $bookingData = $this->bookingData($bookingPo);
        $autoPrint = false;
        $isPdf = false;

        return view('supply-chain.bookings.print', compact('bookingPo', 'bookingData', 'autoPrint', 'isPdf'));
    }

    public function download(BookingPo $bookingPo)
    {
        $this->authorizeBookingPo($bookingPo);

        $bookingData = $this->bookingData($bookingPo);

        if (class_exists('Barryvdh\\DomPDF\\Facade\\Pdf')) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('supply-chain.bookings.print', [
                'bookingPo' => $bookingPo,
                'bookingData' => $bookingData,
                'autoPrint' => false,
                'isPdf' => true,
            ])->setPaper('a4', 'portrait');

            return $pdf->stream($bookingPo->po_no . '_booking_format.pdf');
        }

        $autoPrint = true;
        $isPdf = false;

        return view('supply-chain.bookings.print', compact('bookingPo', 'bookingData', 'autoPrint', 'isPdf'));
    }

    public function downloadExcel(BookingPo $bookingPo)
    {
        $this->authorizeBookingPo($bookingPo);

        $bookingData = $this->bookingData($bookingPo);
        $fileName = $bookingPo->po_no . '_booking_format.xls';

        return response()
            ->view('supply-chain.bookings.excel', compact('bookingPo', 'bookingData'))
            ->header('Content-Type', 'application/vnd.ms-excel; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="' . $fileName . '"')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    /**
     * Role first, then buyer.
     *
     * The nine {bookingPo} routes — show, update, complete, regenerate, print,
     * download, downloadExcel, sendEmail — all funnel through here, so the
     * buyer guard is stated once instead of nine times. A route-model-bound PO
     * belonging to another buyer is REFUSED, not merely missing from a list: a
     * hand-made request naming its id must not read or change it.
     *
     * A PO whose file is untagged, or that has no file at all, stays open to
     * everyone — the untagged rule the trait documents.
     *
     * PoGenerateControlController overrides this whole method with an
     * admin-only check, and an admin is never confined, so the Admin PO
     * Generate Control panel is untouched by any of this.
     */
    protected function authorizeBookingPo(BookingPo $bookingPo): void
    {
        abort_if(! auth()->user()?->hasRole('supply_chain'), 403);

        $this->assertBuyerAccess($this->buyerIdForBookingPo($bookingPo));
    }

    /** The buyer a PO belongs to, resolved through its BOM file. */
    protected function buyerIdForBookingPo(BookingPo $bookingPo): ?int
    {
        $bookingPo->loadMissing('excelFile');

        $buyerId = $bookingPo->excelFile?->buyer_id;

        return $buyerId === null ? null : (int) $buyerId;
    }

    /**
     * The buyer guard for the row-based half of this screen.
     *
     * PO Generate acts on BOM rows before any PO exists, so the {bookingPo}
     * guard above cannot reach preview or generate. Both funnel through
     * previewBookingForRow() and generateBookingForRow(), which is where this
     * is called from.
     *
     * NEVER matched on booking_pos.buyer_name. That column is free text copied
     * from a BOM cell a merchant can edit, so a gate reading it is a gate
     * anyone can walk through by typing. The file's buyer_id is the only
     * trustworthy answer.
     */
    protected function assertBuyerAccessForRow(ExcelRow $excelRow): void
    {
        $excelRow->loadMissing('excelFile');

        $buyerId = $excelRow->excelFile?->buyer_id;

        $this->assertBuyerAccess($buyerId === null ? null : (int) $buyerId);
    }

    protected function indexData(Request $request, bool $includeFilters = true): array
    {
        $pendingRowsQuery = $this->buildPendingRowsQuery($request);
        $this->applyCompletenessOrder($pendingRowsQuery);

        /*
         * One list row is one booking GROUP (see bookingGroupKey), so the list is
         * paged by group. It used to page 25 source rows and then merge them, which
         * showed a handful of rows per page next to a total that counted source
         * rows, and split one group across several pages.
         *
         * 25 by default, 50 or 100 on request. With the most complete rows first,
         * the pages a merchant works from are the early ones.
         */
        $pendingRows = $this->paginatePendingGroups($pendingRowsQuery, $request);

        $this->decoratePendingRows($pendingRows);
        $this->applyGroupFigures($pendingRows);

        $generatedPosQuery = BookingPo::query()
            ->with(['excelFile', 'excelRow.cells.header', 'generatedBy', 'completedBy']);

        // The pending list and the generated list are two halves of one screen;
        // scoping one and not the other would show a scoped user PO numbers for
        // buyers whose source rows they cannot see.
        $this->applyBuyerScope($generatedPosQuery);

        $generatedPos = $generatedPosQuery
            ->latest('id')
            ->take(50)
            ->get()
            ->map(function (BookingPo $po) {
                $po = $this->refreshBookingPoQtyFromSource($po);
                return $this->syncBookingPoSourceControl($po);
            });

        $filterOptions = [];
        if ($includeFilters) {
            $filterOptions = [
                'buyers' => $this->buyerFilterOptions(),
                'seasons' => $this->dropdownOptions('season'),
                'sap_codes' => $this->dropdownOptions('sap_code'),
                'vendors' => $this->dropdownOptions('vendor'),
                'styles' => $this->dropdownOptions('style'),
                'colors' => $this->dropdownOptions('material_color'),
                'gmts_colors' => $this->dropdownOptions('gmts_color'),
                'sizes' => $this->dropdownOptions('size'),
                'ihods' => $this->dropdownOptions('ihod'),
            ];
        }

        return [$pendingRows, $generatedPos, $filterOptions];
    }

    /** Rows per page the pending list offers. */
    public const PENDING_PAGE_SIZES = [25, 50, 100];

    /**
     * Page the pending list by booking group instead of by source row.
     *
     * Works in three light steps so a long list never loads every cell:
     *   1. the ids of every pending row, in the list's order
     *   2. each row's group key, read from only the five cells that make it
     *      (buyer, season, IHOD, vendor, SAP Code), a block of rows at a time
     *   3. the first row of each group stands for it; the page is a slice of those,
     *      loaded in full
     *
     * A row that already has a PO is its own entry, never merged, as before.
     *
     * @return \Illuminate\Pagination\LengthAwarePaginator<ExcelRow>
     */
    protected function paginatePendingGroups($query, Request $request): \Illuminate\Pagination\LengthAwarePaginator
    {
        $perPage = (int) $request->input('per_page');
        $perPage = in_array($perPage, self::PENDING_PAGE_SIZES, true) ? $perPage : self::PENDING_PAGE_SIZES[0];
        $page = max(1, (int) $request->input('page', 1));

        $ids = (clone $query)->pluck('id')->map(fn ($id) => (int) $id)->all();

        // The keyword box searches what the list SHOWS: buyer, season, vendor, SAP
        // Code, style, PO number and the item name the row displays. The query has
        // already narrowed by columns; this check is on the displayed values, so a
        // THREAD row whose material description mentions pocketing is not returned
        // for "pocketing".
        $keywordTerms = collect(preg_split('/\s+/', trim((string) $request->input('keyword'))))
            ->map(fn ($t) => mb_strtolower(trim((string) $t)))->filter()->take(5)->values()->all();
        $shownText = [];

        $keyHeaderIds = collect(array_merge(['buyer', 'season', 'ihod', 'vendor', 'sap_code', 'item', 'description'], $keywordTerms ? ['style', 'po_no'] : []))
            ->flatMap(fn ($group) => $this->headerIdsForGroup($group))->unique()->values()->all();

        $hasPo = [];
        $keyOf = [];

        foreach (array_chunk($ids, 400) as $chunk) {
            foreach (BookingPo::whereIn('excel_row_id', $chunk)->pluck('excel_row_id') as $rowId) {
                $hasPo[(int) $rowId] = true;
            }

            ExcelRow::query()
                ->whereIn('id', $chunk)
                ->with(['cells' => fn ($cells) => $cells->whereIn('header_id', $keyHeaderIds ?: [0])->with('header')])
                ->get(['id'])
                ->each(function (ExcelRow $row) use (&$keyOf, $hasPo, $keywordTerms, &$shownText) {
                    if ($keywordTerms) {
                        $shownText[$row->id] = mb_strtolower(implode(' | ', array_filter(array_map(
                            fn ($group) => (string) $this->valueFor($row, $group),
                            ['buyer', 'season', 'vendor', 'sap_code', 'item', 'style', 'po_no']
                        ))));
                    }

                    $key = isset($hasPo[$row->id]) ? '' : $this->bookingGroupKey([
                        'buyer_name' => $this->valueFor($row, 'buyer'),
                        'season_name' => $this->valueFor($row, 'season'),
                        'ihod' => $this->valueFor($row, 'ihod'),
                        'vendor_name' => $this->valueFor($row, 'vendor'),
                        'sap_code' => $this->valueFor($row, 'sap_code'),
                        'item_name' => $this->valueFor($row, 'item'),
                        'description' => $this->valueFor($row, 'description'),
                    ]);
                    $keyOf[$row->id] = $key;
                });
        }

        if ($keywordTerms) {
            $ids = array_values(array_filter($ids, function ($id) use ($keywordTerms, $shownText) {
                $text = $shownText[$id] ?? '';

                foreach ($keywordTerms as $term) {
                    if (! str_contains($text, $term)) {
                        return false;
                    }
                }

                return true;
            }));
        }

        // Group members by key, in list order; the first member leads the group.
        $groups = [];
        foreach ($ids as $id) {
            $key = ($keyOf[$id] ?? '') === '' ? 'row|' . $id : $keyOf[$id];
            $groups[$key][] = $id;
        }
        $groups = array_values($groups);

        $slice = array_slice($groups, ($page - 1) * $perPage, $perPage);
        $leaderIds = array_map(fn (array $members) => $members[0], $slice);

        $rows = ExcelRow::query()
            ->with(['excelFile', 'cells.header', 'bookingPo'])
            ->whereIn('id', $leaderIds ?: [0])
            ->get()
            ->keyBy('id');

        $ordered = collect($slice)->map(function (array $members) use ($rows) {
            $row = $rows->get($members[0]);
            if ($row) {
                $row->booking_member_ids = $members;
            }

            return $row;
        })->filter()->values();

        return (new \Illuminate\Pagination\LengthAwarePaginator($ordered, count($groups), $perPage, $page, [
            'path' => \Illuminate\Pagination\Paginator::resolveCurrentPath(),
        ]))->withQueryString();
    }

    /**
     * Totals for each group on the page: how many source rows it holds, its items
     * and its quantity.
     *
     * The quantity is bookingQtyValueFor() of every member, the same figure the
     * booking preview and the PO use: the stored Materials to be Ordered when it
     * holds a real number, otherwise BOM quantity x consumption x wastage worked
     * out live (the stored cell can still say 0 while the workspace shows the live
     * figure). Only the cells those readings need are loaded, a block of rows at a
     * time, so a group of thousands of rows stays light.
     */
    protected function applyGroupFigures($pendingRows): void
    {
        $wanted = array_values(array_unique(array_merge(
            $this->headerIdsForGroup('item'),
            $this->headerIdsForGroup('style'),
            $this->headerIdsForGroup('qty'),
            // Booking Qty is the Materials Ordered column (bookingQtyValueFor()
            // reads it first) and is NOT part of the 'qty' group, so without it
            // a grouped row fell back to Materials To Be Ordered and its total
            // disagreed with the booking preview and the PO.
            $this->headerIdsForGroup('materials_ordered'),
            $this->headerIdsForGroup('pp_qty'),
            $this->quantityCalculationHeaderIds(),
        )));

        foreach ($pendingRows->getCollection() as $row) {
            $members = $row->booking_member_ids ?? [$row->id];

            if ($row->bookingPo || count($members) < 2) {
                continue;
            }

            $items = [];
            $styles = [];
            $qty = 0.0;
            $ppQty = 0.0;

            foreach (array_chunk($members, 400) as $chunk) {
                ExcelRow::query()
                    ->whereIn('id', $chunk)
                    ->with(['cells' => fn ($cells) => $cells->whereIn('header_id', $wanted ?: [0])->with('header')])
                    ->get(['id'])
                    ->each(function (ExcelRow $member) use (&$items, &$styles, &$qty, &$ppQty) {
                        $item = $this->valueFor($member, 'item');
                        if ($item !== null && trim($item) !== '') {
                            $items[$this->normalize($item)] = trim($item);
                        }
                        $style = trim((string) $this->valueFor($member, 'style'));
                        if ($style !== '') {
                            $styles[mb_strtolower($style)] = $style;
                        }
                        $qty += (float) ($this->numericValue($this->bookingQtyValueFor($member)) ?? 0);
                        $ppQty += \App\Support\PpQty::number($this->valueFor($member, 'pp_qty'));
                    });
            }

            $row->booking_group_count = count($members);
            $row->booking_group_items = array_values($items);
            $row->booking_group_styles = array_values($styles);
            $row->booking_group_qty_total = $qty;
            $row->booking_group_pp_total = $ppQty;
        }
    }

    /**
     * Ids of the workspace columns calculateMaterialsToBeOrderedQty() reads (BOM
     * and order quantity, consumption, wastage), matched the way
     * formulaValueForKey() matches them: by header key, name or formula key.
     *
     * @return list<int>
     */
    protected function quantityCalculationHeaderIds(): array
    {
        $keys = [
            'bom_quantity', 'customer_contract_quantity', 'customer_po_quantity', 'order_qty', 'gmts_order_qty', 'gmts_order_quantity',
            'consumption_based_on_which_materials_order_including_yy', 'consumption_incl_yy', 'consumption_including_yy', 'yy_waste',
            'booking_consumption_from_cad', 'initial_consumption', 'booking_yy', 'consumption', 'costing_yy_in_sms', 'costing_yy',
            'wastage_for_ordering_percent',
        ];

        $names = collect($keys)
            ->flatMap(fn ($key) => array_merge([$key], $this->formulaAliases($key)))
            ->map(fn ($name) => $this->normalize($name))
            ->filter()->unique()->flip();

        return ExcelHeader::query()
            ->get(['id', 'header_key', 'header_name', 'formula_key'])
            ->filter(fn (ExcelHeader $h) => $names->has($this->normalize($h->header_key))
                || $names->has($this->normalize($h->header_name))
                || $names->has($this->normalize($h->formula_key ?? '')))
            ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /** Row ids sent as row_ids=1,2,3 (the Workspace's filtered rows); empty when not sent. */
    protected function requestedRowIds(Request $request): array
    {
        return collect(explode(',', (string) $request->input('row_ids', '')))
            ->map(fn ($id) => (int) trim($id))->filter(fn ($id) => $id > 0)->unique()->take(300)->values()->all();
    }

    /**
     * Rows sent from the Workspace that the pending list leaves out because they already
     * carry a Material PO Number or PO Date, each with the PO it is on.
     *
     * A row can carry a number without being a line of that PO: duplicating a Work Sheet
     * row copies its PO number, and the cell can be typed. Such a row (`on_po` false) was
     * never ordered, so it may be moved back to pending. `on_po` is null for an old PO
     * that did not record its source rows: nothing can be said, so nothing is offered.
     *
     * @param  list<int>  $rowIds
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    protected function alreadyOrderedRows(array $rowIds): \Illuminate\Support\Collection
    {
        if ($rowIds === []) {
            return collect();
        }

        $sent = ExcelRow::query()->with(['excelFile', 'cells.header', 'bookingPo'])
            ->whereHas('excelFile')->whereIn('excel_rows.id', $rowIds);
        $this->applyBuyerScope($sent);
        $this->applyHasBookingSourceData($sent);

        $listed = $this->buildPendingRowsQuery(new Request(['row_ids' => implode(',', $rowIds)]))->pluck('id');
        $rows = $sent->whereNotIn('excel_rows.id', $listed)->orderBy('excel_file_id')->orderBy('row_number')->get();

        if ($rows->isEmpty()) {
            return collect();
        }

        $poNoOf = $rows->mapWithKeys(function (ExcelRow $row) {
            $poNo = trim((string) $this->valueFor($row, 'po_no'));

            return [$row->id => $this->hasRealPoNumber($poNo) ? $poNo : ''];
        });
        $posByNo = BookingPo::query()->whereIn('po_no', $poNoOf->filter()->unique()->values()->all())->get()
            ->keyBy(fn (BookingPo $po) => mb_strtolower(trim((string) $po->po_no)));

        $visiblePos = BookingPo::query()->whereIn('id', $posByNo->pluck('id')->merge($rows->pluck('bookingPo.id'))->filter()->unique()->all());
        $this->applyBuyerScope($visiblePos);
        $visiblePoIds = $visiblePos->pluck('id')->flip();

        $used = \App\Models\PaymentRequestItem::whereIn('excel_row_id', $rows->pluck('id'))->pluck('excel_row_id')
            ->merge(\App\Models\MaterialReceiving::whereIn('excel_row_id', $rows->pluck('id'))->pluck('excel_row_id'))
            ->map(fn ($id) => (int) $id)->flip();
        $user = auth()->user();

        return $rows->map(function (ExcelRow $row) use ($poNoOf, $posByNo, $visiblePoIds, $used, $user) {
            $po = $row->bookingPo ?: $posByNo->get(mb_strtolower($poNoOf[$row->id]));
            $onPo = $row->bookingPo ? true : ($po ? $this->poHoldsRow($po, $row->id) : false);

            return [
                'id' => $row->id,
                'row_number' => (int) $row->row_number,
                'style' => $this->valueFor($row, 'style'),
                'item' => $this->valueFor($row, 'item'),
                'po_no' => $row->bookingPo?->po_no ?: $poNoOf[$row->id],
                'po_exists' => (bool) $po,
                'po_link_id' => $po && $visiblePoIds->has($po->id) ? $po->id : null,
                'on_po' => $onPo,
                'releasable' => $onPo === false
                    && ! ($po->booking_data['admin_control']['locked'] ?? false)
                    && ! $used->has($row->id)
                    && $user !== null
                    && ! $row->excelFile->isLockedForUser($user)
                    && ! $row->excelFile->isBuyerLockedForUser($user),
            ];
        })->values();
    }

    /** Is this source row a line of the PO? Null when the PO did not record its source rows. */
    protected function poHoldsRow(BookingPo $po, int $rowId): ?bool
    {
        if ((int) $po->excel_row_id === $rowId) {
            return true;
        }

        $lines = collect($po->booking_data['items'] ?? [])->map(fn ($item) => $this->sourceRowIdsOfLine((array) $item));

        if ($lines->contains(fn (array $ids) => in_array($rowId, $ids, true))) {
            return true;
        }

        return $lines->isEmpty() || $lines->contains([]) ? null : false;
    }

    /** Clear the PO number and date of rows that carry them without being on that PO. */
    public function releaseRows(Request $request)
    {
        $request->validate(['rows' => ['required', 'string', 'max:5000']]);
        $asked = collect(explode(',', (string) $request->input('rows')))
            ->map(fn ($id) => (int) trim($id))->filter(fn ($id) => $id > 0)->unique()->take(300)->values()->all();

        $released = DB::transaction(function () use ($asked) {
            ExcelRow::query()->whereIn('id', $asked)->lockForUpdate()->get(['id']);

            // Checked again here, never trusted from the page.
            $ids = $this->alreadyOrderedRows($asked)->where('releasable', true)->pluck('id')->all();
            $headers = ExcelHeader::query()
                ->whereIn('id', array_merge($this->headerIdsForGroup('po_no'), $this->headerIdsForGroup('po_date')))->get();
            $rows = ExcelRow::query()->whereIn('id', $ids)->get();
            $batchId = (string) Str::uuid();

            foreach ($rows as $row) {
                foreach ($headers as $header) {
                    $this->writeWorkspaceCell($row, $header, '', $batchId);
                }
            }
            $this->refreshWorkspaceStatus($rows);

            return $rows->count();
        });

        return back()->with(
            $released ? 'success' : 'warning',
            $released
                ? $released . ' row(s) moved back to pending. You can book them now.'
                : 'No row was moved. These rows are on a PO or cannot be changed.'
        );
    }

    protected function buildPendingRowsQuery(Request $request)
    {
        $pendingRowsQuery = ExcelRow::query()
            ->with(['excelFile', 'cells.header', 'bookingPo'])
            ->whereHas('excelFile')
            ->where(function ($query) {
                $query->where(function ($notApplied) {
                    $notApplied->whereDoesntHave('bookingPo');
                    $this->applyPendingPoFilter($notApplied);
                })->orWhereHas('bookingPo', function ($poQuery) {
                    $poQuery->whereNull('status')->orWhere('status', '!=', 'completed');
                });
            });

        // Buyer scope BEFORE the screen's own filters, so a scoped user's
        // filter choices narrow what they may already see rather than reach
        // past it.
        $this->applyBuyerScope($pendingRowsQuery);

        $this->applyHasBookingSourceData($pendingRowsQuery);
        // Opened from the Workspace with exactly the rows its filters left: only those rows.
        $onlyRowIds = $this->requestedRowIds($request);
        if ($onlyRowIds !== []) {
            $pendingRowsQuery->whereIn('excel_rows.id', $onlyRowIds);
        }

        $this->applyBuyerFilter($pendingRowsQuery, $request->input('buyer'));
        $this->applyCellFilter($pendingRowsQuery, 'season', $request->input('season'));
        $this->applyCellFilter($pendingRowsQuery, 'sap_code', $request->input('sap_code'));
        $this->applyCellFilter($pendingRowsQuery, 'vendor', $request->input('vendor'));
        $this->applyCellFilter($pendingRowsQuery, 'style', $request->input('style'));
        $this->applyCellFilter($pendingRowsQuery, 'material_color', $request->input('color'));
        $this->applyCellFilter($pendingRowsQuery, 'gmts_color', $request->input('gmts_color'));
        $this->applyCellFilter($pendingRowsQuery, 'size', $request->input('size'));
        // IHOD is a DATE (the contract shipment date), so it takes a From/To
        // range rather than the substring match the text filters above use.
        $this->applyDateRangeCellFilter(
            $pendingRowsQuery,
            'ihod',
            $request->input('ihod_from'),
            $request->input('ihod_to')
        );
        $this->applyKeywordFilter($pendingRowsQuery, $request->input('keyword'));

        return $pendingRowsQuery;
    }

    protected function decoratePendingRows($pendingRows): void
    {
        $seenGroups = [];
        $decorated = collect();

        foreach ($pendingRows->getCollection() as $row) {
            $row->booking_preview = $this->extractRowData($row);
            $row->booking_status = $this->rowBookingStatus($row);
            $row->booking_group_count = 1;
            $row->booking_group_qty_total = $this->numericValue($row->booking_preview['qty'] ?? null);
            $row->booking_group_pp_total = \App\Support\PpQty::number($row->booking_preview['pp_qty'] ?? null);
            $row->booking_group_items = [$row->booking_preview['item_name'] ?? null];

            $groupKey = $this->bookingGroupKey($row->booking_preview);

            if (! $row->bookingPo && $groupKey !== '') {
                if (isset($seenGroups[$groupKey])) {
                    $existing = $seenGroups[$groupKey];
                    $existing->booking_group_count = (int) ($existing->booking_group_count ?? 1) + 1;
                    $existing->booking_group_qty_total = (float) ($existing->booking_group_qty_total ?? 0) + (float) ($this->numericValue($row->booking_preview['qty'] ?? null) ?? 0);
                    $existing->booking_group_pp_total = (float) ($existing->booking_group_pp_total ?? 0) + \App\Support\PpQty::number($row->booking_preview['pp_qty'] ?? null);
                    $items = collect($existing->booking_group_items ?? [])
                        ->push($row->booking_preview['item_name'] ?? null)
                        ->filter()
                        ->unique()
                        ->values()
                        ->all();
                    $existing->booking_group_items = $items;
                    continue;
                }

                $seenGroups[$groupKey] = $row;
            }

            if ($row->bookingPo) {
                $controlledPo = $this->syncBookingPoSourceControl($row->bookingPo);
                $row->setRelation('bookingPo', $controlledPo);
                $row->booking_needs_regenerate = (bool) ($controlledPo->needs_regenerate ?? false);
                $row->booking_revision_no = (int) ($controlledPo->revision_no ?? 0);

                $storedItems = $controlledPo->booking_data['items'] ?? [];
                if (count($storedItems) > 1) {
                    $row->booking_group_count = count($storedItems);
                    $row->booking_group_items = collect($storedItems)->pluck('item_name')->filter()->unique()->values()->all();
                }
            }

            $decorated->push($row);
        }

        $pendingRows->setCollection($decorated->values());
    }

    protected function rowBookingStatus(ExcelRow $row): string
    {
        if (! $row->bookingPo) {
            return 'pending';
        }

        return $row->bookingPo->status ?: 'applied';
    }

    protected function isAjaxRequest(Request $request): bool
    {
        return $request->ajax() || $request->wantsJson();
    }

    /**
     * Does this row have something to order? Booking Qty is Materials Ordered / To Be
     * Ordered; a line where that is 0 has nothing to book, so it must not appear on a PO.
     */
    protected function rowHasBookingQty(ExcelRow $row): bool
    {
        $qty = $this->numericValue($this->extractRowData($row)['qty'] ?? null);

        return $qty !== null && $qty > 0.000001;
    }

    /**
     * Rows ids the user took off this PO in the preview ("Remove from this PO").
     *
     * @return list<int>
     */
    protected function excludedRowIds(?Request $request): array
    {
        return collect((array) ($request?->input('excluded_rows', []) ?? []))
            ->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
    }

    /**
     * Keep only the rows that belong on the PO: not zero-quantity, not removed by the user.
     *
     * @param  list<int>  $excludedIds
     * @return array{0: \Illuminate\Support\Collection, 1: int} [rows to book, how many zero-quantity rows were left out]
     */
    /**
     * The PO lines panel lists the SOURCE lines exactly as the Work Sheet has them (one per sheet row),
     * while the PO sheet itself stays merged. Each source line knows which merged PO line it feeds
     * (merged_index). Lines the user took off are listed too, flagged removed, so they can be put back.
     * Preview-only: nothing here is stored on a PO or used by the PDF / Excel.
     *
     * @param  \Illuminate\Support\Collection<int, ExcelRow>  $allRows  every row of the group before exclusions
     */
    protected function attachPanelLines(array &$bookingData, BookingPo $bookingPo, \Illuminate\Support\Collection $allRows, array $lineData, array $excludedIds): void
    {
        $supplier = $this->findSupplier($bookingPo->vendor_name);
        $tolerance = (float) ($supplier?->tolerance_percent ?? 3);
        $toItem = fn (array $data) => $this->bookingLineItemFromData($data, $supplier, $tolerance);

        $byRow = [];
        foreach ($lineData as $data) {
            if (! empty($data['row_id'])) {
                $byRow[(int) $data['row_id']] = $toItem($data);
            }
        }

        $source = [];
        foreach ((array) ($bookingData['items'] ?? []) as $mergedIndex => $merged) {
            foreach ((array) ($merged['row_ids'] ?? (isset($merged['row_id']) ? [$merged['row_id']] : [])) as $rowId) {
                if (isset($byRow[(int) $rowId])) {
                    $source[] = ['merged_index' => $mergedIndex, 'row_ids' => [(int) $rowId]] + $byRow[(int) $rowId];
                }
            }
        }

        $removed = [];
        if ($excludedIds) {
            $gone = $allRows->filter(fn (ExcelRow $row) => in_array($row->id, $excludedIds, true));
            foreach ($this->lineDataForRows($gone) as $data) {
                $removed[] = ['removed' => true, 'merged_index' => null, 'row_ids' => [(int) $data['row_id']]] + $toItem($data);
            }
        }

        if ($source) {
            $bookingData['source_lines'] = $source;
            $bookingData['removed_lines'] = $removed;
        }
    }

    protected function bookableRows(\Illuminate\Support\Collection $rows, array $excludedIds = []): array
    {
        $kept = $rows->reject(fn (ExcelRow $row) => in_array($row->id, $excludedIds, true))->values();
        $bookable = $kept->filter(fn (ExcelRow $row) => $this->rowHasBookingQty($row))->values();

        return [$bookable, $kept->count() - $bookable->count()];
    }

    protected function nothingToBookMessage(): string
    {
        return 'Nothing to book: Materials to be Ordered is 0 for the selected line(s), so no PO was made. Update the quantity first.';
    }

    /** A line as the PO builder takes it: the sheet values plus the row it came from. */
    protected function lineDataForRows(\Illuminate\Support\Collection $rows): array
    {
        return $rows
            ->map(fn (ExcelRow $row) => ['row_id' => $row->id] + $this->extractRowData($row))
            ->filter(fn (array $data) => $this->hasAnyBookingSourceData($data))
            ->values()
            ->all();
    }

    protected function previewBookingForRow(ExcelRow $excelRow, ?Request $request = null): array
    {
        $excelRow->loadMissing(['excelFile', 'cells.header', 'bookingPo']);

        abort_if(! $excelRow->excelFile, 404);

        $this->assertBuyerAccessForRow($excelRow);

        if ($excelRow->bookingPo && $excelRow->bookingPo->status !== 'completed') {
            $bookingPo = $excelRow->bookingPo->loadMissing(['excelFile', 'excelRow.cells.header', 'generatedBy']);
            $bookingPo = $this->refreshBookingPoQtyFromSource($bookingPo);
            return [$bookingPo, $this->bookingData($bookingPo), collect([$excelRow])];
        }

        $rowData = $this->extractRowData($excelRow);
        $groupRows = $this->pendingRowsForSameBookingGroup($excelRow, $rowData);

        if ($groupRows->isEmpty()) {
            $groupRows = collect([$excelRow]);
        }

        // Lines with nothing to order (Materials to be Ordered = 0) are not booked.
        $excludedIds = $this->excludedRowIds($request);
        $allGroupRows = $groupRows;
        [$groupRows, $zeroSkipped] = $this->bookableRows($groupRows, $excludedIds);

        if ($groupRows->isEmpty()) {
            throw new \App\Exceptions\NothingToBookException($this->nothingToBookMessage());
        }

        $primaryRow = $groupRows->firstWhere('id', $excelRow->id) ?: $groupRows->first();
        $primaryData = $this->extractRowData($primaryRow);
        $lineData = $this->lineDataForRows($groupRows);

        if (empty($lineData)) {
            $lineData = [['row_id' => $primaryRow->id] + $primaryData];
        }

        $totalQty = collect($lineData)->sum(fn (array $data) => (float) ($this->numericValue($data['qty'] ?? null) ?? 0));

        $bookingPo = new BookingPo([
            'excel_file_id' => $primaryRow->excel_file_id,
            'excel_row_id' => $primaryRow->id,
            'po_no' => '[Generate after preview]',
            'buyer_code' => $this->makeCode($primaryData['buyer_name'] ?? '', 2),
            'season_code' => $this->makeSeasonCode($primaryData['season_name'] ?? ''),
            'buyer_name' => $primaryData['buyer_name'] ?? null,
            'season_name' => $primaryData['season_name'] ?? null,
            'ihod' => $primaryData['ihod'] ?? null,
            'vendor_name' => $primaryData['vendor_name'] ?? null,
            'style_name' => $primaryData['style_name'] ?? null,
            'item_name' => $primaryData['item_name'] ?? null,
            'qty' => $totalQty ?: $this->numericValue($primaryData['qty'] ?? null),
            'uom' => $primaryData['uom'] ?? null,
            'item_type' => $primaryData['item_type'] ?? null,
            'description' => $primaryData['description'] ?? null,
            'color' => $primaryData['color'] ?? null,
            'size_width' => $primaryData['size_width'] ?? null,
            'supplier_article' => $primaryData['supplier_article'] ?? null,
            'consumption' => $this->numericValue($primaryData['consumption'] ?? null),
            'remarks' => $primaryData['remarks'] ?? null,
            'status' => 'preview',
            'generated_by' => auth()->id(),
            'generated_at' => now(),
        ]);

        $bookingData = $this->defaultBookingData($bookingPo, $lineData);
        $bookingData['po_number'] = 'Will be generated after confirmation';
        $bookingData['zero_qty_skipped'] = $zeroSkipped;
        $bookingData['excluded_rows'] = $excludedIds;
        $this->attachPanelLines($bookingData, $bookingPo, $allGroupRows, $lineData, $excludedIds);

        return [$bookingPo, $bookingData, $groupRows];
    }

    protected function generateBookingForRow(ExcelRow $excelRow, ?array $editData = null, ?Request $request = null): BookingPo
    {
        $excelRow->loadMissing(['excelFile', 'cells.header', 'bookingPo']);

        abort_if(! $excelRow->excelFile, 404);

        $this->assertBuyerAccessForRow($excelRow);

        return DB::transaction(function () use ($excelRow, $editData, $request) {
            $excelRow = ExcelRow::query()
                ->whereKey($excelRow->id)
                ->lockForUpdate()
                ->with(['excelFile', 'cells.header', 'bookingPo'])
                ->firstOrFail();

            if ($excelRow->bookingPo) {
                if ($excelRow->bookingPo->status === 'completed') {
                    $completedPo = $this->refreshBookingPoQtyFromSource($excelRow->bookingPo);
                    if ($editData !== null) {
                        $completedPo = $this->applyBookingEditDataToPo($completedPo, $editData, $request);
                    }

                    return $completedPo;
                }

                if (! $excelRow->bookingPo->status) {
                    $excelRow->bookingPo->status = 'applied';
                    $excelRow->bookingPo->save();
                }

                $existingPo = $this->refreshBookingPoQtyFromSource($excelRow->bookingPo);
                if ($editData !== null) {
                    $existingPo = $this->applyBookingEditDataToPo($existingPo, $editData, $request);
                }

                return $existingPo;
            }

            $rowData = $this->extractRowData($excelRow);
            $groupRows = $this->pendingRowsForSameBookingGroup($excelRow, $rowData);

            if ($groupRows->isEmpty()) {
                $groupRows = collect([$excelRow]);
            }

            // Zero-quantity lines, and any line the user removed in the preview, stay
            // off this PO and stay pending (they are not linked to the PO number).
            [$groupRows] = $this->bookableRows($groupRows, $this->excludedRowIds($request));

            if ($groupRows->isEmpty()) {
                throw new \App\Exceptions\NothingToBookException($this->nothingToBookMessage());
            }

            $primaryRow = $groupRows->firstWhere('id', $excelRow->id) ?: $groupRows->first();
            $primaryData = $this->extractRowData($primaryRow);

            $buyerCode = $this->makeCode($primaryData['buyer_name'] ?? '', 2);
            $seasonCode = $this->makeSeasonCode($primaryData['season_name'] ?? '');
            $generatedAt = now();
            $poNo = $this->resolvePoNo($request, $buyerCode, $seasonCode);

            $lineData = $this->lineDataForRows($groupRows);

            if (empty($lineData)) {
                $lineData = [['row_id' => $primaryRow->id] + $primaryData];
            }

            $totalQty = collect($lineData)->sum(fn (array $data) => (float) ($this->numericValue($data['qty'] ?? null) ?? 0));

            // Vendor Master rule: a blocked / inactive / unapproved / expired vendor cannot get a NEW PO.
            // A vendor that is not in the master at all is allowed, as before.
            $masterVendor = $this->findSupplierAnyStatus($primaryData['vendor_name'] ?? null, true);
            if ($masterVendor && ($reason = $masterVendor->unusableReason())) {
                throw \Illuminate\Validation\ValidationException::withMessages(['vendor_name' => $reason]);
            }

            $bookingPo = BookingPo::create([
                'excel_file_id' => $primaryRow->excel_file_id,
                'excel_row_id' => $primaryRow->id,
                'po_no' => $poNo,
                'buyer_code' => $buyerCode,
                'season_code' => $seasonCode,
                'buyer_name' => $primaryData['buyer_name'] ?? null,
                'season_name' => $primaryData['season_name'] ?? null,
                'ihod' => $primaryData['ihod'] ?? null,
                'vendor_name' => $primaryData['vendor_name'] ?? null,
                'style_name' => $primaryData['style_name'] ?? null,
                'item_name' => $primaryData['item_name'] ?? null,
                'qty' => $totalQty ?: $this->numericValue($primaryData['qty'] ?? null),
                'uom' => $primaryData['uom'] ?? null,
                'item_type' => $primaryData['item_type'] ?? null,
                'description' => $primaryData['description'] ?? null,
                'color' => $primaryData['color'] ?? null,
                'size_width' => $primaryData['size_width'] ?? null,
                'supplier_article' => $primaryData['supplier_article'] ?? null,
                'consumption' => $this->numericValue($primaryData['consumption'] ?? null),
                'remarks' => $primaryData['remarks'] ?? null,
                'booking_data' => null,
                'status' => 'applied',
                'generated_by' => auth()->id(),
                'generated_at' => $generatedAt,
            ] + $this->vendorSnapshotColumns($masterVendor, $primaryData['item_type'] ?? null));

            $bookingPo->booking_data = $this->defaultBookingData($bookingPo, $lineData);
            $bookingPo->save();

            if ($editData !== null) {
                $bookingPo = $this->applyBookingEditDataToPo($bookingPo, $editData, $request);
            }

            foreach ($groupRows as $row) {
                $this->syncPoToWorkspace($row, $poNo, $generatedAt);
            }
            $this->refreshWorkspaceStatus($groupRows);

            return $bookingPo;
        });
    }

    /**
     * Vendor terms copied onto a new PO. They are the PO's own values from now on: a later
     * change to the vendor master never rewrites them, and a user may still override them.
     *
     * @return array<string, mixed>
     */
    protected function vendorSnapshotColumns(?Supplier $vendor, ?string $category): array
    {
        if (! $vendor) {
            return [];
        }

        $master = app(\App\Services\VendorMaster::class);
        $terms = $master->termsFor($vendor, $category);

        return [
            'supplier_id' => $vendor->id,
            'vendor_snapshot' => $master->snapshot($vendor, $category),
            'incoterm' => $terms['incoterm'],
            'ship_mode' => $terms['ship_mode'],
            'tolerance_percent' => $terms['tolerance_percent'],
        ];
    }

    protected function pendingRowsForSameBookingGroup(ExcelRow $primaryRow, array $rowData)
    {
        $groupKey = $this->bookingGroupKey($rowData);

        if ($groupKey === '') {
            return collect([$primaryRow]);
        }

        $query = ExcelRow::query()
            ->with(['excelFile', 'cells.header', 'bookingPo'])
            ->whereHas('excelFile')
            ->whereDoesntHave('bookingPo');

        // Rows of the same vendor and SAP Code are one booking even across buyers,
        // but only the rows this user may see: a PO must not pull in lines of a
        // buyer the user is not assigned to.
        $this->applyBuyerScope($query);

        $this->applyPendingPoFilter($query);
        $this->applyHasBookingSourceData($query);

        // Coarse narrowing must follow the same scheme as bookingGroupKey(): when a SAP
        // Code drives the group, narrow by vendor + SAP Code (styles/buyers may differ);
        // otherwise keep the legacy buyer/season/ihod/vendor narrowing.
        // Each value is matched in every spelling the group key treats as the same.
        $narrow = function (string $group, $value) use ($query) {
            if ($this->normalize($value) !== '') {
                $this->applyCellFilter($query, $group, [$value]);
            }
        };

        if ($this->groupMode() === self::GROUP_MODE_STRICT) {
            foreach (['buyer' => 'buyer_name', 'season' => 'season_name', 'ihod' => 'ihod', 'vendor' => 'vendor_name', 'sap_code' => 'sap_code'] as $group => $field) {
                $narrow($group, $rowData[$field] ?? null);
            }
        } elseif (trim((string) ($rowData['sap_code'] ?? '')) !== '') {
            $narrow('vendor', $rowData['vendor_name'] ?? null);
            $narrow('sap_code', $rowData['sap_code'] ?? null);
        } elseif (trim((string) ($rowData['vendor_name'] ?? '')) === '' && trim((string) ($rowData['item_name'] ?? '')) !== '') {
            // Item-wise with no vendor: same item name (the key also checks description).
            $narrow('item', $rowData['item_name']);
        } else {
            $narrow('buyer', $rowData['buyer_name'] ?? null);
            $narrow('season', $rowData['season_name'] ?? null);
            $narrow('ihod', $rowData['ihod'] ?? null);
            $narrow('vendor', $rowData['vendor_name'] ?? null);
        }

        // The list was filtered (style, colour, size ...): book only the rows the user saw
        // in that filtered list, not the whole group behind them.
        $scope = collect((array) request()->input('scope_rows', []))->map(fn ($id) => (int) $id)->filter()->all();
        if ($scope) {
            $query->where(fn ($q) => $q->whereIn('id', $scope)->orWhere('id', $primaryRow->id));
        }

        return $query
            ->orderBy('excel_file_id')
            ->orderBy('row_number')
            ->limit(500)
            ->get()
            ->filter(function (ExcelRow $row) use ($groupKey) {
                return $this->bookingGroupKey($this->extractRowData($row)) === $groupKey;
            })
            ->values();
    }

    public const GROUP_MODE_ITEM = 'item';
    public const GROUP_MODE_STRICT = 'strict';

    /**
     * How pending rows are combined into one PO. Read once per request from the
     * `group_mode` input (list filter, preview and generate all send it, so the
     * list, the preview and the generated PO always use the same rule):
     *  - item   (default): same vendor + SAP Code is one PO even across styles,
     *           buyers and seasons; lines are listed item by item.
     *  - strict: buyer, season, IHOD, vendor and SAP Code must ALL match.
     */
    protected function groupMode(): string
    {
        return request()->input('group_mode') === self::GROUP_MODE_STRICT
            ? self::GROUP_MODE_STRICT
            : self::GROUP_MODE_ITEM;
    }

    protected function bookingGroupKey(array $data): string
    {
        if ($this->groupMode() === self::GROUP_MODE_STRICT) {
            $parts = [
                $this->normalize($data['buyer_name'] ?? ''),
                $this->normalize($data['season_name'] ?? ''),
                $this->normalize($data['ihod'] ?? ''),
                $this->normalize($data['vendor_name'] ?? ''),
                $this->normalize($data['sap_code'] ?? ''),
            ];

            return collect($parts)->filter()->isEmpty() ? '' : 'strict|' . implode('|', $parts);
        }

        // Business rule: group same SAP Code (material) for the same vendor into one
        // booking/PO, even when the styles differ. When a SAP Code is present it drives
        // the grouping; otherwise fall back to the legacy buyer/season/ihod/vendor key so
        // existing data without a SAP Code keeps its previous behaviour.
        $sapCode = $this->normalize($data['sap_code'] ?? '');

        if ($sapCode !== '') {
            return 'sap|' . $this->normalize($data['vendor_name'] ?? '') . '|' . $sapCode;
        }

        // Item-wise, vendor not known yet: nobody to group by, so the same item
        // (name + description) is one booking across buyers, seasons and styles.
        // The vendor can then be filled in once on the PO.
        $itemName = $this->normalize($data['item_name'] ?? '');
        if ($this->normalize($data['vendor_name'] ?? '') === '' && $itemName !== '') {
            return 'item||' . $itemName . '|' . $this->normalize($data['description'] ?? '');
        }

        $parts = [
            $this->normalize($data['buyer_name'] ?? ''),
            $this->normalize($data['season_name'] ?? ''),
            $this->normalize($data['ihod'] ?? ''),
            $this->normalize($data['vendor_name'] ?? ''),
        ];

        if (collect($parts)->filter()->isEmpty()) {
            return '';
        }

        return implode('|', $parts);
    }

    protected array $headerIdCache = [];

    protected function dropdownOptions(string $group)
    {
        $headerIds = $this->headerIdsForGroup($group);

        if (empty($headerIds)) {
            return collect();
        }

        $cells = ExcelCell::query()
            ->whereIn('header_id', $headerIds)
            ->whereNotNull('value')
            ->whereRaw("TRIM(value) <> ''");

        // The filter lists (buyer, season, SAP code, vendor, ship date) offer only
        // what this user may see in the list below them. Without this, a user
        // assigned to one buyer was offered every other buyer's name here.
        // Untagged files stay in, exactly as they do in the list itself.
        if ($this->buyerScopeViewer()?->isBuyerConfined()) {
            $cells->whereHas('row', fn ($row) => $this->applyBuyerScope($row));
        }

        return $cells
            ->distinct()
            ->orderBy('value')
            ->limit(800)
            ->pluck('value')
            ->map(fn ($value) => trim((string) $value))
            ->filter(fn ($value) => $value !== '')
            ->unique(fn ($value) => $this->normalize($value))
            ->values();
    }

    protected function applyPendingPoFilter($query): void
    {
        // Pending means both workspace columns are still empty or contain placeholder values:
        // 1) Material PO Number  2) PO Date
        $this->whereHeaderGroupHasNoRealValue($query, 'po_no');
        $this->whereHeaderGroupHasNoRealValue($query, 'po_date');
    }

    protected function whereHeaderGroupHasNoRealValue($query, string $group): void
    {
        $headerIds = $this->headerIdsForGroup($group);

        if (empty($headerIds)) {
            return;
        }

        $pendingValues = [
            'na', 'n/a', 'n_a', 'none', 'nil', 'no', 'not available', 'not_available',
            'pending', 'po pending', 'pending po', 'waiting for po', 'wait for po',
            'waiting for po number', 'blank', 'empty', '0', '-', '--', '.',
            'mm/dd/yyyy', 'dd/mm/yyyy', 'yyyy-mm-dd',
        ];

        $placeholders = implode(',', array_fill(0, count($pendingValues), '?'));

        $query->whereDoesntHave('cells', function ($cellQuery) use ($headerIds, $pendingValues, $placeholders) {
            $cellQuery->whereIn('header_id', $headerIds)
                ->whereNotNull('value')
                ->whereRaw("TRIM(value) <> ''")
                ->whereRaw("LOWER(TRIM(value)) NOT IN ($placeholders)", $pendingValues);
        });
    }

    protected function applyHasBookingSourceData($query): void
    {
        $sourceHeaderIds = collect(['buyer', 'season', 'ihod', 'vendor', 'style', 'item', 'qty'])
            ->flatMap(fn ($group) => $this->headerIdsForGroup($group))
            ->unique()
            ->values()
            ->all();

        if (empty($sourceHeaderIds)) {
            return;
        }

        $query->whereHas('cells', function ($cellQuery) use ($sourceHeaderIds) {
            $cellQuery->whereIn('header_id', $sourceHeaderIds)
                ->whereNotNull('value')
                ->whereRaw("TRIM(value) <> ''");
        });
    }

    /**
     * Most complete rows first, emptiest last.
     *
     * THE LIST USED TO BE NEWEST-FIRST, which scatters half-filled rows evenly
     * through it. On the live set that is 173 rows of 550 carrying nothing but
     * a buyer, a season and a style — about nine per page of fifty, so every
     * page opened on something that looked blank and the list read as broken.
     *
     * "Complete" is not invented here. applyHasBookingSourceData() above
     * already names the seven groups this screen is built on — buyer, season,
     * ihod, vendor, style, item, qty — and admits a row if ANY of them is
     * filled. This counts how many are, through the same headerIdsForGroup()
     * every filter on this screen uses, so the ordering and the admission rule
     * cannot drift apart.
     *
     * It counts CELLS over those groups' twelve headers rather than groups.
     * The two are all but the same thing here because the groups are disjoint
     * and the data is tiered: measured over 550 live rows, every one of the
     * 173 sparse rows lands at the lowest count, and only four rows anywhere
     * sort above a row with more groups filled — all four a tie between rows
     * that are already nearly complete. Counting groups instead would mean
     * summing seven subqueries in the ORDER BY, and a sum of aliases is a
     * PostgreSQL error; a bare alias is not.
     *
     * A quantity of zero is a filled cell but not a real quantity, and 340 of
     * these rows have one. They keep their place among rows of the same
     * fullness and fall behind the ones that can actually be ordered.
     *
     * Applied to the query AFTER every filter, so a filtered list is ordered
     * the same way the unfiltered one is.
     */
    protected function applyCompletenessOrder($query): void
    {
        $headerIds = collect(['buyer', 'season', 'ihod', 'vendor', 'style', 'item', 'qty'])
            ->flatMap(fn ($group) => $this->headerIdsForGroup($group))
            ->unique()
            ->values()
            ->all();

        if (empty($headerIds)) {
            // No resolvable columns: nothing to score by, so the list keeps the
            // order it has always had rather than an arbitrary one.
            $query->latest('id');

            return;
        }

        $qtyHeaderIds = $this->headerIdsForGroup('qty');

        $query
            ->withCount([
                // TRIM is the same test applyHasBookingSourceData() applies, so
                // a row counted as having source data is scored on that data.
                'cells as booking_field_count' => fn ($cells) => $cells
                    ->whereIn('header_id', $headerIds)
                    ->whereNotNull('value')
                    ->whereRaw("TRIM(value) <> ''"),

                // A written-in zero, in the forms this column actually holds —
                // compared as strings, because casting an EAV text column to a
                // number is written differently on MySQL and PostgreSQL.
                'cells as booking_real_qty_count' => fn ($cells) => $cells
                    ->whereIn('header_id', $qtyHeaderIds)
                    ->whereNotNull('value')
                    ->whereRaw("TRIM(value) <> ''")
                    ->whereNotIn('value', ['0', '0.0', '0.00', '0.000']),
            ])
            ->orderByDesc('booking_field_count')
            ->orderByDesc('booking_real_qty_count')
            // Unchanged, so within one tier the list reads as it always has.
            ->latest('id');
    }

    /**
     * The Buyer filter: the registered buyers that have files (so two buyers whose
     * sheets both say "Ann-Taylor" in the Buyer Name column are still two choices),
     * plus the Buyer Name text of files that carry no registered buyer.
     *
     * @return \Illuminate\Support\Collection<int, array{value: string, label: string}>
     */
    protected function buyerFilterOptions()
    {
        $viewer = $this->buyerScopeViewer();
        $scoped = $viewer?->isBuyerConfined() ? $viewer->scopedBuyerIds() : null;

        $fileBuyerIds = ExcelFile::query()->whereNotNull('buyer_id')->distinct()->pluck('buyer_id');

        $registered = \App\Models\Buyer::query()
            ->whereIn('id', $fileBuyerIds)
            ->when($scoped !== null, fn ($q) => $q->whereIn('id', $scoped))
            ->orderBy('buyer_name')
            ->get(['id', 'buyer_name'])
            ->map(fn ($b) => ['value' => 'id:'.$b->id, 'label' => $b->buyer_name]);

        $headerIds = $this->headerIdsForGroup('buyer');

        $untagged = collect();
        if (! empty($headerIds)) {
            $untagged = ExcelCell::query()
                ->whereIn('header_id', $headerIds)
                ->whereNotNull('value')
                ->whereRaw("TRIM(value) <> ''")
                ->whereHas('row', fn ($row) => $row->whereHas('excelFile', fn ($file) => $file->whereNull('buyer_id')))
                ->distinct()->orderBy('value')->limit(200)->pluck('value')
                ->map(fn ($v) => trim((string) $v))->filter()
                ->unique(fn ($v) => $this->normalize($v))
                ->map(fn ($v) => ['value' => $v, 'label' => $v]);
        }

        return $registered->concat($untagged)->values();
    }

    /** "id:5" picks a registered buyer by the file's buyer; anything else is the old Buyer Name text match. */
    protected function applyBuyerFilter($query, ?string $value): void
    {
        $value = trim((string) $value);

        if (preg_match('/^id:(\d+)$/', $value, $m)) {
            $query->whereHas('excelFile', fn ($file) => $file->where('buyer_id', (int) $m[1]));

            return;
        }

        $this->applyCellFilter($query, 'buyer', $value);
    }

    protected function applyCellFilter($query, string $group, $value): void
    {
        // Several picked values (Excel-style filter): the row must match ANY of them,
        // however the sheet spells it (see storedSpellings()).
        if (is_array($value)) {
            $values = collect($value)->map(fn ($v) => trim((string) $v))->filter(fn ($v) => $v !== '')->unique()->values()->all();

            if (empty($values)) {
                return;
            }

            $headerIds = $this->headerIdsForGroup($group);

            if (empty($headerIds)) {
                $query->whereRaw('1 = 0');
                return;
            }

            $spellings = $this->storedSpellings($headerIds, $values);

            $query->whereHas('cells', function ($cellQuery) use ($headerIds, $spellings) {
                $cellQuery->whereIn('header_id', $headerIds)->whereIn('value', $spellings);
            });

            return;
        }

        $value = trim((string) $value);

        if ($value === '') {
            return;
        }

        $headerIds = $this->headerIdsForGroup($group);

        if (empty($headerIds)) {
            $query->whereRaw('1 = 0');
            return;
        }

        $value = mb_strtolower($value);

        $query->whereHas('cells', function ($cellQuery) use ($headerIds, $value) {
            $cellQuery->whereIn('header_id', $headerIds)
                ->whereRaw('LOWER(value) LIKE ?', ['%' . $value . '%']);
        });
    }

    /**
     * Every way the sheets write the picked values, exactly as stored.
     *
     * dropdownOptions() offers "Avery Dennison", "Avery  Dennison" and "AVERY
     * DENNISON." as ONE choice, and bookingGroupKey() books them as one vendor, both
     * through normalize(). Matching the picked text itself found only one of the
     * spellings, so the styles typed the other way were missing from the list and
     * from the PO. A value with no letters or digits normalizes to nothing and is
     * matched as typed.
     *
     * @param  list<int>  $headerIds
     * @param  list<string>  $values
     * @return list<string>
     */
    protected function storedSpellings(array $headerIds, array $values): array
    {
        $keyOf = fn ($value) => $this->normalize($value) ?: '=' . mb_strtolower(trim((string) $value));
        $wanted = collect($values)->map($keyOf)->flip();

        return ExcelCell::query()
            ->whereIn('header_id', $headerIds)
            ->whereNotNull('value')
            ->distinct()
            ->pluck('value')
            ->filter(fn ($stored) => $wanted->has($keyOf($stored)))
            ->values()
            ->all();
    }

    /**
     * Narrow a row query to cells in one group whose DATE value falls inside a
     * From/To window. Either bound may be omitted for an open-ended range.
     *
     * WHY PLAIN STRING COMPARISON, AND WHY THAT IS NOT A BODGE.
     * excel_cells.value is a text column, and the obvious instinct is to cast
     * it to a date before comparing. Don't: casting is where this project's
     * two engines diverge (CLAUDE.md's Database Rules — DATE_FORMAT is MySQL
     * only, TO_CHAR is PostgreSQL, STRFTIME is the SQLite the tests run on),
     * and a cast also throws the moment one row holds text that is not a date.
     *
     * It is unnecessary here because ISO-8601 dates sort lexicographically in
     * exactly chronological order: '2026-07-02' < '2026-07-11' as a string is
     * the same answer as as a date. Every one of the 614 non-blank IHOD values
     * on file is strict YYYY-MM-DD, so a >= / <= on the raw text is correct,
     * needs no casting, and behaves identically on MySQL, PostgreSQL and
     * SQLite.
     *
     * THE FORMAT IS THE PRECONDITION. This holds only while the values stay
     * ISO. A value in any other shape (dd/mm/yyyy, an Excel serial) simply
     * falls outside the window rather than throwing — it is dropped from a
     * filtered result, never shown wrongly. The bounds themselves are
     * normalised below so a picker sending anything else cannot widen a range
     * by accident.
     */
    protected function applyDateRangeCellFilter($query, string $group, ?string $from, ?string $to): void
    {
        $from = $this->isoDateOrNull($from);
        $to = $this->isoDateOrNull($to);

        if ($from === null && $to === null) {
            return;
        }

        // A reversed range is the user filling the boxes in the wrong order,
        // not a request for zero rows. Swap rather than return nothing.
        if ($from !== null && $to !== null && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        $headerIds = $this->headerIdsForGroup($group);

        if (empty($headerIds)) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereHas('cells', function ($cellQuery) use ($headerIds, $from, $to) {
            $cellQuery->whereIn('header_id', $headerIds);

            if ($from !== null) {
                $cellQuery->where('value', '>=', $from);
            }

            if ($to !== null) {
                $cellQuery->where('value', '<=', $to);
            }
        });
    }

    /**
     * A bound is used only if it is exactly YYYY-MM-DD and a real calendar
     * date. Anything else is treated as "not set", so a malformed value
     * silently widens nothing.
     */
    protected function isoDateOrNull($value): ?string
    {
        $value = trim((string) $value);

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        [$y, $m, $d] = array_map('intval', explode('-', $value));

        return checkdate($m, $d, $y) ? $value : null;
    }

    protected function applyKeywordFilter($query, ?string $keyword): void
    {
        $keyword = trim((string) $keyword);

        if ($keyword === '') {
            return;
        }

        $terms = collect(preg_split('/\s+/', $keyword))
            ->map(fn ($term) => trim((string) $term))
            ->filter()
            ->take(5)
            ->values();

        // The box promises "buyer / season / vendor / item / style / PO", so only
        // those columns are searched. Searching every cell of the row pulled in
        // rows that merely mention the word somewhere else (a remark, a note on
        // another material), such as THREAD lines for a POCKETING search.
        $headerIds = collect(['buyer', 'season', 'vendor', 'item', 'description', 'sap_code', 'style', 'po_no'])
            ->flatMap(fn ($group) => $this->headerIdsForGroup($group))
            ->unique()->values()->all();

        foreach ($terms as $term) {
            $term = mb_strtolower($term);
            $query->whereHas('cells', function ($cellQuery) use ($term, $headerIds) {
                if ($headerIds !== []) {
                    $cellQuery->whereIn('header_id', $headerIds);
                }

                $cellQuery->whereRaw('LOWER(value) LIKE ?', ['%' . $term . '%']);
            });
        }
    }

    protected function headerIdsForGroup(string $group): array
    {
        if (array_key_exists($group, $this->headerIdCache)) {
            return $this->headerIdCache[$group];
        }

        $aliases = collect($this->headerAliases($group))->map(fn ($alias) => $this->normalize($alias))->all();
        $names = collect($this->headerNameAliases($group))->map(fn ($name) => $this->normalize($name))->all();

        $headerIds = ExcelHeader::query()
            ->where('is_active', true)
            ->orderBy('position')
            ->get()
            ->filter(function (ExcelHeader $header) use ($group, $aliases, $names) {
                $headerKey = $this->normalize($header->header_key);
                $headerName = $this->normalize($header->header_name);

                return in_array($headerKey, $aliases, true)
                    || in_array($headerName, $aliases, true)
                    || in_array($headerName, $names, true)
                    || $this->fallbackMatch($group, $headerKey)
                    || $this->fallbackMatch($group, $headerName);
            })
            ->pluck('id')
            ->unique()
            ->values()
            ->all();

        return $this->headerIdCache[$group] = $headerIds;
    }

    protected function hasAnyBookingSourceData(array $data): bool
    {
        foreach (['buyer_name', 'season_name', 'ihod', 'vendor_name', 'style_name', 'item_name', 'qty'] as $key) {
            if (trim((string) ($data[$key] ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }

    protected function hasRealPoNumber($value): bool
    {
        $value = trim((string) $value);

        if ($value === '') {
            return false;
        }

        $normalized = $this->normalize($value);

        return ! in_array($normalized, [
            'na',
            'n_a',
            'none',
            'nil',
            'no',
            'not_available',
            'pending',
            'po_pending',
            'waiting_for_po',
            'wait_for_po',
            'blank',
            'empty',
            '0',
        ], true);
    }

    /**
     * Once a PO number is written to the workspace, Material Order Status (and the
     * PI/payment statuses that follow it) must move off "PO Pending". Recalculate
     * the affected file(s) with the same routine the workspace Save uses. A failure
     * here must never undo the PO that was just generated.
     */
    protected function refreshWorkspaceStatus($rows): void
    {
        $fileIds = collect($rows)->pluck('excel_file_id')->filter()->unique()->values()->all();
        $userId = auth()->id();

        // After commit: a failing recalculation inside the PO transaction would
        // abort it on PostgreSQL.
        DB::afterCommit(function () use ($fileIds, $userId) {
            foreach ($fileIds as $fileId) {
                try {
                    $file = \App\Models\ExcelFile::find($fileId);
                    if ($file) {
                        app(\App\Http\Controllers\Shared\ExcelFileController::class)
                            ->recalculateFile($file, $userId);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Workspace status refresh after PO generation failed: ' . $e->getMessage());
                }
            }
        });
    }

    protected function syncPoToWorkspace(ExcelRow $row, string $poNo, $generatedAt): void
    {
        $batchId = (string) Str::uuid();
        $poDate = $generatedAt->format('Y-m-d');

        $poHeader = $this->findHeader('po_no');
        $dateHeader = $this->findHeader('po_date');

        $this->writeWorkspaceCell($row, $poHeader, $poNo, $batchId);
        $this->writeWorkspaceCell($row, $dateHeader, $poDate, $batchId);
    }

    protected function writeWorkspaceCell(ExcelRow $row, ?ExcelHeader $header, string $value, string $batchId): void
    {
        if (! $header) {
            return;
        }

        $cell = ExcelCell::firstOrNew([
            'row_id' => $row->id,
            'header_id' => $header->id,
        ]);

        $oldValue = $cell->exists ? $cell->value : null;
        $newValue = trim($value);

        if ((string) $oldValue === (string) $newValue) {
            return;
        }

        $cell->value = $newValue;
        $cell->updated_by = auth()->id();
        $cell->save();

        ActivityLog::create([
            'excel_file_id' => $row->excel_file_id,
            'row_id' => $row->id,
            'header_id' => $header->id,
            'old_value' => $oldValue,
            'new_value' => $newValue,
            'action' => $cell->wasRecentlyCreated ? 'created' : 'updated',
            'user_id' => auth()->id(),
        ]);

        ExcelFileChangeLog::create([
            'excel_file_id' => $row->excel_file_id,
            'excel_row_id' => $row->id,
            'excel_header_id' => $header->id,
            'row_number' => $row->row_number,
            'header_name' => $header->header_name,
            'old_value' => $oldValue,
            'new_value' => $newValue,
            'changed_by' => auth()->id(),
            'batch_id' => $batchId,
        ]);
    }

    protected function findHeader(string $group): ?ExcelHeader
    {
        $aliases = collect($this->headerAliases($group))->map(fn ($alias) => $this->normalize($alias))->all();
        $names = collect($this->headerNameAliases($group))->map(fn ($name) => $this->normalize($name))->all();

        $headers = ExcelHeader::query()
            ->where('is_active', true)
            ->orderBy('position')
            ->get();

        foreach ($headers as $header) {
            $headerKey = $this->normalize($header->header_key);
            $headerName = $this->normalize($header->header_name);

            if (in_array($headerKey, $aliases, true) || in_array($headerName, $aliases, true) || in_array($headerName, $names, true)) {
                return $header;
            }
        }

        foreach ($headers as $header) {
            $headerKey = $this->normalize($header->header_key ?: $header->header_name);
            $headerName = $this->normalize($header->header_name);

            if ($this->fallbackMatch($group, $headerKey) || $this->fallbackMatch($group, $headerName)) {
                return $header;
            }
        }

        return null;
    }

    protected function constrainPoNumberHeaders($headerQuery): void
    {
        $headerQuery->where(function ($inner) {
            $inner->whereIn('header_key', $this->headerAliases('po_no'))
                ->orWhere('header_name', 'like', '%Material PO Number%')
                ->orWhere('header_name', 'like', '%Material PO No%')
                ->orWhere('header_name', 'like', '%Material Purchase Order%');
        });
    }

    protected function extractRowData(ExcelRow $row): array
    {
        $row->loadMissing(['cells.header', 'excelFile']);

        return [
            'po_no' => $this->valueFor($row, 'po_no'),
            'buyer_name' => $this->valueFor($row, 'buyer'),
            'season_name' => $this->valueFor($row, 'season'),
            'ihod' => $this->valueFor($row, 'ihod'),
            'vendor_name' => $this->valueFor($row, 'vendor'),
            'style_name' => $this->valueFor($row, 'style'),
            'item_name' => $this->valueFor($row, 'item'),
            'qty' => $this->bookingQtyValueFor($row),
            'pp_qty' => $this->valueFor($row, 'pp_qty'),
            'uom' => $this->valueFor($row, 'uom'),
            'item_type' => $this->valueFor($row, 'item_type'),
            'description' => $this->valueFor($row, 'description'),
            'color' => $this->valueFor($row, 'color'),
            'size' => $this->valueFor($row, 'size'),
            'width' => $this->valueFor($row, 'width'),
            'fabric_cw' => $this->valueFor($row, 'fabric_cw'),
            'size_width' => $this->valueFor($row, 'size_width'),
            'supplier_article' => $this->valueFor($row, 'supplier_article'),
            'sap_code' => $this->valueFor($row, 'sap_code'),
            'consumption' => $this->valueFor($row, 'consumption'),
            'remarks' => $this->valueFor($row, 'remarks'),
        ];
    }

    protected function bookingQtyValueFor(ExcelRow $row): ?string
    {
        // Booking Qty = Materials Ordered (Supply Chain column). It is auto-filled
        // from Materials To Be Ordered and editable, so a value is normally there;
        // when it is empty or 0 the older Materials To Be Ordered logic applies.
        $orderedQty = $this->valueFor($row, 'materials_ordered');
        $orderedQtyNumber = $this->numericValue($orderedQty);
        if ($orderedQty !== null && $orderedQtyNumber !== null && abs($orderedQtyNumber) > 0.000001) {
            return $orderedQty;
        }

        $storedQty = $this->valueFor($row, 'qty');
        $storedQtyNumber = $this->numericValue($storedQty);

        // The workspace screen can show formula values live from source columns while
        // the saved formula cell can still be 0. Booking must use the same source
        // calculation as the workspace for "Materials to be Ordered".
        if ($storedQty !== null && trim((string) $storedQty) !== '' && ($storedQtyNumber === null || abs($storedQtyNumber) > 0.000001)) {
            return $storedQty;
        }

        $calculatedQty = $this->calculateMaterialsToBeOrderedQty($row);

        if ($calculatedQty !== null && abs($calculatedQty) > 0.000001) {
            return $this->formatBookingNumber($calculatedQty);
        }

        return $storedQty;
    }

    protected function calculateMaterialsToBeOrderedQty(ExcelRow $row): ?float
    {
        $sourceQty = $this->numericFormulaValueAny($row, [
            'bom_quantity',
            'customer_contract_quantity',
            'customer_po_quantity',
            'order_qty',
            'gmts_order_qty',
            'gmts_order_quantity',
        ]);

        if ($sourceQty <= 0) {
            return null;
        }

        $existingConsumptionInclYy = $this->numericFormulaValueAny($row, [
            'consumption_based_on_which_materials_order_including_yy',
            'consumption_incl_yy',
            'consumption_including_yy',
            'yy_waste',
        ]);

        if ($existingConsumptionInclYy > 0) {
            return round($existingConsumptionInclYy * $sourceQty, 0);
        }

        $bookingConsumption = $this->numericFormulaValueAny($row, [
            'booking_consumption_from_cad',
            'initial_consumption',
            'booking_yy',
            'consumption',
            'costing_yy_in_sms',
            'costing_yy',
        ]);

        if ($bookingConsumption <= 0) {
            return null;
        }

        $orderingWastage = $this->percentFormulaValue($this->formulaValueForKey($row, 'wastage_for_ordering_percent'));

        return round(($bookingConsumption * (1 + $orderingWastage)) * $sourceQty, 0);
    }

    protected function numericFormulaValueAny(ExcelRow $row, array $keys): float
    {
        $fallback = null;

        foreach ($keys as $key) {
            $value = $this->formulaValueForKey($row, $key);

            if ($value === null || trim((string) $value) === '') {
                continue;
            }

            $number = $this->numericValue($value);

            if ($number === null) {
                continue;
            }

            if (abs($number) > 0.000001) {
                return $number;
            }

            $fallback ??= $number;
        }

        return $fallback ?? 0.0;
    }

    protected function formulaValueForKey(ExcelRow $row, string $key): ?string
    {
        $candidates = collect([$key])
            ->merge($this->formulaAliases($key))
            ->map(fn ($alias) => $this->normalize($alias))
            ->filter()
            ->unique()
            ->values()
            ->all();

        foreach ($row->cells as $cell) {
            if (! $cell->header) {
                continue;
            }

            $value = trim((string) $cell->value);
            if ($value === '') {
                continue;
            }

            $headerKey = $this->normalize($cell->header->header_key);
            $headerName = $this->normalize($cell->header->header_name);
            $formulaKey = $this->normalize($cell->header->formula_key ?? '');

            if (in_array($headerKey, $candidates, true) || in_array($headerName, $candidates, true) || in_array($formulaKey, $candidates, true)) {
                return $value;
            }
        }

        return null;
    }

    protected function formulaAliases(string $key): array
    {
        return match ($key) {
            'bom_quantity' => ['BOM Quantity', 'BOM Qty', 'BOM Qnty'],
            'customer_contract_quantity' => ['Customer Contract Quantity', 'Customer Contract Qty', 'Customer PO Quantity', 'Order Qty', 'GMTS Order Qty', 'GMTS Order Quantity'],
            'customer_po_quantity' => ['Customer PO Quantity', 'Customer PO Qty'],
            'order_qty' => ['Order Qty', 'Order Quantity'],
            'gmts_order_qty' => ['GMTS Order Qty', 'GMTS Order Quantity', 'GMT Order Qty'],
            'gmts_order_quantity' => ['GMTS Order Quantity', 'GMTS Order Qty'],
            'booking_consumption_from_cad' => ['Booking Consumption from CAD', 'Booking Consumption', 'CAD Consumption', 'Booking Cons from CAD'],
            'initial_consumption' => ['Initial Consumption', 'Booking YY', 'Consumption'],
            'booking_yy' => ['Booking YY', 'Booking Consumption'],
            'consumption' => ['Consumption'],
            'costing_yy_in_sms' => ['Costing YY in SMS', 'Costing YY', 'YY in SMS', 'Costing YY SMS'],
            'costing_yy' => ['Costing YY', 'Costing YY in SMS'],
            'wastage_for_ordering_percent' => ['% Wastage for ordering', 'Wastage for ordering %', 'Waste %', 'Wastage %', 'Waste', 'Wastage Percent'],
            'consumption_based_on_which_materials_order_including_yy' => ['Consumption based on which materials order including YY', 'Consumption including YY', 'Consumption incl YY', 'YY + Waste %'],
            'consumption_incl_yy' => ['Consumption based on which materials order including YY', 'Consumption including YY', 'Consumption incl YY', 'YY + Waste %'],
            'consumption_including_yy' => ['Consumption including YY', 'Consumption incl YY'],
            'yy_waste' => ['YY + Waste %', 'YY Waste'],
            default => [],
        };
    }

    protected function percentFormulaValue($value): float
    {
        $number = $this->numericValue($value) ?? 0.0;

        return $number > 1 ? ($number / 100) : $number;
    }

    protected function formatBookingNumber(float $value): string
    {
        if (abs($value - round($value)) < 0.000001) {
            return (string) round($value);
        }

        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }

    protected function valueFor(ExcelRow $row, string $group): ?string
    {
        $aliases = collect($this->headerAliases($group))
            ->merge($this->headerNameAliases($group))
            ->map(fn ($alias) => $this->normalize($alias))
            ->unique()
            ->values()
            ->all();

        // STYLE: the aliases are listed in order of preference, and a contract
        // number is only the last resort. Taking whichever matching cell came
        // first in the row put the contract number (HAPLANN/SUM27/11) in the
        // booking's Style No whenever its column sat before Style Name.
        //
        // COLOR: the same trap. The PO is for the material, so Material Color wins;
        // GMTS Color, a column further left, is used only when there is no other.
        if (in_array($group, ['style', 'color'], true)) {
            $rank = array_flip($aliases);
            $best = null;
            $bestRank = PHP_INT_MAX;

            foreach ($row->cells as $cell) {
                $value = trim((string) $cell->value);

                if (! $cell->header || $value === '') {
                    continue;
                }

                $r = min(
                    $rank[$this->normalize($cell->header->header_key)] ?? PHP_INT_MAX,
                    $rank[$this->normalize($cell->header->header_name)] ?? PHP_INT_MAX
                );

                if ($r < $bestRank) {
                    $bestRank = $r;
                    $best = $value;
                }
            }

            if ($best !== null) {
                return $best;
            }
        }

        foreach ($row->cells as $cell) {
            if (! $cell->header) {
                continue;
            }

            $value = trim((string) $cell->value);
            if ($value === '') {
                continue;
            }

            $headerKey = $this->normalize($cell->header->header_key);
            $headerName = $this->normalize($cell->header->header_name);

            if (in_array($headerKey, $aliases, true) || in_array($headerName, $aliases, true)) {
                return $value;
            }
        }

        foreach ($row->cells as $cell) {
            if (! $cell->header) {
                continue;
            }

            $value = trim((string) $cell->value);
            if ($value === '') {
                continue;
            }

            $headerKey = $this->normalize($cell->header->header_key);
            $headerName = $this->normalize($cell->header->header_name);

            if ($this->fallbackMatch($group, $headerKey) || $this->fallbackMatch($group, $headerName)) {
                return $value;
            }
        }

        return null;
    }

    protected function fallbackMatch(string $group, string $header): bool
    {
        return match ($group) {
            'buyer' => str_contains($header, 'buyer') && ! str_contains($header, 'liability') && ! str_contains($header, 'value'),
            'season' => str_contains($header, 'season'),
            'vendor' => str_contains($header, 'vendor') || str_contains($header, 'supplier'),
            'ihod' => str_contains($header, 'contract_shipment_date'),
            'style' => str_contains($header, 'style') || str_contains($header, 'order_style') || str_contains($header, 'contract_number'),
            'item' => str_contains($header, 'material_type') || str_contains($header, 'item_name') || str_contains($header, 'material_description') || str_contains($header, 'description') || str_contains($header, 'sap_code'),
            'qty' => str_contains($header, 'materials_to_be_ordered')
                || str_contains($header, 'material_to_be_ordered')
                || str_contains($header, 'materials_to_be_order')
                || str_contains($header, 'material_to_be_order')
                || str_contains($header, 'materials_order_qty')
                || str_contains($header, 'material_order_qty')
                || str_contains($header, 'booking_qty')
                || str_contains($header, 'booking_quantity'),
            'pp_qty' => str_contains($header, 'pp_qty')
                || str_contains($header, 'p_p_qty')
                || str_contains($header, 'pp_quantity')
                || str_contains($header, 'p_p_quantity')
                || (str_contains($header, 'pp') && (str_contains($header, 'qty') || str_contains($header, 'quantity'))),
            'uom' => str_contains($header, 'uom') || str_contains($header, 'unit'),
            'item_type' => str_contains($header, 'item_type') || str_contains($header, 'material_type'),
            'description' => str_contains($header, 'description'),
            'color' => str_contains($header, 'color') || str_contains($header, 'colour'),
            'material_color' => (str_contains($header, 'color') || str_contains($header, 'colour')) && ! str_contains($header, 'gmts') && ! str_contains($header, 'garment'),
            'gmts_color' => str_contains($header, 'gmts') && (str_contains($header, 'color') || str_contains($header, 'colour')),
            'size' => (str_contains($header, 'size') || str_contains($header, 'measurement')) && ! str_contains($header, 'width') && ! str_contains($header, 'size_width'),
            'width' => str_contains($header, 'width') && ! str_contains($header, 'size_width'),
            'fabric_cw' => str_contains($header, 'fabric_cw') || (str_contains($header, 'fabric') && str_contains($header, 'cw')),
            'size_width' => str_contains($header, 'size_width') || str_contains($header, 'size_or_width') || str_contains($header, 'size_and_width') || str_contains($header, 'size_width'),
            'supplier_article' => str_contains($header, 'article') || str_contains($header, 'sap_code'),
            'sap_code' => str_contains($header, 'sap_code') || str_contains($header, 'sapcode'),
            'consumption' => str_contains($header, 'consumption') || str_contains($header, 'bulk_cons'),
            'remarks' => str_contains($header, 'remarks') || str_contains($header, 'comments'),
            'po_no' => str_contains($header, 'material_po_number')
                || str_contains($header, 'material_po_no')
                || str_contains($header, 'material_purchase_order_number')
                || str_contains($header, 'material_purchase_order_no'),
            'po_date' => str_contains($header, 'po_date') || str_contains($header, 'material_po_date'),
            default => false,
        };
    }

    protected function headerAliases(string $group): array
    {
        return match ($group) {
            'buyer' => ['buyer_name', 'buyer'],
            'season' => ['season_name', 'season'],
            'vendor' => ['vendor_name', 'supplier_name', 'supplier', 'vendor'],
            'ihod' => ['contract_shipment_date'],
            'style' => ['style_name', 'style_no', 'style_order', 'order_style_no', 'order_style', 'initial_contract_number', 'contract_number', 'sales_contract'],
            'item' => ['material_type', 'item_name', 'item', 'material_description', 'description', 'sap_code'],
            'qty' => [
                    'materials_to_be_ordered',
                    'material_to_be_ordered',
                    'materials_to_be_order',
                    'material_to_be_order',
                    'materials_order_qty',
                    'material_order_qty',
                    'booking_qty',
                    'booking_quantity',
                ],
            // Exact match only: Booking Qty follows the Supply Chain "Materials
            // Ordered" column (never "Materials To Be Ordered").
            'materials_ordered' => ['materials_ordered', 'material_ordered'],
            'pp_qty' => ['pp_qty', 'p_p_qty', 'pp_quantity', 'p_p_quantity', 'pp'],
            'uom' => ['uom', 'unit'],
            'item_type' => ['item_type', 'material_type'],
            'description' => ['description', 'material_description'],
            'color' => ['material_color', 'color', 'colour', 'gmts_color_name'],
            // Filters only: the material's own colour, and the garment (GMTS) colour it is for.
            'material_color' => ['material_color'],
            'gmts_color' => ['gmts_color_name', 'gmts_color'],
            'size' => ['size', 'item_size', 'material_size', 'auto_size'],
            'width' => ['width', 'item_width', 'material_width', 'fabric_width', 'cuttable_width'],
            'fabric_cw' => ['fabric_cw', 'fabric_c_w', 'fabriccw', 'fab_cw'],
            'size_width' => ['size_width', 'size_or_width', 'size_and_width', 'size_width_value'],
            'supplier_article' => ['supplier_article', 'article', 'sap_code'],
            'sap_code' => ['sap_code', 'sapcode'],
            'consumption' => ['bulk_cons', 'consumption', 'booking_consumption_from_cad', 'consumption_based_on_which_materials_order_including_yy'],
            'remarks' => ['remarks', 'comments', 'merchant_remarks'],
            'po_no' => [
                    'material_po_number',
                    'material_po_no',
                    'material_purchase_order_number',
                    'material_purchase_order_no',
                ],
            'po_date' => ['po_date', 'material_po_date'],
            default => [],
        };
    }

    protected function headerNameAliases(string $group): array
    {
        return match ($group) {
            'buyer' => ['Buyer Name'],
            'season' => ['Season Name'],
            'vendor' => ['Vendor Name', 'Supplier'],
            'ihod' => ['Contract Shipment Date'],
            'po_no' => ['Material PO Number', 'Material PO No', 'Material Purchase Order', 'Material Purchase Order Number'],
            'po_date' => ['PO Date', 'Material PO Date'],
            'materials_ordered' => ['Materials Ordered', 'Material Ordered'],
            'qty' => [
                'Materials to be Ordered',
                'Material to be Ordered',
                'Materials To Be Ordered',
                'Material To Be Ordered',
                'Material Qty to be Ordered',
                'Booking Qty',
                'Booking Quantity',
            ],
            'pp_qty' => ['PP Qty', 'P/P Qty', 'PP Quantity', 'P/P Quantity'],
            'size' => ['Size', 'Item Size', 'Material Size'],
            'width' => ['Width', 'Item Width', 'Material Width', 'Fabric Width'],
            'fabric_cw' => ['Fabric CW', 'FABRIC CW', 'Fabric C/W', 'Fabric C W'],
            'sap_code' => ['SAP Code', 'SAP CODE', 'Sap Code'],
            'size_width' => ['Size / Width', 'Size & Width', 'Size Width'],
            default => [],
        };
    }

    protected function makeCode(?string $value, int $length): string
    {
        $value = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) $value));

        if ($value === '') {
            $value = str_repeat('X', $length);
        }

        return str_pad(substr($value, 0, $length), $length, 'X');
    }

    protected function makeSeasonCode(?string $value): string
    {
        $value = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) $value));

        if ($value === '') {
            return 'XXXX';
        }

        return str_pad(substr($value, -4), 4, 'X', STR_PAD_LEFT);
    }

    /**
     * PO number for a new booking: the user's manual number when the admin switch is on and
     * the field is filled, otherwise the automatic one. A manual number must be unique.
     */
    protected function resolvePoNo(?Request $request, string $buyerCode, string $seasonCode): string
    {
        $manual = trim((string) ($request?->input('manual_po_no') ?? ''));

        if ($manual === '' || (int) \App\Models\AppSetting::get('booking_manual_po_enabled', 0) !== 1) {
            return $this->makeUniquePoNo($buyerCode, $seasonCode);
        }

        if (mb_strlen($manual) > 60) {
            throw \Illuminate\Validation\ValidationException::withMessages(['manual_po_no' => 'Manual PO number may not be longer than 60 characters.']);
        }

        if (BookingPo::whereRaw('lower(po_no) = ?', [mb_strtolower($manual)])->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['manual_po_no' => 'PO number "' . $manual . '" already exists. Use a different number.']);
        }

        return $manual;
    }

    protected function makeUniquePoNo(string $buyerCode, string $seasonCode): string
    {
        $prefix = $buyerCode . $seasonCode;
        $lastPo = BookingPo::where('po_no', 'like', $prefix . '%')
            ->orderByDesc('po_no')
            ->value('po_no');

        $next = 1;
        if ($lastPo && preg_match('/(\d{4})$/', $lastPo, $matches)) {
            $next = ((int) $matches[1]) + 1;
        }

        do {
            $poNo = $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
            $next++;
        } while (BookingPo::where('po_no', $poNo)->exists());

        return $poNo;
    }

    protected function refreshBookingPoQtyFromSource(BookingPo $bookingPo): BookingPo
    {
        $bookingPo->loadMissing(['excelRow.cells.header']);

        if (! $bookingPo->excelRow) {
            return $bookingPo;
        }

        $rowData = $this->extractRowData($bookingPo->excelRow);
        $qty = $this->numericValue($rowData['qty'] ?? null);
        $ppQtyValue = trim((string) ($rowData['pp_qty'] ?? ''));

        if (($qty === null || $qty <= 0) && $ppQtyValue === '') {
            return $bookingPo;
        }

        $currentQty = $this->numericValue($bookingPo->qty);
        $bookingData = $bookingPo->booking_data ?: [];
        $changed = false;

        if ($qty !== null && $qty > 0 && ($currentQty === null || $currentQty <= 0)) {
            $bookingPo->qty = $qty;
            $changed = true;
        }

        if (! empty($bookingData['items']) && is_array($bookingData['items'])) {
            $firstItemQty = $this->numericValue($bookingData['items'][0]['booking_qty'] ?? null);

            if ($qty !== null && $qty > 0 && ($firstItemQty === null || $firstItemQty <= 0)) {
                $bookingData['items'][0]['booking_qty'] = $this->formatBookingNumber($qty);

                $supplier = $this->findSupplier($bookingPo->vendor_name);
                $tolerancePercent = (float) ($supplier?->tolerance_percent ?? 3);
                $bookingData['items'][0]['tolerance_qty'] = round(($qty * $tolerancePercent) / 100, 2);

                $bookingPo->booking_data = $bookingData;
                $changed = true;
            }

            if ($ppQtyValue !== '' && trim((string) ($bookingData['items'][0]['pp_qty'] ?? '')) === '') {
                $bookingData['items'][0]['pp_qty'] = $ppQtyValue;
                $bookingPo->booking_data = $bookingData;
                $changed = true;
            }
        }

        if ($changed) {
            $bookingPo->save();
        }

        return $bookingPo;
    }

    protected function defaultBookingData(BookingPo $bookingPo, ?array $sourceRows = null): array
    {
        $supplier = $this->findSupplier($bookingPo->vendor_name);
        $tolerancePercent = $supplier?->tolerance_percent ?? 3;

        if ($sourceRows === null && $bookingPo->relationLoaded('excelRow') && $bookingPo->excelRow) {
            $sourceRows = [$this->extractRowData($bookingPo->excelRow)];
        }

        if ($sourceRows === null) {
            $sourceRows = [[
                'style_name' => $bookingPo->style_name,
                'item_type' => $bookingPo->item_type,
                'item_name' => $bookingPo->item_name,
                'description' => $bookingPo->description,
                'color' => $bookingPo->color,
                'size' => null,
                'width' => null,
                'fabric_cw' => null,
                'size_width' => $bookingPo->size_width,
                'supplier_article' => $bookingPo->supplier_article,
                'consumption' => $bookingPo->consumption,
                'qty' => $bookingPo->qty,
                'pp_qty' => null,
                'uom' => $bookingPo->uom,
                'remarks' => $bookingPo->remarks,
                'vendor_name' => $bookingPo->vendor_name,
            ]];
        }

        $items = collect($sourceRows)
            ->map(fn (array $rowData) => $this->bookingLineItemFromData($rowData, $supplier, (float) $tolerancePercent))
            ->values();

        // Item-wise: all lines of one item sit together (POCKETING, then INTERLINING...),
        // each item keeping the original row order inside it. Strict mode keeps the
        // order of the source rows.
        if ($this->groupMode() === self::GROUP_MODE_ITEM) {
            $items = $items
                ->map(fn (array $item, int $i) => [$item, $i])
                ->sortBy(fn (array $pair) => [mb_strtolower(trim((string) ($pair[0]['item_name'] ?? ''))), mb_strtolower(trim((string) ($pair[0]['description'] ?? ''))), $pair[1]])
                ->map(fn (array $pair) => $pair[0])
                ->values();
        }

        // Same material on several source rows is one PO line.
        $items = \App\Support\BookingLineMerger::merge($items->all());

        if (empty($items)) {
            $items = [$this->bookingLineItemFromData([], $supplier, (float) $tolerancePercent)];
        }

        $firstItem = $items[0] ?? [];
        $styleList = collect($items)->pluck('style_order')->filter()->unique()->take(3)->implode(', ');
        $itemTypeList = collect($items)->pluck('item_type')->filter()->unique()->take(3)->implode(', ');

        // Bill To / Ship To come from the saved list for this buyer.
        $buyerId = $this->instructionBuyerIdForBooking($bookingPo);
        $billTo = BookingDeliveryDestination::defaultBillTo($buyerId);
        $shipTo = BookingDeliveryDestination::defaultShipTo($buyerId);

        return [
            'to' => $supplier?->display_name ?: ($bookingPo->vendor_name ?: '[Supplier company name]'),
            'date' => optional($bookingPo->generated_at ?: now())->dmy(),
            // NoOverflow: 31 Jan + 1 month is 28 Feb, not 3 Mar — the same
            // clamp the form's ex-mill autofill (_ex-mill-autofill) applies.
            'required_ex_mill' => optional($bookingPo->generated_at ?: now())->copy()->addMonthNoOverflow()->dmy(),
            'attn' => $supplier?->contact_person ?: '[Contact person]',
            'buyer' => $bookingPo->buyer_name ?: '[Buyer name]',
            'email' => $supplier?->email ?: '[Supplier email]',
            'address' => $supplier?->full_address ?: '',
            'season' => $bookingPo->season_name ?: '[Season]',
            'from' => optional($bookingPo->generatedBy)->name ?: optional(auth()->user())->name ?: '[Supply-chain user]',
            'po_number' => $bookingPo->po_no,
            'supplier' => $supplier?->display_name ?: ($bookingPo->vendor_name ?: '[Supplier legal name]'),
            'incoterm' => $supplier?->incoterm ?: '',
            'item_type' => $itemTypeList ?: ($bookingPo->item_type ?: ($supplier?->item_type ?: '[Fabric / Zipper / Hook & Bar / Trim / Interlining / Scrim]')),
            'ship_mode' => $supplier?->ship_mode ?: '',
            'order_style_no' => $styleList ?: ($bookingPo->style_name ?: '[Order or style no]'),
            'tolerance' => $tolerancePercent ? $tolerancePercent . '% - no shortage' : '3% - no shortage',
            'consignee' => $billTo?->details ?? '',
            'delivery_destination_id' => $shipTo ? (string) $shipTo->id : '',
            'delivery_destination_name' => $shipTo?->title ?? '',
            'delivery_destination_details' => $shipTo?->details ?? '',
            'items' => $items,
            'notes' => $this->defaultInstructionTexts($buyerId),
            'best_regards' => optional($bookingPo->generatedBy)->name ?: optional(auth()->user())->name ?: '[Supply-chain user]',
        ];
    }

    protected function bookingLineItemFromData(array $rowData, ?Supplier $supplier, float $tolerancePercent): array
    {
        $qty = $this->numericValue($rowData['qty'] ?? null) ?? 0;
        $toleranceQty = $qty > 0 ? round(($qty * $tolerancePercent) / 100, 2) : null;
        [$size, $width] = $this->sizeWidthPairForItem($rowData);

        return [
            // The sheet row this line came from, so the preview can take it off the PO.
            'row_id' => $rowData['row_id'] ?? null,
            'style_order' => $rowData['style_name'] ?? '[Style]',
            'item_type' => $rowData['item_type'] ?? ($rowData['item_name'] ?? ($supplier?->item_type ?: '[Type]')),
            'item_name' => $rowData['item_name'] ?? '[Item]',
            'description' => $rowData['description'] ?? '[Description]',
            'color' => $rowData['color'] ?? '[Color]',
            'size' => $size,
            'width' => $width,
            'fabric_cw' => ($cw = trim((string) ($rowData['fabric_cw'] ?? ''))) !== '' ? $cw : 'N/A',
            'size_width' => trim((string) ($rowData['size_width'] ?? '')),
            // Blank when the sheet has no code: the vendor's name is not an article.
            'supplier_article' => $rowData['supplier_article'] ?? '',
            'bulk_cons' => $rowData['consumption'] ?? '1.00',
            'booking_qty' => $qty,
            'tolerance_qty' => $toleranceQty,
            'pp_qty' => $rowData['pp_qty'] ?? '',
            'uom' => $rowData['uom'] ?? 'Pcs',
            'remarks' => $rowData['remarks'] ?? '',
        ];
    }

    protected function sizeWidthPairForItem(array $rowData): array
    {
        $size = trim((string) ($rowData['size'] ?? ''));
        $width = trim((string) ($rowData['width'] ?? ''));
        $combined = trim((string) ($rowData['size_width'] ?? ''));

        $isBlank = fn ($value): bool => trim((string) $value) === '' || in_array($this->normalize($value), ['na', 'n_a', 'none', 'nil', 'blank', 'empty', '0', '-', '--'], true);

        if ($isBlank($size)) {
            $size = '';
        }

        if ($isBlank($width)) {
            $width = '';
        }

        if ($isBlank($combined)) {
            $combined = '';
        }

        if ($combined !== '' && ($size === '' || $width === '')) {
            if ($this->itemUsuallyUsesWidth($rowData)) {
                $width = $width !== '' ? $width : $combined;
            } else {
                $size = $size !== '' ? $size : $combined;
            }
        }

        return [$size !== '' ? $size : 'N/A', $width !== '' ? $width : 'N/A'];
    }

    protected function itemUsuallyUsesWidth(array $item): bool
    {
        $text = $this->normalize(implode(' ', [
            $item['item_name'] ?? '',
            $item['item_type'] ?? '',
            $item['description'] ?? '',
        ]));

        $widthKeywords = [
            'fabric', 'shell', 'lining', 'interlining', 'scrim', 'fusing', 'mesh',
            'tape', 'elastic', 'lace', 'rib', 'webbing', 'cord', 'drawcord', 'thread',
        ];

        foreach ($widthKeywords as $keyword) {
            if (str_contains($text, $keyword)) {
                return true;
            }
        }

        return false;
    }

    protected function bookingData(BookingPo $bookingPo): array
    {
        $bookingPo = $this->refreshBookingPoQtyFromSource($bookingPo);
        $defaults = $this->defaultBookingData($bookingPo->loadMissing('generatedBy'));
        $stored = $bookingPo->booking_data ?: [];

        // A saved PO keeps the Ship To it was made with: one saved later for the
        // buyer must not appear on a PO that is already issued.
        if ($stored !== []) {
            $defaults['delivery_destination_id'] = '';
            $defaults['delivery_destination_name'] = '';
            $defaults['delivery_destination_details'] = '';
        }

        $data = array_replace_recursive($defaults, $stored);

        if (empty($data['items'])) {
            $data['items'] = $defaults['items'];
        }

        if (empty($data['notes'])) {
            $data['notes'] = $defaults['notes'];
        }

        $defaultItems = $defaults['items'] ?? [];
        $vendorNames = [$bookingPo->vendor_name, $data['to'] ?? null, $data['supplier'] ?? null];

        $data['items'] = collect($data['items'] ?? [])
            ->map(function ($item, $index) use ($defaultItems, $vendorNames) {
                $item = is_array($item) ? $item : [];
                $item['supplier_article'] = BookingPo::articleUnlessVendorName($item['supplier_article'] ?? null, $vendorNames);

                if (trim((string) ($item['pp_qty'] ?? '')) === '' && trim((string) ($defaultItems[$index]['pp_qty'] ?? '')) !== '') {
                    $item['pp_qty'] = $defaultItems[$index]['pp_qty'];
                }

                [$size, $width] = $this->sizeWidthPairForItem($item);
                $item['size'] = $size;
                $item['width'] = $width;

                return $item;
            })
            ->values()
            ->all();

        // Older POs hold one line per source row; show them merged too.
        $data['items'] = \App\Support\BookingLineMerger::merge($data['items']);

        return $data;
    }


    protected function bookingDataWithLatestSource(BookingPo $bookingPo): array
    {
        $data = $this->bookingData($bookingPo);
        $bookingPo->loadMissing(['excelRow.cells.header']);

        if (! $bookingPo->excelRow) {
            return $data;
        }

        // The PO's own source row is not always on the first line: lines are sorted
        // by item and colour. Refresh the line that row belongs to.
        $lineIndex = 0;
        foreach (array_values($data['items'] ?? []) as $index => $item) {
            if (in_array((int) $bookingPo->excel_row_id, $this->sourceRowIdsOfLine($item), true)) {
                $lineIndex = $index;
                break;
            }
        }

        $data = $this->mergeLatestSourceIntoBookingData($data, $this->extractRowData($bookingPo->excelRow), $lineIndex);

        return $this->refreshLineColoursFromSource($data, $lineIndex);
    }

    /** @return list<int> the sheet rows a PO line was built from */
    protected function sourceRowIdsOfLine(array $item): array
    {
        return array_values(array_unique(array_filter(array_map('intval', (array) ($item['row_ids'] ?? [$item['row_id'] ?? null])))));
    }

    /**
     * Take the colour (and a missing SAP code) of every PO line from its own sheet rows. A line that holds rows of
     * different material colours (merged when the PO carried the GMTS colour) becomes one
     * line per colour, each with its own quantity.
     */
    protected function refreshLineColoursFromSource(array $data, int $primaryIndex): array
    {
        $items = array_values($data['items'] ?? []);
        $rows = ExcelRow::with(['cells.header', 'excelFile'])
            ->whereIn('id', collect($items)->flatMap(fn ($item) => $this->sourceRowIdsOfLine($item))->unique()->all())
            ->get()
            ->keyBy('id');

        $sum = fn ($lineRows, callable $read) => $lineRows->sum(fn (ExcelRow $row) => $this->numericValue($read($row)) ?? 0);
        $refreshed = [];

        foreach ($items as $index => $item) {
            $lineRows = collect($this->sourceRowIdsOfLine($item))->map(fn (int $id) => $rows->get($id))->filter();
            $byColour = $lineRows->groupBy(fn (ExcelRow $row) => mb_strtolower($this->normalizeSnapshotValue($this->valueFor($row, 'color'))));

            foreach ($byColour as $colourRows) {
                $line = $item;
                $colour = $this->normalizeSnapshotValue($this->valueFor($colourRows->first(), 'color'));

                if ($colour !== '') {
                    $line['color'] = $colour;
                }

                // A SAP code typed in the Workspace after the PO was made fills the line's blank one.
                if (trim((string) ($line['supplier_article'] ?? '')) === '') {
                    $line['supplier_article'] = $colourRows
                        ->map(fn (ExcelRow $row) => $this->normalizeSnapshotValue($this->valueFor($row, 'supplier_article')))
                        ->filter()->unique()->implode(', ');
                }

                // The primary line was just given one row's quantity; a line of several rows needs their total.
                if ($byColour->count() > 1 || ($index === $primaryIndex && $lineRows->count() > 1)) {
                    $lineQty = $sum($lineRows, fn (ExcelRow $row) => $this->bookingQtyValueFor($row));
                    $qty = $sum($colourRows, fn (ExcelRow $row) => $this->bookingQtyValueFor($row));
                    $ppQty = $sum($colourRows, fn (ExcelRow $row) => $this->valueFor($row, 'pp_qty'));

                    $line['row_ids'] = $colourRows->pluck('id')->all();
                    $line['row_id'] = $line['row_ids'][0];
                    $line['booking_qty'] = round($qty, 4);
                    $line['pp_qty'] = $ppQty > 0 ? round($ppQty, 4) : $this->normalizeSnapshotValue($this->valueFor($colourRows->first(), 'pp_qty'));
                    if ($lineQty > 0 && $this->numericValue($item['tolerance_qty'] ?? null) !== null) {
                        $line['tolerance_qty'] = round($this->numericValue($item['tolerance_qty']) * $qty / $lineQty, 2);
                    }
                }

                $refreshed[] = $line;
            }

            if ($byColour->isEmpty()) {
                $refreshed[] = $item;
            }
        }

        $data['items'] = $refreshed;

        return $data;
    }

    protected function mergeLatestSourceIntoBookingData(array $data, array $rowData, int $lineIndex = 0): array
    {
        $value = fn (string $key): string => $this->normalizeSnapshotValue($rowData[$key] ?? null);
        $setIfPresent = function (string $dataKey, string $sourceKey) use (&$data, $value) {
            $sourceValue = $value($sourceKey);
            if ($sourceValue !== '') {
                $data[$dataKey] = $sourceValue;
            }
        };

        $setIfPresent('buyer', 'buyer_name');
        $setIfPresent('season', 'season_name');
        $setIfPresent('order_style_no', 'style_name');
        $setIfPresent('item_type', 'item_type');

        $vendorName = $value('vendor_name');
        if ($vendorName !== '') {
            $data['to'] = $vendorName;
            $data['supplier'] = $vendorName;
        }

        $items = array_values($data['items'] ?? []);
        $item = is_array($items[$lineIndex] ?? null) ? $items[$lineIndex] : [];
        [$size, $width] = $this->sizeWidthPairForItem($rowData);

        foreach ([
            'style_name' => 'style_order',
            'item_type' => 'item_type',
            'item_name' => 'item_name',
            'description' => 'description',
            'color' => 'color',
            'fabric_cw' => 'fabric_cw',
            'supplier_article' => 'supplier_article',
            'consumption' => 'bulk_cons',
            'qty' => 'booking_qty',
            'pp_qty' => 'pp_qty',
            'uom' => 'uom',
            'remarks' => 'remarks',
        ] as $sourceKey => $itemKey) {
            $sourceValue = $value($sourceKey);
            if ($sourceValue !== '') {
                $item[$itemKey] = $sourceValue;
            }
        }

        if ($size !== 'N/A') {
            $item['size'] = $size;
        }

        if ($width !== 'N/A') {
            $item['width'] = $width;
        }

        $sizeWidth = $value('size_width');
        if ($sizeWidth !== '') {
            $item['size_width'] = $sizeWidth;
        }

        $items[$lineIndex] = $item;
        $data['items'] = $items;

        return $data;
    }

    protected function applyLatestSourceDataToBookingPo(BookingPo $bookingPo): BookingPo
    {
        $bookingPo = $bookingPo->fresh(['excelRow.cells.header', 'generatedBy']) ?: $bookingPo;

        if (! $bookingPo->excelRow) {
            return $this->refreshBookingPoQtyFromSource($bookingPo);
        }

        $data = $this->bookingDataWithLatestSource($bookingPo);
        $firstItem = $data['items'][0] ?? [];

        $bookingPo->update([
            'booking_data' => $data,
            'buyer_name' => $data['buyer'] ?? $bookingPo->buyer_name,
            'season_name' => $data['season'] ?? $bookingPo->season_name,
            'vendor_name' => $data['to'] ?? $bookingPo->vendor_name,
            'style_name' => $firstItem['style_order'] ?? $bookingPo->style_name,
            'item_name' => $firstItem['item_name'] ?? $bookingPo->item_name,
            'qty' => $this->poQtyFromItems($data['items'] ?? [], $bookingPo->qty),
            'uom' => $firstItem['uom'] ?? $bookingPo->uom,
            'item_type' => $firstItem['item_type'] ?? $bookingPo->item_type,
            'description' => $firstItem['description'] ?? $bookingPo->description,
            'color' => $firstItem['color'] ?? $bookingPo->color,
            'size_width' => trim(((string) ($firstItem['size'] ?? '')) . ' ' . ((string) ($firstItem['width'] ?? ''))) ?: ($firstItem['size_width'] ?? $bookingPo->size_width),
            'supplier_article' => $firstItem['supplier_article'] ?? $bookingPo->supplier_article,
            'consumption' => $this->numericValue($firstItem['bulk_cons'] ?? $bookingPo->consumption),
            'remarks' => $firstItem['remarks'] ?? $bookingPo->remarks,
        ]);

        return $bookingPo->fresh(['excelRow.cells.header', 'generatedBy']) ?: $bookingPo;
    }

    protected function findSupplier(?string $vendorName): ?Supplier
    {
        $vendorName = trim((string) $vendorName);

        if ($vendorName === '') {
            return null;
        }

        // Prefer a usable (approved, active) vendor, but fall back to any record of
        // that name: a vendor learned from an earlier PO starts as a draft, and its
        // saved ATTN / e-mail / address must still pre-fill the next booking. This
        // is only a pre-fill; whether the vendor may be used is checked elsewhere.
        return $this->vendorLookup($vendorName, true) ?: $this->findSupplierAnyStatus($vendorName);
    }

    /**
     * Vendor master record for a name, whatever its status. Used to explain WHY a
     * vendor cannot be used (blocked, expired ...) and to avoid creating a duplicate.
     */
    protected function findSupplierAnyStatus(?string $vendorName, bool $exactOnly = false): ?Supplier
    {
        $vendorName = trim((string) $vendorName);

        if ($vendorName === '') {
            return null;
        }

        // An exact name / legal name / code always wins over a partial match, and an active one over an inactive one.
        $exact = Supplier::query()
            ->where(fn ($q) => $q->where('supplier_name', $vendorName)->orWhere('legal_name', $vendorName)->orWhere('supplier_code', $vendorName))
            ->orderByDesc('is_active')->first();

        return $exact ?: ($exactOnly ? null : $this->vendorLookup($vendorName, false));
    }

    private function vendorLookup(string $vendorName, bool $onlySelectable): ?Supplier
    {
        return Supplier::query()
            ->when($onlySelectable, fn ($q) => $q->selectable())
            ->where(function ($query) use ($vendorName) {
                // whereLike compiles to ILIKE on PostgreSQL, where a plain LIKE
                // is case-sensitive. The exact matches above stay as they are:
                // changing those would widen how a vendor is resolved, which is
                // a behaviour change rather than an engine fix.
                $query->where('supplier_name', $vendorName)
                    ->orWhere('legal_name', $vendorName)
                    ->orWhere('supplier_code', $vendorName)
                    ->orWhereLike('supplier_name', '%' . $vendorName . '%')
                    ->orWhereLike('legal_name', '%' . $vendorName . '%');
            })
            ->first();
    }

    /**
     * Which buyer's instructions this PO is allowed to print, or null when the
     * buyer cannot be identified.
     *
     * THIS IS NOT AN ACCESS GATE AND MUST NEVER BE REUSED AS ONE. Compare
     * assertBuyerAccessForRow(), which deliberately refuses to look at
     * booking_pos.buyer_name because that column is free text a merchant can
     * edit — a gate reading it is a gate anyone can type their way through.
     * The question here is different in kind: not "may this user see this PO"
     * but "which boilerplate paragraph belongs on this document". Getting it
     * wrong prints the wrong sentence, it does not leak a record, and the
     * file's buyer_id is set on only one of three live BOM files, so a
     * buyer_id-only resolver would leave almost every PO unscoped and the leak
     * unfixed. Hence the name match — and hence this comment, so nobody
     * mistakes it for the other thing.
     *
     * Resolution order:
     *   1. the BOM file's buyer_id — a real FK, trusted when present
     *   2. the booking's buyer name against buyers.buyer_name
     *   3. null
     *
     * withTrashed(), because six of the nine buyers are soft-deleted and two
     * of those (HUMANA, NEXT) still appear on live booking POs. Without it
     * those POs would silently resolve to null.
     */
    protected function instructionBuyerIdForBooking(?BookingPo $bookingPo = null, array $bookingData = []): ?int
    {
        if ($bookingPo) {
            $bookingPo->loadMissing('excelFile');

            if ($fileBuyerId = $bookingPo->excelFile?->buyer_id) {
                return (int) $fileBuyerId;
            }
        }

        return Buyer::idForName($bookingData['buyer'] ?? $bookingPo?->buyer_name);
    }

    /**
     * The tick list under "Add extra suggested instructions".
     *
     * Two filters, and they answer different questions:
     *
     *   forBuyer()   may this instruction appear on this PO at all
     *   notes        is it already on this PO, making the tick a no-op
     *
     * The second is computed against the CURRENT notes rather than against
     * is_default. Every default starts out in the notes, so a fresh preview
     * lists nothing to tick — but a user who deletes a default line gets it
     * back as tickable instead of having to retype it from memory.
     */
    protected function bookingInstructionOptions(?BookingPo $bookingPo = null, array $bookingData = [])
    {
        if (! Schema::hasTable('booking_instructions')) {
            return collect();
        }

        $alreadyOnPo = collect($bookingData['notes'] ?? [])
            ->map(fn ($note) => $this->normalize($note))
            ->filter()
            ->all();

        return BookingInstruction::query()
            ->where('is_active', true)
            ->forBuyer($this->instructionBuyerIdForBooking($bookingPo, $bookingData))
            ->orderBy('sort_order')
            ->orderBy('instruction')
            ->get()
            ->reject(fn (BookingInstruction $row) => in_array($this->normalize($row->instruction), $alreadyOnPo, true))
            ->values();
    }

    /**
     * Supply Chain adds a Bill To / Ship To place for one buyer straight from the booking preview.
     */
    public function storeDestination(Request $request)
    {
        $data = $request->validate([
            'buyer_id' => ['nullable', 'integer', 'exists:buyers,id'],
            'kind' => ['nullable', 'in:ship_to,bill_to'],
            'title' => ['required', 'string', 'max:255'],
            'details' => ['required', 'string', 'max:2000'],
        ]);

        // Without a buyer the place would open to every buyer's PO.
        abort_if(empty($data['buyer_id']) && $request->user()->isBuyerConfined(), 403, 'This buyer is not in the Buyers list yet. Ask Admin to add it first.');
        $this->assertBuyerAccess(isset($data['buyer_id']) ? (int) $data['buyer_id'] : null);

        $destination = BookingDeliveryDestination::create([
            'buyer_id' => $data['buyer_id'] ?? null,
            'kind' => $data['kind'] ?? 'ship_to',
            'title' => trim($data['title']),
            'details' => trim($data['details']),
            'is_active' => true,
            'sort_order' => 50,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Destination added.',
            'destination' => ['id' => $destination->id, 'title' => $destination->title, 'details' => $destination->details],
        ]);
    }

    protected function deliveryDestinationOptions()
    {
        if (! Schema::hasTable('booking_delivery_destinations')) {
            return collect();
        }

        return BookingDeliveryDestination::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('title')
            ->get();
    }

    protected function applyDeliveryDestinationDefaults(array $data): array
    {
        $destinationId = (int) ($data['delivery_destination_id'] ?? 0);

        if ($destinationId <= 0 || ! Schema::hasTable('booking_delivery_destinations')) {
            return $data;
        }

        $destination = BookingDeliveryDestination::query()
            ->where('is_active', true)
            ->whereKey($destinationId)
            ->first();

        if (! $destination || ! $this->allowsBuyerAccess($destination->buyer_id === null ? null : (int) $destination->buyer_id)) {
            return $data;
        }

        $data['delivery_destination_id'] = (string) $destination->id;
        $data['delivery_destination_name'] = $this->cleanText($data['delivery_destination_name'] ?? null) ?: $destination->title;
        $data['delivery_destination_details'] = $this->cleanText($data['delivery_destination_details'] ?? null) ?: $destination->details;

        return $data;
    }

    /**
     * The instructions that print on a new PO without being asked for.
     *
     * NO TEXT FALLBACK. This used to return six hardcoded instructions when the
     * table came back empty — the original migration seed, which the business
     * has since replaced entirely (two of those six were deleted outright). A
     * stale paragraph printing on a live PO to a supplier looks exactly like
     * correct output: no error, nothing to notice, and the supplier follows an
     * instruction the company retired. An empty notes block is visible on the
     * preview before the PO is generated, so the user can act on it.
     *
     * The Schema::hasTable() guard stays; that one covers a real case, a fresh
     * install part-way through migrating.
     */
    protected function defaultInstructionTexts(?int $buyerId = null): array
    {
        if (! Schema::hasTable('booking_instructions')) {
            return [];
        }

        return BookingInstruction::query()
            ->where('is_active', true)
            ->where('is_default', true)
            ->forBuyer($buyerId)
            ->orderBy('sort_order')
            ->pluck('instruction')
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Resolve ticked instruction ids back to their text.
     *
     * forBuyer() is applied here as well as on the tick list that produced the
     * ids. The list is what a user sees; this is what actually reaches the
     * document, and a submitted id is just a number in a form post. Filtering
     * both ends means a hand-edited request cannot put another buyer's clause
     * on a PO.
     */
    protected function instructionTextsByIds(array $ids, ?int $buyerId = null): array
    {
        $ids = collect($ids)->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();

        if (empty($ids) || ! Schema::hasTable('booking_instructions')) {
            return [];
        }

        return BookingInstruction::query()
            ->whereIn('id', $ids)
            ->where('is_active', true)
            ->forBuyer($buyerId)
            ->orderBy('sort_order')
            ->pluck('instruction')
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Add a user-written instruction to the shared suggestion library.
     *
     * MATCHED ON NORMALISED TEXT, not on the exact string. firstOrCreate() on
     * the raw text treated "…before bulk production." and "…before bulk
     * production" as two different instructions, so the library grew a near
     * duplicate every time someone retyped a line with different punctuation —
     * and Supply Chain can add to this list but cannot delete from it, so the
     * duplicates were permanent and they crowd the tick list.
     *
     * Compared in PHP over the whole table rather than in SQL: normalize()
     * strips punctuation and case in a way no portable expression reproduces
     * across MySQL and PostgreSQL, and the table holds single-figure rows.
     *
     * Saved as GLOBAL (buyer_id null), which is what it did before. Whether a
     * suggestion written while working a Hugo Boss PO should inherit that buyer
     * is a real question, but it is a behaviour change nobody has asked for
     * yet, so it is deliberately not made here.
     */
    protected function saveCommonInstruction(string $instruction): BookingInstruction
    {
        $normalized = $this->normalize($instruction);

        $existing = BookingInstruction::query()
            ->get()
            ->first(fn (BookingInstruction $row) => $this->normalize($row->instruction) === $normalized);

        if ($existing) {
            return $existing;
        }

        return BookingInstruction::create([
            'instruction' => $instruction,
            'is_default' => false,
            'is_active' => true,
            'sort_order' => (int) (BookingInstruction::max('sort_order') ?? 0) + 10,
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);
    }

    protected function requestHasBookingEdits(Request $request): bool
    {
        foreach (['booking', 'items', 'notes', 'common_instruction_ids', 'save_suggestion', 'item_uom', 'highlight_rows'] as $key) {
            if ($request->has($key)) {
                return true;
            }
        }

        return false;
    }

    protected function validateBookingEditRequest(Request $request): array
    {
        return $request->validate([
            'booking' => ['nullable', 'array'],
            'items' => ['nullable', 'array'],
            'items.*' => ['nullable', 'array'],
            'highlight_rows' => ['nullable', 'array'],
            'highlight_rows.*' => ['integer'],
            'item_uom' => ['nullable', 'array'],
            'item_uom.*' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'array'],
            'common_instruction_ids' => ['nullable', 'array'],
            'common_instruction_ids.*' => ['integer'],
            // One tick per instruction row, keyed by the same index as notes[].
            // Replaces the old single new_instruction / save_new_instruction
            // pair, which could only ever carry one line.
            'save_suggestion' => ['nullable', 'array'],
            'save_suggestion.*' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * The same edits Generate PO would save, laid over an unsaved preview so the user can
     * check the result first. Nothing is stored.
     */
    protected function applyEditsToPreviewData(BookingPo $bookingPo, array $data, array $validated): array
    {
        $bookingInput = $validated['booking'] ?? [];

        foreach ($this->bookingScalarKeys() as $key) {
            if ($key !== 'po_number' && array_key_exists($key, $bookingInput)) {
                $data[$key] = $this->cleanText($bookingInput[$key]);
            }
        }

        $data = $this->applyDeliveryDestinationDefaults($data);

        foreach (($validated['item_uom'] ?? []) as $lineKey => $uom) {
            $uom = $this->cleanText($uom);
            foreach ($data['items'] ?? [] as $i => $line) {
                $key = ! empty($line['row_id']) ? (string) $line['row_id'] : 'i' . $i;
                if ($key === (string) $lineKey || in_array((int) $lineKey, array_map('intval', (array) ($line['row_ids'] ?? [])), true) && $uom !== null) {
                    $data['items'][$i]['uom'] = $uom;
                }
            }
        }

        if (array_key_exists('notes', $validated) || ! empty($validated['common_instruction_ids'])) {
            $selected = $this->instructionTextsByIds(
                $validated['common_instruction_ids'] ?? [],
                $this->instructionBuyerIdForBooking($bookingPo, $data)
            );
            $data['notes'] = collect($selected)
                ->merge(collect($validated['notes'] ?? [])->map(fn ($n) => $this->cleanText($n))->filter()->values())
                ->filter()
                ->unique(fn ($note) => $this->normalize($note))
                ->values()
                ->all();
        }

        if (! empty($validated['highlight_rows'])) {
            $data['items'] = $this->applyHighlights($data['items'] ?? [], $validated['highlight_rows']);
        }

        $data['po_number'] = 'Will be generated after confirmation';

        return $data;
    }

    /**
     * "Save & Preview" stores what is stored when a PO is generated: vendor details to the
     * vendor database, ticked instructions to the suggestion list, new units to the UOM list.
     * No PO is created.
     */
    protected function persistPreviewEdits(Request $request, BookingPo $bookingPo, array $data, array $validated): void
    {
        if (! $request->boolean('save_edits')) {
            return;
        }

        $this->syncSupplierFromBookingData($bookingPo, $data);

        $saveFlags = collect($validated['save_suggestion'] ?? []);
        foreach (collect($validated['notes'] ?? [])->map(fn ($n) => $this->cleanText($n))->filter() as $key => $text) {
            if (filter_var($saveFlags->get($key), FILTER_VALIDATE_BOOLEAN)) {
                $this->saveCommonInstruction($text);
            }
        }

        foreach (($validated['item_uom'] ?? []) as $uom) {
            if ($uom = $this->cleanText($uom)) {
                $this->rememberUom($uom);
            }
        }
    }

    /** The PO's quantity is the Grand Total of its lines (booking + PP), as printed on the PO. */
    protected function poQtyFromItems(array $items, $fallback = null): ?float
    {
        $total = 0.0;
        foreach ($items as $item) {
            $total += ($this->numericValue($item['booking_qty'] ?? null) ?? 0) + ($this->numericValue($item['pp_qty'] ?? null) ?? 0);
        }

        return $total > 0 ? round($total, 4) : $this->numericValue($fallback);
    }

    /** Mark the lines the user chose to highlight on the PO sheet. */
    protected function applyHighlights(array $items, array $rowIds): array
    {
        $ids = array_map('intval', $rowIds);

        foreach ($items as $i => $line) {
            $lineIds = array_map('intval', array_values(array_filter((array) ($line['row_ids'] ?? [$line['row_id'] ?? null]))));
            $items[$i]['highlight'] = ! empty(array_intersect($lineIds, $ids));
        }

        return $items;
    }

    /** A unit typed once is offered in the UOM dropdown from then on. */
    protected function rememberUom(string $uom): void
    {
        $uom = mb_substr(trim($uom), 0, 100);
        if ($uom === '' || ! Schema::hasTable('supplier_options')) {
            return;
        }

        $exists = \App\Models\SupplierOption::where('type', 'uom')->whereLike('name', addcslashes($uom, '%_\\'))->exists();
        if (! $exists) {
            \App\Models\SupplierOption::create([
                'type' => 'uom', 'name' => $uom,
                'sort_order' => (int) \App\Models\SupplierOption::where('type', 'uom')->max('sort_order') + 1,
            ]);
        }
    }

    protected function applyBookingEditDataToPo(BookingPo $bookingPo, array $validated, ?Request $request = null): BookingPo
    {
        $data = $this->bookingData($bookingPo);
        $bookingInput = $validated['booking'] ?? [];
        $itemsInput = array_values($validated['items'] ?? []);
        // Keys are kept here so each row can be paired with its own
        // save_suggestion tick; the PO's own list is re-indexed further down.
        $keyedNotes = collect($validated['notes'] ?? [])
            ->map(fn ($note) => $this->cleanText($note))
            ->filter();
        $notesInput = $keyedNotes->values();

        foreach ($this->bookingScalarKeys() as $key) {
            if (array_key_exists($key, $bookingInput)) {
                $data[$key] = $this->cleanText($bookingInput[$key]);
            }
        }

        $data = $this->applyDeliveryDestinationDefaults($data);

        if (! empty($itemsInput)) {
            $cleanItems = [];
            $previousItems = array_values($data['items'] ?? []);
            foreach ($itemsInput as $i => $item) {
                $clean = $this->cleanItem($item);
                // Keep the link to the source row so line-level edits (UOM, Remove) still match.
                if (! empty($previousItems[$i]['row_id'])) {
                    $clean['row_id'] = $previousItems[$i]['row_id'];
                    $clean['row_ids'] = $previousItems[$i]['row_ids'] ?? [$previousItems[$i]['row_id']];
                }
                if (! empty($previousItems[$i]['highlight'])) {
                    $clean['highlight'] = true;
                }
                $cleanItems[] = $clean;
            }
            $data['items'] = $cleanItems;
        }

        // UOM edited per line in the preview table; keyed by source row id (else "i<index>").
        foreach (($validated['item_uom'] ?? []) as $lineKey => $uom) {
            $uom = $this->cleanText($uom);
            foreach ($data['items'] ?? [] as $i => $line) {
                $key = ! empty($line['row_id']) ? (string) $line['row_id'] : 'i' . $i;
                if ($key === (string) $lineKey || in_array((int) $lineKey, array_map('intval', (array) ($line['row_ids'] ?? [])), true) && $uom !== null && $uom !== '') {
                    $data['items'][$i]['uom'] = $uom;
                    $this->rememberUom($uom);
                }
            }
        }

        if (! empty($validated['highlight_rows'])) {
            $data['items'] = $this->applyHighlights($data['items'] ?? [], $validated['highlight_rows']);
        }

        $selectedInstructionTexts = $this->instructionTextsByIds(
            $validated['common_instruction_ids'] ?? [],
            $this->instructionBuyerIdForBooking($bookingPo, $data)
        );
        // Any instruction row the user ticked "save as suggestion" on also joins
        // the shared library. saveCommonInstruction() matches on normalised text,
        // so re-ticking an existing line adds nothing.
        $saveFlags = collect($validated['save_suggestion'] ?? []);

        foreach ($keyedNotes as $noteKey => $noteText) {
            if (filter_var($saveFlags->get($noteKey), FILTER_VALIDATE_BOOLEAN)) {
                $this->saveCommonInstruction($noteText);
            }
        }

        if (array_key_exists('notes', $validated) || ! empty($selectedInstructionTexts)) {
            $data['notes'] = collect($selectedInstructionTexts)
                ->merge($notesInput)
                ->filter()
                ->unique(fn ($note) => $this->normalize($note))
                ->values()
                ->all();
        }

        $firstItem = $data['items'][0] ?? [];
        $previousVendorName = $bookingPo->vendor_name;

        $bookingPo->update([
            'booking_data' => $data,
            'buyer_name' => $data['buyer'] ?? $bookingPo->buyer_name,
            'season_name' => $data['season'] ?? $bookingPo->season_name,
            'vendor_name' => $data['to'] ?? $bookingPo->vendor_name,
            'style_name' => $firstItem['style_order'] ?? $bookingPo->style_name,
            'item_name' => $firstItem['item_name'] ?? $bookingPo->item_name,
            'qty' => $this->poQtyFromItems($data['items'] ?? [], $bookingPo->qty),
            'uom' => $firstItem['uom'] ?? $bookingPo->uom,
            'item_type' => $firstItem['item_type'] ?? $bookingPo->item_type,
            'description' => $firstItem['description'] ?? $bookingPo->description,
            'color' => $firstItem['color'] ?? $bookingPo->color,
            'size_width' => trim(((string) ($firstItem['size'] ?? '')) . ' ' . ((string) ($firstItem['width'] ?? ''))) ?: ($firstItem['size_width'] ?? $bookingPo->size_width),
            'supplier_article' => $firstItem['supplier_article'] ?? $bookingPo->supplier_article,
            'consumption' => $this->numericValue($firstItem['bulk_cons'] ?? $bookingPo->consumption),
            'remarks' => $firstItem['remarks'] ?? $bookingPo->remarks,
        ]);

        $this->syncSupplierFromBookingData($bookingPo->fresh(), $data, $previousVendorName);

        return $bookingPo->fresh();
    }

    protected function syncSupplierFromBookingData(?BookingPo $bookingPo, array $data, ?string $previousVendorName = null): void
    {
        if (! $bookingPo) {
            return;
        }

        $lookupName = $this->cleanText($previousVendorName ?: $bookingPo->vendor_name);
        $toName = $this->cleanText($data['to'] ?? null);
        $supplierName = $this->cleanText($data['supplier'] ?? null);

        // A placeholder names nobody. Treated as absent so it can neither become
        // a vendor's name nor bring a new vendor record into existence.
        if ($this->isDocumentPlaceholder($toName)) {
            $toName = null;
        }

        if ($this->isDocumentPlaceholder($supplierName)) {
            $supplierName = null;
        }

        $lookupName = $lookupName ?: ($supplierName ?: $toName);

        if (! $lookupName && ! $toName) {
            return;
        }

        $supplier = $this->findSupplierAnyStatus($lookupName) ?: $this->findSupplierAnyStatus($toName) ?: new Supplier();
        $supplier->supplier_name = $supplier->supplier_name ?: ($lookupName ?: $toName);

        if ($toName) {
            $supplier->legal_name = $toName;
        }

        foreach ([
            'contact_person' => 'attn',
            'email' => 'email',
            'address' => 'address',
            'item_type' => 'item_type',
            'incoterm' => 'incoterm',
            'ship_mode' => 'ship_mode',
        ] as $supplierKey => $dataKey) {
            if (array_key_exists($dataKey, $data)) {
                $value = $this->cleanText($data[$dataKey]);

                if ($this->isDocumentPlaceholder($value)) {
                    continue; // leave whatever the master already holds
                }

                $supplier->{$supplierKey} = $value;
            }
        }

        $tolerancePercent = $this->tolerancePercentFromText($data['tolerance'] ?? null);
        if ($tolerancePercent !== null) {
            $supplier->tolerance_percent = $tolerancePercent;
        }

        // A vendor learned from a PO document starts as a draft (is_active keeps old
        // behaviour for new rows); an existing vendor's status is never touched here.
        if (! $supplier->exists) {
            $supplier->is_active = true;
        }

        $supplier->save();
    }

    /**
     * True when a value is one of the bracketed hints the PO document shows in
     * place of a field nobody filled in - "[Contact person]", "[Supplier email]"
     * and the rest. They exist to make the printed PO readable; they are not
     * data, and must never travel back into the supplier master.
     */
    protected function isDocumentPlaceholder(?string $value): bool
    {
        $value = trim((string) $value);

        return $value !== '' && str_starts_with($value, '[') && str_ends_with($value, ']');
    }

    protected function tolerancePercentFromText($value): ?float
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (preg_match('/-?\d+(?:\.\d+)?/', $value, $matches)) {
            return (float) $matches[0];
        }

        return null;
    }

    protected function bookingScalarKeys(): array
    {
        return [
            // required_ex_mill rides inside booking_data like every other
            // scalar — booking_pos.booking_data is an array-cast JSON column,
            // so the field needs no migration of its own. It MUST be listed
            // here: cleanBooking() rebuilds the blob from this list, so a key
            // missing from it is silently dropped on every save.
            'to', 'date', 'required_ex_mill', 'attn', 'buyer', 'email', 'address', 'season', 'from', 'po_number',
            'supplier', 'incoterm', 'item_type', 'ship_mode', 'order_style_no',
            'tolerance', 'consignee', 'delivery_destination_id', 'delivery_destination_name',
            'delivery_destination_details', 'best_regards',
        ];
    }

    protected function cleanItem(array $item): array
    {
        $keys = [
            'style_order', 'item_type', 'item_name', 'description', 'color',
            'size', 'width', 'fabric_cw', 'size_width', 'supplier_article', 'bulk_cons', 'booking_qty', 'tolerance_qty',
            'pp_qty', 'uom', 'remarks',
        ];

        $clean = [];
        foreach ($keys as $key) {
            $clean[$key] = $this->cleanText($item[$key] ?? '');
        }

        return $clean;
    }

    protected function cleanText($value): ?string
    {
        $value = trim((string) $value);
        return $value === '' ? null : $value;
    }

    protected function numericValue($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $isNegativeAccounting = preg_match('/^\(.*\)$/', $value) === 1;
        $value = str_replace(["\xC2\xA0", ',', ' ', '%', '(', ')'], '', $value);

        if (! is_numeric($value)) {
            return null;
        }

        $number = (float) $value;

        return $isNegativeAccounting ? -1 * $number : $number;
    }

    protected function normalize($value): string
    {
        $value = strtolower(trim((string) $value));
        $value = str_replace(['&', '+'], ' and ', $value);
        $value = str_replace(["'", '’'], '', $value);
        $value = preg_replace('/[^a-z0-9]+/', '_', $value);
        $value = preg_replace('/_+/', '_', $value);

        return trim($value, '_');
    }
}
