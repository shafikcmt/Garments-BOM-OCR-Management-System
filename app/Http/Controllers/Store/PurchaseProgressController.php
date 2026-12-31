<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\GsPurchaseOrder;
use App\Models\PurchaseRequisition;
use App\Models\User;
use App\Services\PurchaseProgress;
use App\Support\LocalTime;
use App\Support\TableXlsx;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** Requisition to PO Report, for the Store. Read-only; see App\Services\PurchaseProgress. */
class PurchaseProgressController extends Controller
{
    private const PER_PAGE = ['requisitions' => 25, 'items' => 100];

    public function __construct(private readonly PurchaseProgress $progress)
    {
    }

    public function index(Request $request)
    {
        $data = $this->data($request);
        $rows = $data['view'] === 'items' ? $data['lines'] : $data['requisitions'];
        $page = max(1, (int) $request->query('page', 1));
        $size = self::PER_PAGE[$data['view']];

        return view('store.stock.purchase-progress.index', $data + [
            'rows' => new LengthAwarePaginator($rows->forPage($page, $size)->values(), $rows->count(), $size, $page, ['path' => $request->url(), 'query' => $data['filters']]),
            'link' => $this->links($request->user()),
        ]);
    }

    public function pdf(Request $request)
    {
        return \Barryvdh\DomPDF\Facade\Pdf::loadView('store.stock.purchase-progress.pdf', $this->data($request))
            ->setPaper('a4', 'landscape')
            ->stream('Requisition-to-PO-Report-'.LocalTime::today()->format('Y-m-d').'.pdf');
    }

    public function excel(Request $request)
    {
        return $this->workbook($this->data($request)['lines'], 'Requisition-to-PO-Report-'.LocalTime::today()->format('Y-m-d'));
    }

    public function show(Request $request, PurchaseRequisition $requisition)
    {
        return view('store.stock.purchase-progress.show', $this->one($request, $requisition) + ['link' => $this->links($request->user())]);
    }

    public function showPdf(Request $request, PurchaseRequisition $requisition)
    {
        return \Barryvdh\DomPDF\Facade\Pdf::loadView('store.stock.purchase-progress.show-pdf', $this->one($request, $requisition))
            ->setPaper('a4', 'landscape')
            ->stream('Purchase-History-'.$this->fileName($requisition).'.pdf');
    }

    public function showExcel(Request $request, PurchaseRequisition $requisition)
    {
        return $this->workbook($this->one($request, $requisition)['lines'], 'Purchase-History-'.$this->fileName($requisition));
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        $this->authorizeOpen($request);

        $filters = array_filter($request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'q' => ['nullable', 'string', 'max:200'],
            'department' => ['nullable', 'string', 'max:255'],
            'show' => ['nullable', Rule::in(array_keys(PurchaseProgress::SHOW))],
            'view' => ['nullable', Rule::in(array_keys(self::PER_PAGE))],
        ]), fn ($v) => filled($v));

        $all = $this->progress->lines(['month' => $filters['month'] ?? null]);
        // A department narrows every figure to its own items. Search and Show only pick rows, so the
        // cards on top always describe the whole month and department.
        $scope = filled($filters['department'] ?? null) ? $all->where('department', $filters['department'])->values() : $all;
        $lines = $this->progress->search($scope, $filters['q'] ?? null)->filter(fn ($l) => $this->progress->shows($l, $filters['show'] ?? null))->values();
        $picked = $lines->map(fn ($l) => $l['requisition']->id)->flip();

        return [
            'filters' => $filters,
            'view' => $filters['view'] ?? 'requisitions',
            'counts' => $this->progress->counts($scope),
            'lines' => $lines,
            'requisitions' => $this->progress->requisitions($scope->filter(fn ($l) => $picked->has($l['requisition']->id))),
            'departments' => $all->pluck('department')->filter()->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'monthLabel' => isset($filters['month']) ? \Illuminate\Support\Carbon::createFromFormat('!Y-m', $filters['month'])->format('F Y') : 'All months',
        ];
    }

    /** @return array<string, mixed> */
    private function one(Request $request, PurchaseRequisition $requisition): array
    {
        $this->authorizeOpen($request);

        $lines = $this->progress->lines(['requisition' => $requisition->id]);
        // A draft, a sheet still with its head, or one merged into a Final sheet is not in this report.
        abort_if($lines->isEmpty(), 404);

        return [
            'requisition' => $requisition,
            'lines' => $lines,
            'summary' => $this->progress->requisitions($lines)->first(),
            'history' => $this->progress->history($requisition),
            'sources' => $requisition->mergedSources()->pluck('requisition_no'),
        ];
    }

    private function authorizeOpen(Request $request): void
    {
        abort_unless(PurchaseProgress::canOpen($request->user()), 403, 'The Requisition to PO Report is available to the Store team and management.');
    }

    /**
     * The address of a CS / PO this user may open, or null: Store opens an issued PO on its own PO List.
     *
     * @return array{cs: \Closure, po: \Closure, requisition: bool}
     */
    private function links(User $user): array
    {
        $oversees = $user->hasRole('management');
        $cs = $oversees || $user->can('store.purchase_cs.view');
        $po = $oversees || $user->can('store.purchase_po.view');
        $storePo = $user->hasRole('store') || $user->can('store.receiving.view');
        $issued = [GsPurchaseOrder::STATUS_ISSUED, GsPurchaseOrder::STATUS_PARTIAL, GsPurchaseOrder::STATUS_RECEIVED];

        return [
            'cs' => fn (array $c) => $cs ? route('store.purchasing.cs.show', $c['id']) : null,
            'po' => fn (array $p) => match (true) {
                $po => route('store.purchasing.po.show', $p['id']),
                $storePo && in_array($p['status'], $issued, true) => route('store.stock.pos.show', $p['id']),
                default => null,
            },
            'requisition' => $user->hasAnyRole(['store', 'management']) || $user->can('store.requisition.view'),
        ];
    }

    private function fileName(PurchaseRequisition $requisition): string
    {
        return str_replace(['/', '\\'], '-', (string) $requisition->requisition_no);
    }

    /** One row per item, so it can be filtered and added up in Excel. */
    private function workbook(Collection $lines, string $name)
    {
        return TableXlsx::download($name.'.xlsx', 'Requisition to PO', [
            'Requisition No', 'Requisition Date', 'Requisition Status', 'Department', 'Category', 'Item', 'Specification', 'Unit',
            'Requested Qty', 'To Buy Qty', 'CS Approved Qty', 'PO Qty', 'PO Pending Qty', 'Received Qty', 'Goods Pending Qty',
            'CS No', 'PO No', 'Supplier', 'GRN / Challan', 'Stage',
        ], $lines->map(fn (array $l) => [
            $l['requisition']->requisition_no, $l['requisition']->requisition_date?->format('Y-m-d'), $l['requisition']->statusLabel(), $l['department'], $l['category'],
            $l['item'], $l['spec'], $l['uom'], $l['requested'], $l['to_buy'], $l['cs_approved'], $l['ordered'], $l['pending_po'], $l['received'], $l['pending_goods'],
            $l['cs']->implode('no', ', '), $l['po']->pluck('no')->unique()->implode(', '), $l['po']->pluck('supplier')->filter()->unique()->implode(', '), $l['grn'],
            PurchaseProgress::STAGES[$l['stage']][0],
        ])->all());
    }
}
