<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\PurchaseRequisition;
use App\Models\RequisitionDepartmentHead;
use App\Models\User;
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
    public function __construct(private readonly RequirementVsIssueService $report)
    {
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

        $perPage = 40;
        $page = max(1, (int) $request->query('page', 1));
        $rows = new LengthAwarePaginator(
            $result['rows']->forPage($page, $perPage)->values(),
            $result['rows']->count(),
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
            'statusLabels' => RequirementVsIssueService::statusLabels(),
        ]);
    }
}
