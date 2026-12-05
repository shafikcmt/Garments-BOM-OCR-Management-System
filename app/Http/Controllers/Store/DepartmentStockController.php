<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\PurchaseRequisition;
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
 *   - Store side, Admin, Management and whoever holds
 *     store.requirement_issue.view: every department, one chosen at a time.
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
        return $user !== null && self::departmentsFor($user)->isNotEmpty();
    }

    /** @return Collection<string, string> department key => label */
    public static function departmentsFor(User $user): Collection
    {
        $active = Department::query()->active()->ordered()->pluck('label', 'key');

        if (PurchaseRequisition::seesEveryRequisition($user)
            || $user->hasAnyRole(['admin', 'management'])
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

        abort_if($departments->isEmpty(), 403, 'Department Stock is for people who belong to a department. Ask Admin to set your role or section.');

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

        $items = $this->stockPosition($result['rows'], $filters);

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
            'stockSummary' => [
                'items' => $items->count(),
                'value' => (float) $items->sum(fn ($r) => (float) ($r['closing_value'] ?? 0)),
                'attention' => $items->filter(fn ($r) => in_array($r['stock_status'], [GeneralStockReportService::STATUS_OUT, GeneralStockReportService::STATUS_PLACE_ORDER], true))->count(),
            ],
            'stockLabels' => GeneralStockReportService::statusLabels(),
        ]);
    }

    /**
     * One row per item the department asked for or was issued in the period,
     * with the General Stock position of that item. Only these items: the page
     * never lists the rest of the store. Opening, received, total store issues
     * and stock in hand are the Stock Report's own figures, whole-store ones, so
     * they match it; the department's own requested / issued come from the
     * Requirement vs Issue rows.
     *
     * @param  Collection<int, array<string, mixed>>  $issueRows
     * @return Collection<int, array<string, mixed>>
     */
    private function stockPosition(Collection $issueRows, array $filters): Collection
    {
        $ids = $issueRows->pluck('item_id')->filter()->unique()->values()->all();

        $stock = $ids === [] ? collect() : $this->stock->rows($filters['from']->copy()->startOfMonth(), [
            'item_ids' => $ids,
            'only_active' => false,
            'from' => $filters['from']->copy()->startOfMonth()->toDateString(),
            'to' => $filters['to']->copy()->endOfMonth()->toDateString(),
        ])->keyBy(fn ($r) => $r['item']->id);

        return $issueRows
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
