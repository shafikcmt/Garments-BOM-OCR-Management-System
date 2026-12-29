<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\IndentSection;
use App\Models\PurchaseRequisition;
use App\Models\PurchaseRequisitionItem;
use App\Models\StockIssue;
use App\Models\RequisitionDepartmentHead;
use App\Models\User;
use App\Services\GeneralStockReportService;
use App\Services\RequirementVsIssueService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Department Stock — what a department asked for and what the Store issued to
 * it, by section and item. Read only.
 *
 * Built on RequirementVsIssueService, so its figures are the same as
 * Requirement vs Issue's: a department's sections are the Store's indent
 * sections filed under it (Admin > Settings > Departments).
 *
 * Who sees which department:
 *   - Admin, Management and whoever holds store.requirement_issue.view or
 *     store.requisition.final: every department, one chosen at a time.
 *   - Store's own people: no page. They work from the Stock Report, so this
 *     is kept off the Store panel (owner's decision).
 *   - Everyone else: their own department, from their role, the department they
 *     head, or the department of their requisition section.
 */
class DepartmentStockController extends Controller
{
    public function __construct(
        private readonly RequirementVsIssueService $report,
        private readonly GeneralStockReportService $stock,
    ) {
    }

    /** Whether this user has a Department Stock page at all (the button on the requisition list). */
    public static function canOpen(?User $user): bool
    {
        return $user !== null && self::passesRouteGate($user) && self::departmentsFor($user)->isNotEmpty();
    }

    /**
     * The same gate the route is behind (routes/store.php, $secRequisition): the Store, Admin or
     * Management roles, or store.requisition.view. Without it a department person was offered a
     * menu entry the route then refused with a 403.
     */
    private static function passesRouteGate(User $user): bool
    {
        return $user->hasAnyRole(['store', 'admin', 'management']) || $user->can('store.requisition.view');
    }

    /** The Store role, the Store department head, or a person whose requisition section is under Store. */
    private static function belongsToStore(User $user): bool
    {
        return $user->hasRole('store')
            || PurchaseRequisition::isStoreHead($user)
            || $user->requisitionSection?->department_key === 'store';
    }

    /** @return Collection<string, string> department key => label */
    public static function departmentsFor(User $user): Collection
    {
        $active = Department::query()->active()->ordered()->pluck('label', 'key');

        if ($user->hasAnyRole(['admin', 'management'])) {
            return $active;
        }

        // Before the permission check below: the Store head holds
        // store.requirement_issue.view automatically.
        if (self::belongsToStore($user)) {
            return collect();
        }

        if (PurchaseRequisition::seesEveryRequisition($user)
            || RequirementVsIssueService::canView($user)) {
            return $active;
        }

        $own = collect([RequisitionDepartmentHead::departmentOf($user), $user->requisitionSection?->department_key])
            ->merge(RequisitionDepartmentHead::departmentsHeadedBy($user))
            ->filter()
            ->unique();

        return $active->only($own->all());
    }

    public function index(Request $request)
    {
        $departments = self::departmentsFor($request->user());

        abort_if($departments->isEmpty(), 403, self::belongsToStore($request->user())
            ? 'Department Stock is not used by the Store. Please use the Stock Report.'
            : 'Department Stock is for people who belong to a department. Ask Admin to set your role or section.');

        $key = (string) $request->query('department');
        $key = $departments->has($key) ? $key : (string) $departments->keys()->first();

        $options = $this->report->options();
        $filters = $this->report->filters([
            'from' => $request->query('from'),
            'to' => $request->query('to'),
            'departments' => [$key],
            'sort' => 'balance_value',
        ], $options);

        $result = $this->report->build($filters, $options);

        $all = $this->stockPosition($result['rows'], $filters, $key);

        // The cards count this department's items by stock level; pressing one filters the list.
        $level = fn (array $r) => match ($r['stock_status']) {
            GeneralStockReportService::STATUS_OUT => 'out',
            GeneralStockReportService::STATUS_PLACE_ORDER, GeneralStockReportService::STATUS_LOW => 'low',
            GeneralStockReportService::STATUS_OK => 'ok',
            default => 'other',
        };
        $counts = [
            'all' => $all->count(),
            'ok' => $all->filter(fn ($r) => $level($r) === 'ok')->count(),
            'low' => $all->filter(fn ($r) => $level($r) === 'low')->count(),
            'out' => $all->filter(fn ($r) => $level($r) === 'out')->count(),
            'value' => (float) $all->sum(fn ($r) => (float) ($r['closing_value'] ?? 0)),
        ];
        $show = in_array($request->query('show'), ['ok', 'low', 'out'], true) ? $request->query('show') : '';
        $items = $show === '' ? $all : $all->filter(fn ($r) => $level($r) === $show)->values();

        $perPage = 40;
        $page = max(1, (int) $request->query('page', 1));
        $rows = new LengthAwarePaginator(
            $items->forPage($page, $perPage)->values(),
            $items->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->except('page')]
        );

        return view('store.stock.department-stock', [
            'departments' => $departments,
            'departmentKey' => $key,
            'departmentLabel' => $departments[$key],
            'department' => Department::query()->where('key', $key)->with('head')->first(),
            'filters' => $filters,
            'summary' => $result['summary'],
            'sections' => $result['sections'],
            'rows' => $rows,
            'counts' => $counts,
            'show' => $show,
            'stockLabels' => GeneralStockReportService::statusLabels(),
        ]);
    }

    /**
     * Items this department has ever asked for or been issued, with the section names.
     *
     * @return Collection<int, string> item id => section names
     */
    private function historyItems(string $departmentKey): Collection
    {
        $sections = IndentSection::query()->where('department_key', $departmentKey)->pluck('name', 'id');

        if ($sections->isEmpty()) {
            return collect();
        }

        $pairs = StockIssue::query()
            ->whereIn('indent_section_id', $sections->keys())->whereNotNull('stock_item_id')
            ->get(['stock_item_id', 'indent_section_id'])
            ->concat(
                PurchaseRequisitionItem::query()
                    ->join('purchase_requisitions', 'purchase_requisitions.id', '=', 'purchase_requisition_items.purchase_requisition_id')
                    ->whereIn('purchase_requisitions.indent_section_id', $sections->keys())
                    ->whereNotNull('purchase_requisition_items.stock_item_id')
                    ->get(['purchase_requisition_items.stock_item_id as stock_item_id', 'purchase_requisitions.indent_section_id as indent_section_id'])
            );

        return $pairs->groupBy('stock_item_id')->map(
            fn ($g) => $g->pluck('indent_section_id')->unique()->map(fn ($id) => $sections[$id])->sort()->implode(', ')
        )->mapWithKeys(fn ($names, $id) => [(int) $id => $names]);
    }

    /**
     * One row per item the department has ever asked for or been issued, with the
     * General Stock position of that item. Only these items: the page never lists
     * the rest of the store. Opening, received, total store issues
     * and stock in hand are the Stock Report's own figures, whole-store ones, so
     * they match it; the department's own requested / issued come from the
     * Requirement vs Issue rows.
     *
     * @param  Collection<int, array<string, mixed>>  $issueRows
     * @return Collection<int, array<string, mixed>>
     */
    private function stockPosition(Collection $issueRows, array $filters, string $departmentKey): Collection
    {
        // The department's items are every item it has ever asked for or been issued
        // (any month), so an item it did not touch this month still shows its stock.
        $history = $this->historyItems($departmentKey);
        $ids = $issueRows->pluck('item_id')->filter()->merge($history->keys())->unique()->values()->all();

        $stock = $ids === [] ? collect() : $this->stock->rows($filters['from']->copy()->startOfMonth(), [
            'item_ids' => $ids,
            'only_active' => false,
            'from' => $filters['from']->copy()->startOfMonth()->toDateString(),
            'to' => $filters['to']->copy()->endOfMonth()->toDateString(),
        ])->keyBy(fn ($r) => $r['item']->id);

        $inPeriod = $issueRows->pluck('item_id')->filter()->unique()->all();
        $quiet = $history->reject(fn ($sections, $id) => in_array($id, $inPeriod, true))->map(function ($sections, $id) use ($stock) {
            $pos = $stock->get($id);

            return $pos === null ? null : [
                'item_id' => $id, 'custom_item_name' => null, 'item_name' => $pos['item']->name,
                'section_name' => $sections, 'uom' => $pos['item']->uom, 'requested_qty' => 0.0, 'issued_qty' => 0.0,
            ];
        })->filter();

        return $issueRows->concat($quiet)
            ->groupBy(fn ($r) => $r['item_id'] ?? 'c:'.mb_strtolower((string) ($r['custom_item_name'] ?? $r['item_name'])))
            ->map(function (Collection $group) use ($stock) {
                $first = $group->first();
                $pos = $first['item_id'] ? $stock->get($first['item_id']) : null;

                return [
                    'item_name' => $first['item_name'],
                    'sku' => $pos['item']->sku ?? null,
                    'sections' => $group->pluck('section_name')->unique()->sort()->implode(', '),
                    'uom' => $first['uom'] ?? ($pos['item']->uom ?? null),
                    'requested_qty' => (float) $group->sum('requested_qty'),
                    'issued_qty' => (float) $group->sum('issued_qty'),
                    'has_stock' => $pos !== null,
                    'balance_bf' => $pos['balance_bf'] ?? null,
                    'addition' => $pos['addition'] ?? null,
                    'consumption' => $pos['consumption'] ?? null,
                    'stock_as_on' => $pos['stock_as_on'] ?? null,
                    'closing_value' => $pos['closing_value'] ?? null,
                    'stock_status' => $pos['status'] ?? null,
                ];
            })
            ->sortBy(fn ($r) => mb_strtolower($r['item_name']))
            ->values();
    }
}
