<?php

namespace App\Http\Controllers\Store;

use App\Exports\RequisitionDocumentExport;
use App\Http\Controllers\Concerns\AuthorizesStoreCorrections;
use App\Http\Controllers\Controller;
use App\Models\IndentPerson;
use App\Models\IndentSection;
use App\Models\ItemCategory;
use App\Models\PurchaseRequisition;
use App\Models\PurchaseRequisitionAction;
use App\Models\PurchaseRequisitionItem;
use App\Models\PurchaseRequisitionStage;
use App\Models\RequisitionDepartmentHead;
use App\Models\StockItem;
use App\Models\User;
use App\Services\DepartmentRequisitionDefaults;
use App\Services\MonthlyRequisitionReportService;
use App\Services\PurchaseRequisitionNumberGenerator;
use App\Services\PurchaseRequisitionService;
use App\Services\RequisitionHeaderResolver;
use App\Services\RequisitionHistory;
use App\Services\RequisitionReviewChain;
use App\Services\RequisitionSignatureResolver;
use App\Services\RequisitionWorkflow;
use App\Services\RequirementVsIssueService;
use App\Services\StockSummaryService;
use App\Support\LocalTime;
use App\Support\PlanningMonths;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

/**
 * General Stock (module A) — Purchase Requisition, replacing the hand-kept
 * "Month_Of_<Month>.xlsx" workbook.
 *
 * Stage 1: entry (Single Item / Multiple Items) and the requisition list.
 * The reports, PDF/Excel export and the approval actions are stage 2.
 *
 * Single and multi are one record type differing by `mode`, so this controller
 * serves both and they land in the same list.
 */
class PurchaseRequisitionController extends Controller
{
    use AuthorizesStoreCorrections;

    /** Section this controller belongs to, for the section-scoped correction
     *  permissions. The flat store.edit / store.delete still apply too. */
    protected string $storeSection = 'store.requisition';

    public function __construct(
        private readonly PurchaseRequisitionService $requisitions,
        private readonly PurchaseRequisitionNumberGenerator $numbers,
        private readonly RequisitionSignatureResolver $signatures,
        private readonly RequisitionHistory $history,
        private readonly StockSummaryService $stockSummary,
        private readonly RequisitionHeaderResolver $header,
        private readonly RequisitionWorkflow $workflow,
    ) {
    }

    /**
     * The sheet re-read under a row lock, inside the caller's transaction.
     * A double-click's second request waits here, then finds the state
     * already moved on and is refused by the caller's check.
     */
    private function lockRequisition(PurchaseRequisition $requisition): PurchaseRequisition
    {
        return PurchaseRequisition::whereKey($requisition->getKey())->lockForUpdate()->firstOrFail();
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'status' => ['nullable', 'string', 'in:'.implode(',', array_keys(PurchaseRequisition::statusLabels()))],
            'section' => ['nullable', 'integer', 'exists:indent_sections,id'],
            'search' => ['nullable', 'string', 'max:100'],
            'level' => ['nullable', 'in:'.PurchaseRequisition::LEVEL_FINAL],
            'type' => ['nullable', 'in:'.PurchaseRequisition::TYPE_MONTHLY.','.PurchaseRequisition::TYPE_INDIVIDUAL],
        ]);

        // Final Requisitions lists only what a merge made. Ones the Store raised directly
        // in the past are listed as Individual with the departments' requisitions.
        $isFinal = ($filters['level'] ?? null) === PurchaseRequisition::LEVEL_FINAL;

        // Counts for the Monthly / Individual tabs: what this user may see, under
        // the other filters, by kind.
        $countBase = PurchaseRequisition::query()
            ->visibleTo($request->user())
            ->when($filters['month'] ?? null, fn ($q, $month) => $q->forMonth($month))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['section'] ?? null, fn ($q, $id) => $q->where('indent_section_id', $id));
        $typeCounts = collect(PurchaseRequisition::typeLabels())->map(fn ($label, $type) => (clone $countBase)->ofKind($type)->count());
        // All also holds the merged Final sheets, which are neither kind.
        $typeTotal = $countBase->count();

        $requisitions = PurchaseRequisition::query()
            // Store, Admin and Management still see the whole company. A user
            // from another department, here on store.requisition.view, sees the
            // requisitions they raised themselves.
            ->visibleTo($request->user())
            ->when($filters['month'] ?? null, fn ($q, $month) => $q->forMonth($month))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['section'] ?? null, fn ($q, $id) => $q->where('indent_section_id', $id))
            ->when($isFinal, fn ($q) => $q->where('level', PurchaseRequisition::LEVEL_FINAL)->madeByMerge())
            // Monthly / Individual (a merged Final sheet is neither).
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->ofKind($type))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->searching($search))
            ->with(['indentSection', 'indentPerson', 'createdBy', 'stages'])
            ->when($isFinal, fn ($q) => $q->with(['mergedSources' => fn ($s) => $s->with('indentSection')]))
            ->withCount('items')
            ->withMergeOrigin()
            ->withSum('items', 'amount')
            ->withSum('items as requested_amount', PurchaseRequisition::requestedAmountAggregate())
            ->orderByDesc('requisition_date')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        // The Stock Summary: only for users holding store.requirement_issue.view
        // (and Admin) — the same check as Requirement vs Issue. Nobody else's screen runs its queries. It has
        // its own filters under sum[...], separate from the list below.
        $stockSummary = null;
        $stockSummaryPage = null;

        if (RequirementVsIssueService::canView($request->user())) {
            $summaryInput = (array) $request->query('sum', []);
            $stockSummary = $this->stockSummary->build($request->user(), $summaryInput);
            $stockSummaryPage = $this->stockSummary->page(
                $stockSummary['view'] === StockSummaryService::VIEW_ISSUE ? $stockSummary['issue']['rows'] : $stockSummary['purchase']['rows'],
                (int) $request->query('sum_page', 1),
                'sum_page',
                $request->url(),
                $request->except('sum_page'),
            );
        }

        return view('store.stock.requisitions.index', [
            'requisitions' => $requisitions,
            'filters' => $filters,
            'typeCounts' => $typeCounts,
            'typeTotal' => $typeTotal,
            'monthOptions' => $this->monthOptions($filters['month'] ?? null),
            'sections' => IndentSection::selectable()->get(['id', 'name']),
            'statusLabels' => PurchaseRequisition::statusLabels(),
            // Drives the Requisition Approvals badge for Admin. Counted only for whoever can
            // open that queue, so a department user's screen runs no extra
            // query for a tab they never see.
            // The Store may correct a department's sheet (and add items to it) from the list.
            'canEdit' => $this->storeCorrectionAbilities()['edit'],
            'awaitingCount' => ($request->user() && PurchaseRequisition::worksStoreDesk($request->user()))
                ? PurchaseRequisition::query()->awaitingStore()->count()
                : 0,
            // The Department Review tab and its badge, for a department head.
            // Null hides the tab: a user who heads nothing has no such queue.
            'departmentReviewCount' => $this->departmentReviewCount($request->user()),
            'stockSummary' => $stockSummary,
            'stockSummaryPage' => $stockSummaryPage,
        ]);
    }

    /**
     * The entry screen. `mode` selects which of the two forms opens; both post
     * to the same store() below.
     */
    public function create(Request $request)
    {
        $mode = $request->query('mode') === PurchaseRequisition::MODE_SINGLE
            ? PurchaseRequisition::MODE_SINGLE
            : PurchaseRequisition::MODE_MULTI;

        // What a department user's form has fixed for them — section, head,
        // contact, User Dept. — and nothing at all for the Store's own form.
        $defaults = $this->defaultsFor($request);
        $type = $this->typeFor($defaults, $request->query('type'));

        return view('store.stock.requisitions.create', $this->formData($defaults, null, $type) + [
            'mode' => $mode,
            'requisitionType' => $type,
            // A preview, not a reservation: whoever saves first takes it, and
            // it changes with the section, so the form recomputes it there too.
            // A department sheet previews under ITS section from the start.
            'nextNo' => $this->numbers->preview($defaults->numberSection()),
        ]);
    }

    /**
     * The Store's review queue — what the departments have sent in.
     *
     * The same list, the same filters and the same partial as index(); what
     * differs is only fromDepartments(), which narrows it to requisitions
     * raised OUTSIDE the Store. It is a separate screen rather than a filter on
     * the main list because it is a work queue: the Store opens it to find what
     * is waiting on them, not to browse.
     *
     * This is what Requisition Approvals opens for the Store (myApprovals() calls
     * it). The old /requested address still works for saved links.
     */
    public function requested(Request $request)
    {
        abort_unless(
            PurchaseRequisition::worksStoreDesk($request->user())
                && PurchaseRequisition::readsEveryReachedSheet($request->user()),
            403,
            'Only the Store team can review incoming requisitions.'
        );

        $user = $request->user();

        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'status' => ['nullable', 'string', 'in:'.implode(',', array_keys(PurchaseRequisition::statusLabels()))],
            'section' => ['nullable', 'integer', 'exists:indent_sections,id'],
            'search' => ['nullable', 'string', 'max:100'],
            'ready' => ['nullable', 'boolean'],
            'type' => ['nullable', 'in:'.PurchaseRequisition::TYPE_MONTHLY.','.PurchaseRequisition::TYPE_INDIVIDUAL],
            'scope' => ['nullable', 'in:open,all'],
        ]);

        // What the queue shows. By default only what still needs the Store: sheets
        // waiting for Received, and received Monthly sheets waiting to be merged.
        // Sheets that have moved on (approved, with Finance, merged) are history and
        // stay in the main list. Picking a Status is asking for that history, so it
        // widens the queue to everything sent to the Store.
        $filters['scope'] = ! empty($filters['status']) ? 'all' : ($filters['scope'] ?? 'open');

        // The history view (Everything sent to Store) opens on the current month. The
        // queue itself — what still needs the Store, and Ready to Merge — opens on all
        // months: a sheet received last month still waits to be merged this month, and a
        // month filter on work not yet done would hide it. "All months" posts an empty
        // month, which is a choice, not a missing one.
        if (! $request->has('month')) {
            $filters['month'] = ($filters['scope'] === 'all' && ! ($filters['ready'] ?? false))
                ? LocalTime::now()->format('Y-m')
                : '';
        }

        $individualToMerge = $this->workflow->individualToMerge($user);

        // Every filter except Monthly / Individual: the type tabs count against
        // this, so each tab shows how many of ITS kind match the rest.
        $base = PurchaseRequisition::query()
            ->fromDepartments()
            ->when($filters['scope'] === 'open', fn ($q) => $q->where(fn ($w) => $w
                ->where(fn ($a) => $a->awaitingStore(false))
                ->orWhere(fn ($m) => $m->readyToMerge())))
            // Ready to Merge: received Monthly sheets (into the Final), and
            // Individual sheets waiting at the Store (into one another).
            ->when($filters['ready'] ?? false, fn ($q) => $q->where(fn ($w) => $w
                ->where(fn ($m) => $m->readyToMerge())
                ->orWhereIn('id', $individualToMerge)))
            ->when($filters['month'] ?? null, fn ($q, $month) => $q->forMonth($month))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['section'] ?? null, fn ($q, $id) => $q->where('indent_section_id', $id))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->searching($search));

        $typeCounts = (clone $base)->toBase()->selectRaw('requisition_type, count(*) as total')
            ->groupBy('requisition_type')->pluck('total', 'requisition_type');

        $requisitions = (clone $base)
            ->with('mergedInto')
            ->with(['indentSection', 'indentPerson', 'createdBy'])
            ->withCount('items')
            ->withSum('items', 'amount')
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('requisition_type', $type))
            // Oldest first: a queue is worked from the end that has waited
            // longest, unlike the main list which reads newest first.
            ->orderByRaw("CASE WHEN status = ? THEN 0 ELSE 1 END", [PurchaseRequisition::STATUS_SUBMITTED])
            ->orderBy('requisition_date')
            ->orderBy('id')
            // Select all ticks what is on the page, so a month's sheets stay on one page.
            ->paginate(($filters['ready'] ?? false) ? 200 : 25)
            ->withQueryString();

        // Waiting for this person by name but not in the Store's queue: a Final
        // Requisition at the Store Head's step, or a section they head. Listed
        // above the queue so the one screen holds everything they must act on.
        $waiting = $this->workflow->waitingForOnce($user);
        $inQueue = $waiting->isEmpty() ? collect() : PurchaseRequisition::query()
            ->whereIn('id', $waiting->pluck('id'))->awaitingStore(false)->pluck('id');
        $personal = $waiting->whereNotIn('id', $inQueue->all())->values();
        [$returned, $returnNotes] = $this->returnedTo($user);

        return view('store.stock.requisitions.requested', [
            'requisitions' => $requisitions,
            'overview' => $user->hasAnyRole(['admin', 'management']),
            'personal' => $personal,
            'returned' => $returned,
            'returnNotes' => $returnNotes,
            'details' => $this->workflow->waitingDetails(
                collect($requisitions->items())->concat($personal)->concat($returned)
            ),
            'filters' => $filters,
            'typeCounts' => $typeCounts,
            'monthOptions' => $this->monthOptions($filters['month'] ?? null),
            'sections' => IndentSection::selectable()->get(['id', 'name']),
            'statusLabels' => PurchaseRequisition::statusLabels(),
            'awaitingCount' => PurchaseRequisition::query()->awaitingStore()->count(),
            // Decides whether the Edit button is drawn at all — the same
            // question authorizeEditable() asks on the way in, so nobody is
            // offered a button that would refuse them.
            'canEdit' => $this->storeCorrectionAbilities()['edit'],
            'departmentReviewCount' => $this->departmentReviewCount($request->user()),
            // Step 4: received sheets waiting to go into a final sheet.
            'canMerge' => PurchaseRequisition::canMerge($request->user()),
            'readyCount' => $this->workflow->readyToMergeCount($user),
            // Individual rows on this page this user may merge.
            'individualAtStore' => $requisitions->pluck('id')->intersect($individualToMerge)->values(),
        ]);
    }

    /**
     * My Approvals: the sheets waiting for this user's action, and the ones
     * sent back to them. Admin and Management have nothing to approve, so
     * they get a read-only "All Pending" tab instead — every sheet waiting at
     * any stage, limited by the same visibleTo() rule as the main list.
     *
     * The list is RequisitionWorkflow::waitingForOnce(): the same answer, from
     * the same who-can-act rule, as the sidebar badge and the Approve button.
     */
    public function myApprovals(Request $request)
    {
        $user = $request->user();
        $overview = $user->hasAnyRole(['admin', 'management']);
        $tab = ($overview && $request->query('tab') === 'all') ? 'all' : 'mine';

        // Done by me: the sheets this user has already approved, newest first —
        // so a user with nothing waiting can still look back at earlier ones.
        if ($request->query('tab') === 'done') {
            $filters = $this->approvalFilters($request);
            $approved = PurchaseRequisitionStage::query()
                ->where('acted_by', $user->id)
                ->where('status', PurchaseRequisitionStage::STATUS_APPROVED);
            $matching = fn (?string $type) => (clone $approved)->whereHas('requisition', fn ($q) => $this->narrow($q, $filters, $type));

            $done = $matching($filters['type'] ?? null)
                ->with(['requisition.indentSection', 'requisition.createdBy'])
                ->orderByDesc('acted_at')
                ->orderByDesc('id')
                ->paginate(25)
                ->withQueryString();

            return view('store.stock.requisitions.my-approvals', [
                'tab' => 'done',
                'overview' => $overview,
                'waiting' => collect(),
                'returned' => collect(),
                'returnNotes' => collect(),
                'all' => null,
                'done' => $done,
                'details' => [],
            ] + $this->approvalFilterData($filters, fn (?string $type) => $matching($type)->count()));
        }

        // The Store works one list: what waits for Received and what waits to be
        // merged. Everyone else gets the plain "Waiting for you" list below.
        if ($tab === 'mine' && PurchaseRequisition::worksStoreDesk($user) && PurchaseRequisition::readsEveryReachedSheet($user)) {
            return $this->requested($request);
        }

        $filters = $this->approvalFilters($request);
        $waiting = $this->workflow->waitingForOnce($user);
        $waitingTotal = $waiting->count();
        [$returned, $returnNotes] = $this->returnedTo($user);

        $all = null;
        $matching = fn (?string $type) => $this->narrow(PurchaseRequisition::query()->whereIn('id', $waiting->pluck('id')), $filters, $type);

        if ($tab === 'all') {
            $matching = fn (?string $type) => $this->narrow(PurchaseRequisition::query()
                ->visibleTo($user)
                ->whereNotNull('workflow_version')
                ->whereNotNull('current_stage')
                ->whereNotIn('status', [PurchaseRequisition::STATUS_DRAFT, PurchaseRequisition::STATUS_CANCELLED]), $filters, $type);

            $all = $matching($filters['type'] ?? null)
                ->with(['indentSection', 'createdBy'])
                ->withMergeOrigin()
                ->orderBy('submitted_at')
                ->orderBy('id')
                ->paginate(25)
                ->withQueryString();
        }

        $filterData = $this->approvalFilterData($filters, fn (?string $type) => $matching($type)->count());

        if ($tab === 'mine' && $filterData['hasFilters']) {
            $waiting = $waiting->whereIn('id', $matching($filters['type'] ?? null)->pluck('id')->all())->values();
        }

        $details = $this->workflow->waitingDetails(
            $tab === 'all' ? collect($all->items()) : $waiting->concat($returned)
        );

        return view('store.stock.requisitions.my-approvals', [
            'tab' => $tab,
            'overview' => $overview,
            'waiting' => $waiting,
            'waitingTotal' => $waitingTotal,
            'returned' => $returned,
            'returnNotes' => $returnNotes,
            'all' => $all,
            'done' => null,
            'details' => $details,
        ] + $filterData);
    }

    /** The filters of Waiting for me, Approved by me and All Pending. */
    private function approvalFilters(Request $request): array
    {
        return $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'status' => ['nullable', 'string', 'in:'.implode(',', array_keys(PurchaseRequisition::statusLabels()))],
            'section' => ['nullable', 'integer', 'exists:indent_sections,id'],
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:'.PurchaseRequisition::TYPE_MONTHLY.','.PurchaseRequisition::TYPE_INDIVIDUAL],
        ]);
    }

    /** Those filters, on a requisition query; $type is apart so its tabs can be counted. */
    private function narrow($query, array $filters, ?string $type)
    {
        return $query
            ->when($filters['month'] ?? null, fn ($q, $month) => $q->forMonth($month))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['section'] ?? null, fn ($q, $id) => $q->where('indent_section_id', $id))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->searching($search))
            ->when($type, fn ($q, $kind) => $q->ofKind($kind));
    }

    /** @param  callable(?string): int  $count  how many match the filters, for one kind or (null) for all */
    private function approvalFilterData(array $filters, callable $count): array
    {
        return [
            'filters' => $filters,
            'hasFilters' => array_filter($filters, fn ($v) => $v !== null && $v !== '') !== [],
            'typeCounts' => collect(PurchaseRequisition::typeLabels())->map(fn ($label, $type) => $count($type)),
            'typeTotal' => $count(null),
            'sections' => IndentSection::selectable()->get(['id', 'name']),
            'statusLabels' => collect(PurchaseRequisition::statusLabels())->except(PurchaseRequisition::STATUS_DRAFT)->all(),
        ];
    }

    /**
     * The sheets sent back to this user to amend, and the latest return note of each.
     *
     * @return array{0: \Illuminate\Support\Collection, 1: \Illuminate\Support\Collection}
     */
    private function returnedTo(User $user): array
    {
        $returned = PurchaseRequisition::query()
            ->where('created_by', $user->id)
            ->whereNotNull('workflow_version')
            ->where('current_stage', 1)
            ->whereNotIn('status', [PurchaseRequisition::STATUS_DRAFT, PurchaseRequisition::STATUS_CANCELLED])
            ->with('indentSection')
            ->withMergeOrigin()
            ->orderByDesc('id')
            ->get();

        $notes = $returned->isEmpty() ? collect() : PurchaseRequisitionAction::query()
            ->whereIn('purchase_requisition_id', $returned->pluck('id'))
            ->whereIn('action', [PurchaseRequisitionAction::RETURNED, PurchaseRequisitionAction::HEAD_RETURNED])
            ->orderBy('id')->get()->keyBy('purchase_requisition_id');

        return [$returned, $notes];
    }

    /*
    |--------------------------------------------------------------------------
    | The head's step — section head or department head
    |--------------------------------------------------------------------------
    |
    | A department requisition passes ONE head before the Store: its section
    | head if the section has one, else its department head, else nobody.
    | RequisitionReviewChain decides which (review_level); the heads are
    | named on Admin > Settings > Departments; Admin and Management stand in
    | for any head. The decision is recorded in department_review_status
    | beside `status`, which is not touched.
    */

    /**
     * The Department Review queue — what this user's department has sent up
     * for their check. Admin and Management see every department's.
     */
    public function departmentReview(Request $request)
    {
        $user = $request->user();

        abort_if($this->departmentReviewCount($user) === null, 403,
            'Only a department head can review department requisitions.');

        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $requisitions = PurchaseRequisition::query()
            ->awaitingDepartmentHead($user)
            ->with(['indentSection', 'indentPerson', 'createdBy'])
            ->withCount('items')
            ->withSum('items', 'amount')
            ->withSum('items as requested_amount', PurchaseRequisition::requestedAmountAggregate())
            ->when($filters['month'] ?? null, fn ($q, $month) => $q->forMonth($month))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->searching($search))
            ->orderBy('requisition_date')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        return view('store.stock.requisitions.department-review', [
            'requisitions' => $requisitions,
            'filters' => $filters,
            'monthOptions' => $this->monthOptions($filters['month'] ?? null),
            'departmentReviewCount' => $this->departmentReviewCount($user),
            'awaitingCount' => PurchaseRequisition::seesEveryRequisition($user)
                ? PurchaseRequisition::query()->awaitingStore()->count()
                : 0,
        ]);
    }

    /** The head accepts the sheet; it now goes to the Store. */
    public function departmentApprove(Request $request, PurchaseRequisition $requisition)
    {
        // A stage-engine sheet's head check is its head stage.
        if ($requisition->usesStageEngine()) {
            return $this->stageApprove($request, $requisition);
        }

        $this->authorizeVisible($requisition);
        $this->authorizeDepartmentHead($requisition);

        DB::transaction(function () use ($requisition) {
            $locked = $this->lockRequisition($requisition);
            abort_unless($locked->awaitingDepartmentHead(), 422,
                'Only a requisition waiting for a head\'s check can be checked.');

            $locked->update([
                'department_review_status' => PurchaseRequisition::DEPT_REVIEW_APPROVED,
                'department_review_note' => null,
            ] + $locked->headDecisionStamp(auth()->user()));

            $this->history->record($locked, PurchaseRequisitionAction::HEAD_APPROVED, [
                'stage' => RequisitionHistory::headStage($locked),
                'from' => PurchaseRequisition::STATUS_SUBMITTED,
            ]);
        });

        return back()->with('success',
            'Requisition '.$requisition->requisition_no.' checked and sent to Store.');
    }

    /**
     * The head sends the sheet back. It stays Submitted — the requester's own
     * screen reads "Returned by Section Head" / "Returned by Department Head"
     * — and becomes editable to them again, so they can amend it and submit
     * once more. review_level is kept, so the resubmission returns to the
     * same head.
     */
    public function departmentReject(Request $request, PurchaseRequisition $requisition)
    {
        // A stage-engine sheet's head returns it like any other stage.
        if ($requisition->usesStageEngine()) {
            // Same contract as before for this form: the reason is "note".
            $request->validate(['note' => ['required', 'string', 'max:1000']], [
                'note.required' => 'Give the requester a reason so they know what to change.',
            ]);
            $request->merge(['comment' => $request->input('note')]);

            return $this->stageReturn($request, $requisition);
        }

        $this->authorizeVisible($requisition);
        $this->authorizeDepartmentHead($requisition);

        $data = $request->validate([
            'note' => ['required', 'string', 'max:1000'],
        ], [
            'note.required' => 'Give the requester a reason so they know what to change.',
        ]);

        DB::transaction(function () use ($requisition, $data) {
            $locked = $this->lockRequisition($requisition);
            abort_unless($locked->awaitingDepartmentHead(), 422,
                'Only a requisition waiting for a head\'s check can be returned.');

            $locked->update([
                'department_review_status' => PurchaseRequisition::DEPT_REVIEW_REJECTED,
                'department_review_note' => $data['note'],
            ] + $locked->headDecisionStamp(auth()->user()));

            // On the stage engine the sheet is back with its raiser: no stage
            // waits until they resubmit, which starts the next cycle.
            if ($locked->usesStageEngine()) {
                $locked->forceFill(['current_stage' => null])->save();
            }

            // The reason is kept here too: the sheet's own note is cleared
            // when it is resubmitted, the history row is not.
            $this->history->record($locked, PurchaseRequisitionAction::HEAD_RETURNED, [
                'stage' => RequisitionHistory::headStage($locked),
                'from' => PurchaseRequisition::STATUS_SUBMITTED,
                'comment' => $data['note'],
            ]);
        });

        return back()->with('success',
            'Requisition '.$requisition->requisition_no.' returned to the requester.');
    }

    /**
     * The Month filter's choices: the last 24 months, newest first, plus
     * the selected month when it is older. A select rather than the browser's
     * month box, which shows an unreadable "--------- ----" when empty.
     *
     * @return array<string, string> "Y-m" => "September 2026"
     */
    private function monthOptions(?string $selected): array
    {
        $options = [];
        $month = LocalTime::now()->startOfMonth();

        for ($i = 0; $i < 24; $i++) {
            $options[$month->format('Y-m')] = $month->format('F Y');
            $month = $month->copy()->subMonth();
        }

        if ($selected && ! isset($options[$selected])) {
            $options[$selected] = Carbon::createFromFormat('!Y-m', $selected)->format('F Y');
        }

        return $options;
    }

    private function authorizeDepartmentHead(PurchaseRequisition $requisition): void
    {
        // On the stage engine only the head named on the plan acts — not
        // Admin or Management, and never the raiser.
        if ($requisition->usesStageEngine()) {
            abort_unless($this->workflow->canAct($requisition, auth()->user()), 403,
                'Only the '.strtolower($requisition->reviewLevelLabel()).' of this requisition can check it.');
        }

        abort_unless($requisition->isDepartmentHeadFor(auth()->user()), 403,
            'Only the '.strtolower($requisition->reviewLevelLabel()).' of this requisition can check it.');

        abort_unless($requisition->awaitingDepartmentHead(), 422,
            'Only a requisition waiting for a head\'s check can be checked.');
    }

    /**
     * Approve the stage a stage-engine sheet waits at — the head check, the
     * Store Head, Finance & Commercial, Operation Head alike. Only
     * the person named on the sheet's plan; the raiser never.
     */
    public function stageApprove(Request $request, PurchaseRequisition $requisition)
    {
        $this->authorizeVisible($requisition);
        $user = $request->user();

        if ($requisition->isRaisedBy($user)) {
            return back()->with('error', 'You raised this requisition, so another person must approve it.');
        }

        abort_unless($requisition->usesStageEngine(), 422, 'This requisition follows the earlier approval steps.');
        abort_unless($this->workflow->canAct($requisition, $user), 403, 'This requisition is not waiting for your approval.');

        $data = $request->validate(['comment' => ['nullable', 'string', 'max:1000']]);

        $stageName = null;
        $storeStage = false;
        $next = null;

        DB::transaction(function () use ($request, $requisition, $user, $data, &$stageName, &$storeStage, &$next) {
            // Re-checked under the lock: a second click finds the stage done.
            $locked = $this->lockRequisition($requisition);
            abort_unless($this->workflow->canAct($locked, $user), 422,
                'This stage has already been approved. Reload the page to see where the requisition is now.');

            $stage = $this->workflow->currentStage($locked);
            $stageName = $stage?->displayLabel();
            $storeStage = $stage?->stamp_source === \App\Models\RequisitionSignatureBlock::STAMP_STORE_HEAD;
            $next = $this->workflow->approve($locked, $user, $data['comment'] ?? null, (int) $request->input('send_to') ?: null);
        });

        $message = 'Requisition '.$requisition->requisition_no.' approved'
            .($stageName ? ' at '.$stageName : '').'. '
            .($next ? 'Now with '.($next->assignee_name ?: $next->displayLabel()).'.' : 'All stages are complete.');

        // The Store taking the sheet is when it hears about lines the Item
        // Master has never carried — as the old flow's Received did.
        if ($storeStage) {
            $unknown = $requisition->items()->notInItemMaster()->count();

            return redirect()->route('store.stock.requisitions.show', $requisition)->with('success', $message
                .($unknown > 0
                    ? ' '.$unknown.' item'.($unknown === 1 ? ' is' : 's are').' not in the Item Master — see the notice below to add '.($unknown === 1 ? 'it' : 'them').'.'
                    : ''));
        }

        return back()->with('success', $message);
    }

    /**
     * Return a stage-engine sheet to the PREVIOUS stage, with a reason. From
     * the first stage after Prepared it goes back to the raiser. Only the
     * person the sheet waits for; the reason is kept in the history.
     */
    public function stageReturn(Request $request, PurchaseRequisition $requisition)
    {
        $this->authorizeVisible($requisition);
        $user = $request->user();

        abort_unless($requisition->usesStageEngine(), 422, 'This requisition follows the earlier approval steps.');
        abort_unless($this->workflow->canAct($requisition, $user), 403, 'This requisition is not waiting for you.');

        $data = $request->validate([
            'comment' => ['required', 'string', 'max:1000'],
        ], [
            'comment.required' => 'Give a reason for returning it, so they know what to change.',
        ]);

        $next = null;

        DB::transaction(function () use ($requisition, $user, $data, &$next) {
            $locked = $this->lockRequisition($requisition);
            abort_unless($this->workflow->canAct($locked, $user), 422,
                'This stage has already been acted on. Reload the page to see where the requisition is now.');

            $next = $this->workflow->returnToPrevious($locked, $user, $data['comment']);
        });

        return back()->with('success', 'Requisition '.$requisition->requisition_no.' returned to '
            .($next ? ($next->assignee_name ?: $next->displayLabel()) : 'the requester').'.');
    }

    /**
     * Step 3d — the approver the sheet waits for changes line quantities at
     * their stage: up or down, 0 for "not approved", one reason per save.
     * Approving stays a separate click, so the new totals can be read first.
     */
    public function stageQuantities(Request $request, PurchaseRequisition $requisition)
    {
        $this->authorizeVisible($requisition);
        $user = $request->user();

        abort_unless($requisition->usesStageEngine(), 422, 'This requisition follows the earlier approval steps.');
        abort_unless($this->workflow->canAct($requisition, $user), 403, 'This requisition is not waiting for you.');

        $data = $request->validate([
            'qty' => ['required', 'array', 'min:1'],
            'qty.*' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'comment' => ['required', 'string', 'max:1000'],
        ], [
            'qty.*.required' => 'Enter a quantity on every line (0 if it is not approved).',
            'qty.*.numeric' => 'Quantities must be numbers.',
            'qty.*.min' => 'A quantity cannot be below 0.',
            'comment.required' => 'Give a reason for the change.',
        ]);

        $count = 0;

        DB::transaction(function () use ($requisition, $user, $data, &$count) {
            $locked = $this->lockRequisition($requisition);
            abort_unless($this->workflow->canAct($locked, $user), 422,
                'This stage has already been acted on. Reload the page to see where the requisition is now.');

            $count = $this->workflow->changeQuantities($locked, $user, $data['qty'], $data['comment']);
        });

        return back()->with('success', $count.' quantit'.($count === 1 ? 'y' : 'ies').' changed on '
            .$requisition->requisition_no.'. Approve when ready.');
    }

    /**
     * The Section / Department Head the sheet waits for adds items their staff
     * forgot. Only new items: one already on the sheet is changed with Change
     * Quantities. Stock, last purchase and rate are read for each new line as
     * on any sheet; approving stays a separate click.
     */
    public function stageAddItems(Request $request, PurchaseRequisition $requisition)
    {
        $this->authorizeVisible($requisition);
        $user = $request->user();

        $byStore = ! $this->workflow->canAddItems($requisition, $user) && $this->storeMayCorrect($requisition, $user);

        abort_unless($byStore || $requisition->usesStageEngine(), 422, 'This requisition follows the earlier approval steps.');
        abort_unless($byStore || $this->workflow->canAddItems($requisition, $user), 403, 'Only the head this requisition waits for, or the Store, can add items to it.');

        $data = $request->validate([
            'new_items' => ['required', 'array', 'min:1', 'max:50'],
            'new_items.*.stock_item_id' => ['required', 'integer', 'distinct', 'exists:stock_items,id'],
            'new_items.*.qty_requested' => ['required', 'numeric', 'min:0.0001', 'max:9999999999'],
            'new_items.*.rate_appx' => ['nullable', 'numeric', 'min:0'],
            'new_items.*.remarks' => ['nullable', 'string', 'max:1000'],
            'add_comment' => ['required', 'string', 'max:1000'],
        ], [
            'new_items.required' => 'Add at least one item.',
            'new_items.*.stock_item_id.required' => 'Select the item on every line.',
            'new_items.*.stock_item_id.distinct' => 'An item can be added only once.',
            'new_items.*.qty_requested.required' => 'Enter a quantity on every line.',
            'new_items.*.qty_requested.min' => 'A quantity must be more than 0.',
            'add_comment.required' => 'Give a reason for adding the items.',
        ]);

        $count = 0;

        DB::transaction(function () use ($requisition, $user, $data, $byStore, &$count) {
            $locked = $this->lockRequisition($requisition);
            abort_unless($byStore ? $this->storeMayCorrect($locked, $user) : $this->workflow->canAddItems($locked, $user), 422,
                'This stage has already been acted on. Reload the page to see where the requisition is now.');

            $onSheet = $locked->items()->pluck('stock_item_id')->filter()->map(fn ($id) => (int) $id)->all();
            $clash = collect($data['new_items'])->pluck('stock_item_id')->map(fn ($id) => (int) $id)->intersect($onSheet);

            if ($clash->isNotEmpty()) {
                $names = StockItem::whereIn('id', $clash->all())->pluck('name')->implode(', ');

                throw ValidationException::withMessages([
                    'new_items' => $names.' is already on this requisition. Change its quantity under Change Quantities instead.',
                ]);
            }

            $before = $locked->items()->pluck('id')->all();
            $this->syncItems($locked, array_values($data['new_items']), Carbon::parse($locked->requisition_date), true);

            $added = $locked->items()->whereNotIn('id', $before)->get();
            $count = $added->count();

            $this->requisitions->refreshStock($locked);
            $this->workflow->recordItemsAdded($locked, $added->map(fn ($line) => [
                'item' => $line->displayName(), 'change' => 'added', 'old_qty' => 0.0, 'new_qty' => (float) $line->qty_requested,
            ])->all(), $data['add_comment'], $byStore);
        });

        return back()->with('success', $count.' item'.($count === 1 ? '' : 's').' added to '
            .$requisition->requisition_no.'. Approve when ready.');
    }

    /**
     * Cancel — close the sheet for good, with a reason. Its raiser while it
     * is theirs (draft or sent back), Admin before approval. Either flow.
     * Replaces deleting a submitted sheet: a cancelled one stays on record.
     */
    public function cancel(Request $request, PurchaseRequisition $requisition)
    {
        $this->authorizeVisible($requisition);
        $user = $request->user();

        if (! $requisition->canBeCancelledBy($user)) {
            return back()->with('error', 'You cannot cancel this requisition. Its requester can while it is with them; Admin can until it is approved.');
        }

        $data = $request->validate([
            'comment' => ['required', 'string', 'max:1000'],
        ], [
            'comment.required' => 'Give a reason for cancelling it.',
        ]);

        DB::transaction(function () use ($requisition, $user, $data) {
            $locked = $this->lockRequisition($requisition);
            abort_unless($locked->canBeCancelledBy($user), 422,
                'This requisition has already moved on. Reload the page to see where it is now.');

            $this->workflow->cancel($locked, $user, $data['comment']);
            $this->releaseMerged($locked, 'Final requisition '.$locked->requisition_no.' was cancelled.');
        });

        return redirect()->route('store.stock.requisitions.show', $requisition)
            ->with('success', 'Requisition '.$requisition->requisition_no.' cancelled.');
    }

    /*
    |--------------------------------------------------------------------------
    | The merge (Step 4)
    |--------------------------------------------------------------------------
    |
    | A department sheet ends at "Received by Store". The Store picks the
    | received sheets of ONE month and merges them into its final Purchase
    | Requisition: a draft, one line per item (quantities added, the User
    | Dept. cell listing every department that asked). The Store checks it,
    | adds its own items if any, and submits — the final sheet then goes
    | Store Head → Finance & Commercial → Operation Head.
    |
    | One month per final sheet: the same items are requested every month,
    | and the monthly report must count each month's demand in that month.
    */

    public function merge(Request $request)
    {
        abort_unless(PurchaseRequisition::canMerge($request->user()), 403,
            'Only the Store team can merge requisitions into a final requisition.');

        // One JSON field, as on the entry form: see readCompactLines().
        $this->readJsonField($request, 'lines_json', 'lines');

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct'],
            'lines' => ['nullable', 'array'],
            'lines.*.include' => ['nullable', 'in:0,1'],
            'lines.*.qty' => ['nullable', 'numeric', 'min:0'],
            'lines.*.adjustment' => self::ADJUSTMENT_RULE,
        ] + PlanningMonths::rules(), PlanningMonths::messages() + self::adjustmentMessages('lines.*.adjustment') + [
            'ids.required' => 'Select at least one received requisition to merge.',
            'ids.min' => 'Select at least one received requisition to merge.',
        ]);

        $user = $request->user();

        $final = DB::transaction(function () use ($request, $data, $user) {
            $sources = PurchaseRequisition::whereIn('id', $data['ids'])
                ->orderBy('requisition_date')->orderBy('id')
                ->lockForUpdate()->get();

            abort_unless($sources->count() === count($data['ids']), 422,
                'A selected requisition no longer exists. Reload the page and try again.');

            $notReady = $sources->reject(fn (PurchaseRequisition $r) => $r->isReadyToMerge());
            if ($notReady->isNotEmpty()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['ids' => 'Only requisitions received by Store and not yet merged can be merged: '
                    .$notReady->pluck('requisition_no')->implode(', ').'.']);
            }

            $months = $sources->map(fn (PurchaseRequisition $r) => $r->requisition_date?->format('Y-m'))->unique();
            if ($months->count() > 1) {
                throw \Illuminate\Validation\ValidationException::withMessages(['ids' => 'Merge one month at a time. The selection covers '
                    .$months->map(fn ($m) => Carbon::createFromFormat('!Y-m', $m)->format('F Y'))->implode(', ').'.']);
            }

            // Dated in the sources' month: today while that month runs, else
            // the latest source's date — so the month's report carries it.
            $latest = $sources->max('requisition_date');
            $date = LocalTime::now()->format('Y-m') === $months->first() ? LocalTime::today() : Carbon::parse($latest);

            $lines = $this->mergeSourceLines($sources);

            // The Store's own choices from the review screen: an item hidden,
            // or its quantity changed. Nothing is hidden by stock on its own.
            $adjustments = [];
            if (is_array($request->input('lines'))) {
                $lines = $this->applyMergeChoices($lines, $request->input('lines'));
                $adjustments = $request->input('lines');
            }

            if ($lines === []) {
                throw \Illuminate\Validation\ValidationException::withMessages(['ids' => 'The selected requisitions have no quantities to merge. Keep at least one item with a quantity.']);
            }

            $final = PurchaseRequisition::create([
                'requisition_no' => $this->numbers->next(null, $date),
                'requisition_date' => $date->toDateString(),
                'mode' => PurchaseRequisition::MODE_MULTI,
                'level' => PurchaseRequisition::LEVEL_FINAL,
                'department_role' => null,
                'unit_name' => config('stock.company_name'),
                'status' => PurchaseRequisition::STATUS_DRAFT,
                'remarks' => 'Merged from '.$sources->pluck('requisition_no')->implode(', ').'.',
                'planning_months' => isset($data['months']) ? PlanningMonths::clean($data['months']) : null,
                'uses_adjustment' => true,
                'created_by' => $user->id,
            ]);

            $this->syncItems($final, $lines, $date, false, $adjustments);

            foreach ($sources as $source) {
                $source->forceFill([
                    'merged_into_id' => $final->id,
                    'merged_at' => now(),
                    'merged_by' => $user->id,
                ])->save();

                $this->history->record($source, PurchaseRequisitionAction::MERGED, [
                    'stage' => PurchaseRequisitionAction::STAGE_STORE,
                    'from' => $source->status,
                    'comment' => 'Merged into final requisition '.$final->requisition_no.'.',
                    'meta' => ['merged_into' => $final->requisition_no],
                ]);

                app(\App\Services\RequisitionNotifier::class)->merged($source, $final, $user);
            }

            $this->history->record($final, PurchaseRequisitionAction::MERGED, [
                'stage' => PurchaseRequisitionAction::STAGE_RAISER,
                'comment' => 'Made from '.$sources->count().' department requisition'.($sources->count() === 1 ? '' : 's')
                    .': '.$sources->pluck('requisition_no')->implode(', ').'.',
                'meta' => ['sources' => $sources->pluck('requisition_no')->all()],
            ]);

            return $final;
        });

        if (isset($data['months'])) {
            PlanningMonths::remember($final->planningMonths());
        }

        return redirect()
            ->route('store.stock.requisitions.edit', $final)
            ->with('success', 'Final requisition '.$final->requisition_no.' created as a draft from '
                .count($data['ids']).' department requisition'.(count($data['ids']) === 1 ? '' : 's')
                .'. Check the quantities, add any Store items, then submit it for approval.');
    }

    /**
     * Merge several INDIVIDUAL requisitions into one — of one section or of
     * several.
     *
     * Offered on My Approvals to the Store HEAD only, for individual sheets waiting at
     * the Store's Received step. The oldest sheet is kept: the others' items
     * are added to it (one line per item, quantities added up) and it carries
     * on through Received → Finance → Operation as before. The others are
     * closed as "Merged" and point to it, so nothing is counted twice.
     *
     * Sheets of different sections or departments may be merged; each line
     * keeps its own User Dept./ Section, and the kept sheet's header (section,
     * requester, approvers) carries the merged one.
     */
    public function mergeIndividual(Request $request)
    {
        $user = $request->user();

        if (! PurchaseRequisition::canMergeIndividual($user)) {
            return back()->withErrors(['ids' => 'Only a Store user who may merge requisitions can merge individual requisitions.']);
        }

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:2'],
            'ids.*' => ['integer', 'distinct'],
        ], [
            'ids.required' => 'Tick at least two individual requisitions to merge.',
            'ids.min' => 'Tick at least two individual requisitions to merge.',
        ]);

        // Only what is waiting for THIS user at the Store's Received step.
        $waiting = $this->workflow->waitingFor($user)
            ->filter(fn (PurchaseRequisition $r) => $r->isIndividual()
                && $r->waitingStage?->stamp_source === \App\Models\RequisitionSignatureBlock::STAMP_STORE_HEAD)
            ->keyBy('id');

        $notWaiting = collect($data['ids'])->reject(fn ($id) => $waiting->has($id));
        if ($notWaiting->isNotEmpty()) {
            return back()->withErrors(['ids' => 'Only individual requisitions waiting for you at the Store step can be merged. Reload the page and try again.']);
        }

        // Any sections or departments may be merged together (owner,
        // 2026-11-14); each item keeps its User Dept./ Section.

        $target = DB::transaction(function () use ($data, $user) {
            $sheets = PurchaseRequisition::whereIn('id', array_map('intval', $data['ids']))
                ->orderBy('submitted_at')->orderBy('id')
                ->lockForUpdate()->get();

            $target = $sheets->first();
            $others = $sheets->slice(1)->values();

            $lines = $this->mergeSourceLines($sheets);
            if ($lines === []) {
                throw \Illuminate\Validation\ValidationException::withMessages(['ids' => 'The selected requisitions have no quantities to merge.']);
            }

            // One line per item, figures recalculated from today's stock.
            $this->syncItems($target, $lines, Carbon::parse($target->requisition_date));

            $note = 'Merged with '.$others->pluck('requisition_no')->implode(', ').'.';
            $target->forceFill(['remarks' => trim(($target->remarks ? $target->remarks.' ' : '').$note)])->save();

            foreach ($others as $other) {
                $other->forceFill([
                    'merged_into_id' => $target->id,
                    'merged_at' => now(),
                    'merged_by' => $user->id,
                    // Closed: it no longer waits at any stage.
                    'status' => PurchaseRequisition::STATUS_STORE_REVIEWED,
                    'store_ack_by' => $user->id,
                    'store_ack_at' => now(),
                    'current_stage' => null,
                ])->save();

                $this->history->record($other, PurchaseRequisitionAction::MERGED, [
                    'stage' => PurchaseRequisitionAction::STAGE_STORE,
                    'from' => PurchaseRequisition::STATUS_SUBMITTED,
                    'comment' => 'Merged into individual requisition '.$target->requisition_no.'.',
                    'meta' => ['merged_into' => $target->requisition_no],
                ]);
            }

            $this->history->record($target, PurchaseRequisitionAction::MERGED, [
                'stage' => PurchaseRequisitionAction::STAGE_STORE,
                'comment' => $note,
                'meta' => ['sources' => $others->pluck('requisition_no')->all()],
            ]);

            return $target;
        });

        return redirect()
            ->route('store.stock.requisitions.show', $target)
            ->with('success', count($data['ids']).' individual requisitions merged into '.$target->requisition_no
                .'. Check the items, then mark it Received.');
    }

    /**
     * Every item line of the sheets being merged, in the shape the Final
     * sheet is written from. Lines an approver set to 0 are left out.
     *
     * @param  \Illuminate\Support\Collection<int, PurchaseRequisition>  $sources
     * @return list<array<string, mixed>>
     */
    private function mergeSourceLines($sources): array
    {
        $sources->load('items', 'indentSection');
        $lines = [];

        foreach ($sources as $source) {
            $dept = $source->indentSection?->name
                ?: ($source->department_role ? $source->departmentLabel() : null);

            foreach ($source->items as $line) {
                if ((float) $line->qty_requested <= 0) {
                    continue; // set to 0 — not approved — on the way through
                }

                $lines[] = [
                    'stock_item_id' => $line->stock_item_id,
                    'custom_item_name' => $line->stock_item_id ? null : $line->custom_item_name,
                    'specification' => $line->specification,
                    'type' => $line->type,
                    'user_dept' => $line->user_dept ?: $dept,
                    'qty_requested' => (float) $line->qty_requested,
                    'rate_appx' => $line->rate_appx,
                    'remarks' => $line->remarks,
                ];
            }
        }

        return $lines;
    }

    /**
     * One line per item, then the Store's choices from the review applied:
     * include = 0 hides the item from the Final sheet, qty replaces the total.
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, array{include?: string, qty?: string|float}>  $choices keyed by PurchaseRequisitionService::lineKey()
     * @return list<array<string, mixed>>
     */
    private function applyMergeChoices(array $lines, array $choices): array
    {
        $out = [];

        foreach ($this->requisitions->mergeLines($lines) as $line) {
            $choice = $choices[$this->requisitions->lineKey($line)] ?? null;

            if ($choice !== null) {
                if (($choice['include'] ?? '1') === '0') {
                    continue;
                }

                if (isset($choice['qty']) && $choice['qty'] !== '') {
                    $line['qty_requested'] = (float) $choice['qty'];
                }
            }

            if ((float) $line['qty_requested'] > 0) {
                $out[] = $line;
            }
        }

        return $out;
    }

    /**
     * The step before merging: the selected sheets' items, one row each, with
     * the stock on hand beside what was asked for. Items the stock already
     * covers are highlighted; the Store keeps, reduces or hides each one, then
     * creates the Final sheet. Read-only — nothing is saved here.
     */
    public function mergeReview(Request $request)
    {
        abort_unless(PurchaseRequisition::canMerge($request->user()), 403,
            'Only the Store team can merge requisitions into a final requisition.');

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct'],
        ], ['ids.required' => 'Select at least one received requisition to merge.']);

        $sources = PurchaseRequisition::whereIn('id', $data['ids'])->orderBy('requisition_date')->orderBy('id')->get();

        $problem = match (true) {
            $sources->count() !== count($data['ids']) => 'A selected requisition no longer exists. Reload the page and try again.',
            $sources->reject(fn (PurchaseRequisition $r) => $r->isReadyToMerge())->isNotEmpty()
                => 'Only requisitions received by Store and not yet merged can be merged.',
            $sources->map(fn (PurchaseRequisition $r) => $r->requisition_date?->format('Y-m'))->unique()->count() > 1
                => 'Merge one month at a time.',
            default => null,
        };

        if ($problem) {
            return redirect()->route('store.stock.requisitions.my-approvals')->withErrors(['ids' => $problem]);
        }

        $merged = collect($this->requisitions->mergeLines($this->mergeSourceLines($sources)));

        $itemIds = $merged->pluck('stock_item_id')->filter()->unique()->values()->all();
        $snapshots = $this->requisitions->snapshots($itemIds);
        $items = \App\Models\StockItem::whereIn('id', $itemIds)->get()->keyBy('id');

        $rows = $merged->map(function (array $line) use ($snapshots, $items) {
            $item = $line['stock_item_id'] ? $items->get($line['stock_item_id']) : null;
            $stock = $line['stock_item_id'] ? ($snapshots[$line['stock_item_id']]['stock_in_hand'] ?? null) : null;
            $requested = (float) $line['qty_requested'];
            $safety = $line['stock_item_id'] ? ($snapshots[$line['stock_item_id']]['safety_stock'] ?? null) : null;
            $needed = $stock === null ? $requested : $this->requisitions->toBeProcured($requested, $stock, $safety);

            return [
                'key' => $this->requisitions->lineKey($line),
                'name' => $item?->name ?? $line['custom_item_name'],
                'sku' => $item?->sku,
                'uom' => $item?->uom,
                'sections' => $line['user_dept'],
                'requested' => $requested,
                'stock' => $stock,
                'needed' => $needed,
                // As syncItems() will save it, and as PlanningQty reads it.
                'rate' => ($line['rate_appx'] ?? null) !== null && $line['rate_appx'] !== ''
                    ? (float) $line['rate_appx']
                    : ($line['stock_item_id'] ? ($snapshots[$line['stock_item_id']]['last_purchase_rate'] ?? null) : null),
                // Months => calculated planning quantity, for whichever months are ticked.
                'plans' => collect(range(PlanningMonths::MIN, PlanningMonths::MAX))->mapWithKeys(fn (int $m) => [$m => \App\Support\PlanningQty::qty(
                    $line['stock_item_id'] ? ($snapshots[$line['stock_item_id']]['consumption_last_month'] ?? null) : null, $m
                )])->all(),
                'covered' => $stock !== null && $stock >= $requested,
                'partial' => $stock !== null && $stock > 0 && $stock < $requested,
            ];
        })->values();

        return view('store.stock.requisitions.merge-review', [
            'sources' => $sources,
            'rows' => $rows,
            'planningMonths' => PlanningMonths::fromRequest($request),
        ]);
    }

    /**
     * Free the department sheets merged into this final sheet — it is being
     * deleted or cancelled — so they can be merged again. Recorded on each.
     */
    private function releaseMerged(PurchaseRequisition $final, string $reason): void
    {
        if ($final->isDepartmentLevel()) {
            return;
        }

        PurchaseRequisition::where('merged_into_id', $final->id)->lockForUpdate()->get()
            ->each(function (PurchaseRequisition $source) use ($reason) {
                $source->forceFill(['merged_into_id' => null, 'merged_at' => null, 'merged_by' => null])->save();

                $this->history->record($source, PurchaseRequisitionAction::MERGE_RELEASED, [
                    'stage' => PurchaseRequisitionAction::STAGE_STORE,
                    'from' => $source->status,
                    'comment' => $reason.' This requisition can be merged again.',
                ]);
            });
    }

    /**
     * How many sheets wait on this user as a head — of a section or of a
     * department — or NULL when they head neither, which is what hides the
     * tab.
     */
    private function departmentReviewCount(?\App\Models\User $user): ?int
    {
        return PurchaseRequisition::departmentReviewCountFor($user);
    }

    /**
     * What the head's step is set to when a sheet is submitted: pending at
     * the first level of the chain that applies, or nothing. A final sheet
     * has no such step, and a department with no head goes straight to the
     * Store rather than waiting on nobody.
     *
     * @return array{department_review_status: ?string, review_level: ?string}
     */
    private function reviewOnSubmit(string $level, ?User $requester, ?IndentSection $section, ?string $department): array
    {
        if ($level !== PurchaseRequisition::LEVEL_DEPARTMENT) {
            return ['department_review_status' => null, 'review_level' => null];
        }

        return RequisitionReviewChain::onSubmit($requester, $section, $department);
    }

    /**
     * "Received" — the Store has seen the request.
     *
     * Moves Submitted to Store Reviewed and stamps the existing store_ack_by /
     * store_ack_at columns, which is what the printed sheet's store signature
     * box has always meant. Gated on store.requisition.review, the permission
     * the seeder already grants to store, admin and management.
     */
    public function markReceived(Request $request, PurchaseRequisition $requisition)
    {
        $this->authorizeTransition('store.requisition.review');

        // Refused with a message the user actually sees: the app's 403 page
        // prints a fixed text and would hide the reason.
        if ($requisition->isRaisedBy(auth()->user())) {
            return back()->with('error', 'You raised this requisition, so another person must mark it received.');
        }

        // The old flow's step. A stage-engine sheet is taken by its Store
        // Head stage instead (stageApprove).
        abort_if($requisition->usesStageEngine(), 422, 'This requisition is approved stage by stage. Use Approve at the Store Head stage.');

        $data = $request->validate(['comment' => ['nullable', 'string', 'max:1000']]);

        DB::transaction(function () use ($requisition, $data) {
            $locked = $this->lockRequisition($requisition);
            abort_unless($locked->awaitingStoreReceipt(), 422,
                'Only a requisition that has been submitted and not yet received can be marked received.');

            $locked->update([
                'status' => PurchaseRequisition::STATUS_STORE_REVIEWED,
                'store_ack_by' => auth()->id(),
                'store_ack_at' => now(),
            ]);

            // Stock as the Store finds it today, not as it was when raised.
            if ($locked->isDepartmentLevel()) {
                $this->requisitions->refreshStock($locked);
            }

            $this->history->record($locked, PurchaseRequisitionAction::RECEIVED, [
                'stage' => PurchaseRequisitionAction::STAGE_STORE,
                'from' => PurchaseRequisition::STATUS_SUBMITTED,
                'comment' => $data['comment'] ?? null,
            ]);
        });

        // Lines naming something the Item Master has never carried. The
        // Store is the one who decides whether it should, so the moment they
        // take the sheet is the moment to say so — the show screen carries
        // the per-item action.
        $unknown = $requisition->items()->notInItemMaster()->count();

        return redirect()
            ->route('store.stock.requisitions.show', $requisition)
            ->with('success', 'Requisition '.$requisition->requisition_no.' marked as received by Store.'
                .($unknown > 0
                    ? ' '.$unknown.' item'.($unknown === 1 ? ' is' : 's are').' not in the Item Master — see the notice below to add '.($unknown === 1 ? 'it' : 'them').'.'
                    : ''));
    }

    /**
     * "Approve" — the request is accepted and may go to procurement.
     *
     * Moves Store Reviewed to Approved and stamps approved_by / approved_at.
     *
     * Gated on store.requisition.approve, which PurchaseRequisitionPermissionSeeder
     * deliberately gives to admin and management but NOT to store: whoever
     * raises a requisition must not be the one approving the spend, which is
     * the whole point of the separate signature boxes on the paper form. That
     * rule is left exactly as it was found.
     */
    public function approve(Request $request, PurchaseRequisition $requisition)
    {
        $this->authorizeTransition('store.requisition.approve');

        if ($requisition->isRaisedBy(auth()->user())) {
            return back()->with('error', 'You raised this requisition, so another person must approve it.');
        }

        abort_if($requisition->usesStageEngine(), 422, 'This requisition is approved stage by stage. Use Approve at the current stage.');

        $data = $request->validate(['comment' => ['nullable', 'string', 'max:1000']]);

        DB::transaction(function () use ($requisition, $data) {
            $locked = $this->lockRequisition($requisition);
            abort_unless($locked->awaitingApproval(), 422,
                'Only a requisition the Store has received can be approved.');

            $locked->update([
                'status' => PurchaseRequisition::STATUS_APPROVED,
                'approved_by' => auth()->id(),
                'approved_at' => now(),
            ]);

            $this->history->record($locked, PurchaseRequisitionAction::APPROVED, [
                'stage' => PurchaseRequisitionAction::STAGE_FINAL_APPROVAL,
                'from' => PurchaseRequisition::STATUS_STORE_REVIEWED,
                'comment' => $data['comment'] ?? null,
            ]);
        });

        return back()->with('success',
            'Requisition '.$requisition->requisition_no.' approved.');
    }

    /**
     * Asks the workflow permission the same way the route guards do — role OR
     * permission — so a change to one is readable next to the other.
     */
    private function authorizeTransition(string $permission): void
    {
        $user = auth()->user();

        abort_unless($user && $user->can($permission), 403,
            'You do not have permission to take this action on a requisition.');
    }

    public function store(Request $request)
    {
        $defaults = $this->defaultsFor($request);
        $data = $this->applyDefaults($this->validated($request), $defaults);

        $requisition = DB::transaction(function () use ($data, $defaults) {
            // Optional fields are absent from the validated array when they are
            // not posted at all, so every read of one has to tolerate a missing
            // key, not just an empty value.
            $section = ($data['indent_section_id'] ?? null)
                ? IndentSection::find($data['indent_section_id'])
                : null;

            $date = Carbon::parse($data['requisition_date']);

            // A number typed on the form wins — it lets a paper document that
            // already carries a number be entered as-is. Otherwise the
            // allocator takes the next one for this section and month — the
            // chosen section for the Store, the user's own for a department.
            //
            // The key may be ABSENT, not merely empty: the form drops the
            // field's name when the operator never edited the suggestion, so
            // that an untouched preview cannot bypass the allocator.
            $number = ($data['requisition_no'] ?? null)
                ?: $this->numbers->next($defaults->numberSection() ?? $section?->name, $date);

            // Which sheet this is, and whose department: decided by who is
            // raising it, and fixed at creation so a later change of role
            // does not move the sheet to a different head's queue.
            $level = $defaults->level;
            $department = $defaults->department;
            $submitting = $data['action'] === 'submit';

            // Which head (if any) the sheet stops at. Decided against the
            // requester and their section NOW; a returned sheet finds its
            // way back through the chain again on resubmit.
            $review = $submitting
                ? $this->reviewOnSubmit($level, auth()->user(), $section ?: $defaults->section, $department)
                : ['department_review_status' => null, 'review_level' => null];

            $requisition = PurchaseRequisition::create([
                'requisition_no' => $number,
                'requisition_date' => $data['requisition_date'],
                'mode' => $data['mode'],
                'level' => $level,
                'requisition_type' => $this->typeFor($defaults, $data['requisition_type'] ?? null),
                'department_role' => $department,
                'unit_name' => $data['unit_name'] ?? config('stock.company_name'),
                'indent_section_id' => $data['indent_section_id'] ?? null,
                'indent_person_id' => $data['indent_person_id'] ?? null,
                'contact' => $data['contact'] ?? null,
                'status' => $submitting
                    ? PurchaseRequisition::STATUS_SUBMITTED
                    : PurchaseRequisition::STATUS_DRAFT,
                'submitted_at' => $submitting ? now() : null,
                'department_review_status' => $review['department_review_status'],
                'review_level' => $review['review_level'],
                'remarks' => $data['remarks'] ?? null,
                'created_by' => auth()->id(),
            ]);

            $this->syncItems($requisition, $data['items'], $date);

            if ($submitting) {
                // Every new submission goes onto the stage engine. Refuses,
                // rolling the whole save back, if an approver is not set or
                // the raiser holds a stage.
                $this->workflow->start($requisition, (int) request()->input('send_to') ?: null);
                $this->header->snapshot($requisition);
            }

            $this->history->record($requisition, $submitting
                ? PurchaseRequisitionAction::SUBMITTED
                : PurchaseRequisitionAction::CREATED, [
                    'stage' => PurchaseRequisitionAction::STAGE_RAISER,
                ]);

            return $requisition;
        });

        return redirect()
            ->route('store.stock.requisitions.show', $requisition)
            ->with('success', $this->savedMessage($requisition));
    }

    /**
     * Says where the sheet went, not just that it saved: a department user
     * needs to know whether it is now with their head or with the Store.
     */
    private function savedMessage(PurchaseRequisition $requisition): string
    {
        $no = 'Requisition '.$requisition->requisition_no;

        if ($requisition->status !== PurchaseRequisition::STATUS_SUBMITTED) {
            return $no.' saved as draft.';
        }

        if (! $requisition->awaitingDepartmentHead()) {
            return $no.' submitted to Store.';
        }

        // "…to the Cutting section head" / "…to the Production department head".
        $with = $requisition->review_level === RequisitionReviewChain::LEVEL_SECTION
            ? ($requisition->indentSection?->name ?: $requisition->departmentLabel()).' section head'
            : $requisition->departmentLabel().' department head';

        return $no.' submitted to the '.$with.' for checking.';
    }

    /**
     * Refuse a requisition this user is not allowed to see.
     *
     * The list is scoped by visibleTo(), but a scoped user could otherwise
     * still reach any requisition by typing its id into the address bar —
     * hiding a row from a listing is not a guard. Called by every action that
     * takes a single requisition.
     *
     * 404 rather than 403: to someone who may not see it, a requisition raised
     * by another department does not exist, and a 403 would confirm that the
     * number is real.
     */
    private function authorizeVisible(PurchaseRequisition $requisition): void
    {
        abort_unless($requisition->isVisibleTo(auth()->user()), 404);
    }

    public function show(PurchaseRequisition $requisition)
    {
        $this->authorizeVisible($requisition);

        $requisition->load([
            'items.stockItem', 'items.itemCategory',
            'indentSection', 'indentPerson', 'createdBy',
            'departmentCheckedBy', 'sectionCheckedBy', 'storeAckBy', 'accountsAckBy', 'checkedBy', 'approvedBy',
            'actions.user', 'mergedInto', 'mergedSources.indentSection',
        ]);

        $user = auth()->user();

        return view('store.stock.requisitions.show', [
            'requisition' => $requisition,
            'signatures' => $this->signatures->forRequisition($requisition),
            'stageTracker' => $this->workflow->tracker($requisition),
            // Lines the Store may want to add to the Item Master. Offered only
            // to whoever reads every requisition AND may create items — the
            // same permission the Item Master screen's own Add button asks —
            // never to the department that raised the sheet.
            'promotableLines' => ($user && PurchaseRequisition::seesEveryRequisition($user) && $user->can('store.items.create'))
                ? $requisition->items->filter(fn ($i) => $i->isCustomItem())->values()
                : collect(),
            'departmentHeadName' => $requisition->isDepartmentLevel()
                ? RequisitionDepartmentHead::headOf($requisition->department_role)?->name
                : null,
            'statusLabels' => PurchaseRequisition::statusLabels(),
            'typeLabels' => PurchaseRequisitionItem::typeLabels(),
            'canDelete' => $requisition->canBeDeletedBy($user),
            // Stock in Hand and Safety Stock are the Store's figures: shown
            // only to whoever works the Store's side, the same rule the entry
            // form uses to hide its stock chips from a department user.
            // An individual sheet shows its stock figures to everyone who can open it.
            'showStockFigures' => $requisition->showsStockTo($user),
            // Step 3d: what each changed line was first requested at this
            // round, and whether this viewer may change quantities now (the
            // person the sheet waits for, at their stage).
            'originalQty' => $this->workflow->originalQuantities($requisition),
            'canChangeQty' => $this->workflow->canAct($requisition, $user),
            'showAdjustment' => $requisition->showsAdjustmentTo($user),
            'canAdjust' => $this->workflow->mayAdjust($requisition, $user),
            // The head the sheet waits for may also add items; the picker lists the Item Master.
            'canAddItems' => $this->workflow->canAddItems($requisition, $user) || $this->storeMayCorrect($requisition, $user),
            'addableItems' => ($this->workflow->canAddItems($requisition, $user) || $this->storeMayCorrect($requisition, $user))
                ? $this->requisitions->selectableItems()->map(fn ($it) => [
                    'id' => $it->id,
                    'label' => ($it->sku ? $it->sku.' — ' : '').$it->name.($it->brand ? ' ('.$it->brand.')' : '').($it->uom ? ' · '.$it->uom : ''),
                ])->values()->all()
                : [],
            // Whether this viewer holds the correction permission AND reads the
            // whole company's requisitions — the Store-correction half of
            // authorizeEditable(), asked the same way so the button and the
            // action agree.
            'canCorrect' => auth()->user()
                && PurchaseRequisition::seesEveryRequisition(auth()->user())
                && $this->storeCorrectionAbilities()['edit'],
        ]);
    }

    /** Which "To Be Procured for N months" groups this sheet's PDF and Excel print. */
    public function planningMonths(Request $request, PurchaseRequisition $requisition)
    {
        $this->authorizeVisible($requisition);
        abort_unless($requisition->planningMonthsChangeableBy($request->user()), 403,
            'The months can be changed by the Store team only, before the requisition is approved.');

        $data = $request->validate(
            ['months' => ['required', 'array', 'max:'.(PlanningMonths::MAX_GROUPS + 1)]] + PlanningMonths::rules(),
            PlanningMonths::messages(),
        );

        $months = PlanningMonths::clean($data['months']);
        $requisition->update(['planning_months' => $months]);
        PlanningMonths::remember($months);

        return back()->with('success', 'The PDF and Excel now show To Be Procured for '.PlanningMonths::label($months).' month'.($months ? 's' : '').'.');
    }

    /** Adj. Qty is a whole figure, as To Be Procured is. Blank: use the calculated one. */
    private const ADJUSTMENT_RULE = ['nullable', 'integer', 'min:0', 'max:9999999999'];

    /** @return array<string, string> */
    private static function adjustmentMessages(string $field): array
    {
        return [
            $field.'.integer' => 'Adj. Qty must be a whole number.',
            $field.'.min' => 'Adj. Qty cannot be below 0.',
            $field.'.max' => 'Adj. Qty is too large.',
        ];
    }

    /** Save the Adj. Qty figures typed on a Final Requisition's items table. */
    public function adjustments(Request $request, PurchaseRequisition $requisition)
    {
        $this->authorizeVisible($requisition);
        $user = $request->user();
        abort_unless($this->workflow->mayAdjust($requisition, $user), 403,
            'Adj. Qty is changed by the Store team before the requisition is submitted, then by the approver it waits for.');

        $this->readJsonField($request, 'adjustments_json', 'adjustments');

        $data = $request->validate([
            'adjustments' => ['required', 'array'],
            'adjustments.*' => self::ADJUSTMENT_RULE,
            'adjustment_reason' => [$requisition->isEditable() ? 'nullable' : 'required', 'string', 'max:1000'],
        ], self::adjustmentMessages('adjustments.*') + [
            'adjustments.required' => 'No Adj. Qty was changed.',
            'adjustment_reason.required' => 'Give a reason for the change.',
        ]);

        $count = DB::transaction(function () use ($requisition, $user, $data) {
            $locked = $this->lockRequisition($requisition);
            abort_unless($this->workflow->mayAdjust($locked, $user), 422,
                'This requisition has already moved on. Reload the page to see where it is now.');

            return $this->workflow->adjustQuantities($locked, $data['adjustments'], $data['adjustment_reason'] ?? null);
        });

        return back()->with('success', $count === 0
            ? 'No Adj. Qty was changed.'
            : $count.' Adj. Qty figure'.($count === 1 ? '' : 's').' saved on '.$requisition->requisition_no.'. The amounts follow.');
    }

    /**
     * This one requisition as a printable document.
     *
     * Read-only, and built from the same service and the same table partial as
     * the monthly report, so a requisition printed on its own carries exactly
     * the figures it will carry in the month it belongs to.
     */
    public function pdf(Request $request, PurchaseRequisition $requisition, MonthlyRequisitionReportService $report)
    {
        $this->authorizeVisible($requisition);

        $data = $this->documentData($requisition, $report);
        $grouped = ! $requisition->isDepartmentLevel();

        // The Final Requisition is grouped by category; "By Category" adds one
        // page per category after it, as the Monthly Report's download does.
        $pages = [['title' => $data['title'], 'rows' => $data['rows'], 'withCategory' => $grouped]];

        if ($grouped && $request->query('view') === 'category') {
            foreach (\App\Support\CategoryGroups::ofRows($data['rows']) as $category => $rows) {
                $pages[] = ['title' => $data['title'].' — '.$category, 'rows' => $rows->values(), 'withCategory' => false];
            }
        }

        // Landscape A4: the sheet is 21 columns wide and will not fit portrait.
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('store.stock.requisitions.document-pdf', $data + ['pages' => $pages, 'withCategory' => $grouped])
            ->setPaper('a4', 'landscape');

        // Inline: the PDF buttons open it in a new tab and the Print button
        // prints it from a hidden frame.
        return $pdf->stream($this->documentFilename($requisition).'.pdf');
    }

    /** The same document as a workbook; By Category adds a sheet per category. */
    public function excel(Request $request, PurchaseRequisition $requisition, MonthlyRequisitionReportService $report)
    {
        $this->authorizeVisible($requisition);

        $data = $this->documentData($requisition, $report);
        $grouped = ! $requisition->isDepartmentLevel();
        $suffix = '';

        if ($grouped && $request->query('view') === 'category') {
            $export = new \App\Exports\RequisitionCategoryExport($requisition, $data['rows'], $data['title'], $data['signatures'], $data['departmentHeadName']);
            $suffix = '-by-category';
        } else {
            $export = new RequisitionDocumentExport($requisition, $data['rows'], $data['title'], $data['signatures'], $data['departmentHeadName'], $grouped);
        }

        return Excel::download($export, $this->documentFilename($requisition).$suffix.'.xlsx');
    }

    /**
     * Only a Draft can be reopened. Once submitted the figures on it have been
     * read by someone else, so a change is a correction — that is stage 2 and
     * is permission-gated.
     */
    /**
     * May this user open the edit form on this requisition?
     *
     * Two separate doors, and a user needs only one of them:
     *
     *   1. It is still a DRAFT — isEditable(), unchanged, the requester's own
     *      window.
     *   2. The Store is correcting a department's sheet on the way through —
     *      open across Submitted and Store Reviewed only, and only for someone
     *      who holds the correction permission every other General Stock screen
     *      uses. This is what lets Store fix a quantity before printing it
     *      rather than sending the sheet back.
     *
     * Refusals name which rule stopped them, because "no longer be edited" on
     * an approved requisition and "not your requisition to correct" are
     * different problems with different next steps.
     */
    /**
     * Whether this user is the Store correcting a department's sheet that has reached
     * it and is not yet merged: the same rule authorizeEditable() applies to the Edit
     * form, asked for the Add Items card as well.
     */
    private function storeMayCorrect(PurchaseRequisition $requisition, ?\App\Models\User $user): bool
    {
        return $user !== null
            && PurchaseRequisition::seesEveryRequisition($user)
            && $requisition->isOpenToStoreCorrection()
            && $user->canAny($this->correctionPermissions(self::PERMISSION_EDIT));
    }

    private function authorizeEditable(PurchaseRequisition $requisition): void
    {
        // A stage-engine sheet is edited by its raiser alone (draft, or sent
        // back to them); approvers change quantities at their own stage.
        if ($requisition->usesStageEngine() && $requisition->isEditable()) {
            abort_unless($requisition->isRaisedBy(auth()->user()), 403,
                'Only the person who raised this requisition can edit it.');

            return;
        }

        if ($requisition->isEditable()) {
            return;
        }

        $user = auth()->user();

        $storeMayCorrect = $user
            && PurchaseRequisition::seesEveryRequisition($user)
            && $requisition->isOpenToStoreCorrection()
            && $user->canAny($this->correctionPermissions(self::PERMISSION_EDIT));

        abort_unless($storeMayCorrect, 403, $requisition->isOpenToStoreCorrection()
            ? 'Correcting a submitted requisition is done by the Store team. Ask them to amend it.'
            : 'This requisition has been approved and can no longer be edited.');
    }

    public function edit(PurchaseRequisition $requisition)
    {
        $this->authorizeVisible($requisition);
        $this->authorizeEditable($requisition);

        $requisition->load('items.stockItem', 'createdBy.requisitionSection');

        return view('store.stock.requisitions.create', $this->formData(DepartmentRequisitionDefaults::for(auth()->user(), $requisition), $requisition) + [
            'requisitionType' => $requisition->requisition_type,
            'mode' => $requisition->mode,
            'requisition' => $requisition,
            'nextNo' => $requisition->requisition_no,
        ]);
    }

    public function update(Request $request, PurchaseRequisition $requisition)
    {
        $this->authorizeVisible($requisition);
        $this->authorizeEditable($requisition);

        $defaults = DepartmentRequisitionDefaults::for($request->user(), $requisition);
        $data = $this->applyDefaults($this->validated($request, $requisition), $defaults);

        // A Store correction, as opposed to the requester finishing their own
        // draft. Decided BEFORE the update, because the status it turns on is
        // the one this save is about to overwrite.
        $isStoreCorrection = ! $requisition->isEditable();

        // Its raiser may have been put in the right department since it was saved.
        if (! $isStoreCorrection && $defaults->isDepartment()) {
            $requisition->department_role = $defaults->department;
        }

        // Where a (re)submission goes. A returned sheet goes back to the head
        // who returned it while that step still applies; a draft, or a sheet
        // whose head has since changed, goes to the first step that does. A
        // Store correction, or a save as draft, has no step to set.
        $review = (! $isStoreCorrection && $data['action'] === 'submit')
            ? RequisitionReviewChain::onResubmit($requisition)
            : ['department_review_status' => null, 'review_level' => null];

        DB::transaction(function () use ($data, $requisition, $isStoreCorrection, $review) {
            // Re-checked under the lock: a second click of Submit finds the
            // sheet already submitted and is refused instead of saving twice.
            $locked = $this->lockRequisition($requisition);
            abort_unless($isStoreCorrection ? $locked->isOpenToStoreCorrection() : $locked->isEditable(), 422,
                'This requisition has already moved on. Reload the page to see where it is now.');

            $fromStatus = $requisition->status;
            // A Final draft goes to whoever submits it: Box 1 "Prepared by" is the Store
            // user who checks and submits it, not whoever first merged it. Decided here,
            // while the sheet is still a draft (the update below changes its status).
            $takeOver = ! $isStoreCorrection && $data['action'] === 'submit'
                && $this->preparerOf($requisition, auth()->user())?->id !== (int) $requisition->created_by;
            // Sent back by a head (old or new flow) or by any later stage.
            $wasReturned = $requisition->rejectedByDepartmentHead() || $requisition->returnedToRaiser();
            $linesBefore = $isStoreCorrection
                ? $this->history->snapshotLines($requisition->items()->get())
                : [];

            $requisition->update([
                'requisition_no' => ($data['requisition_no'] ?? null) ?: $requisition->requisition_no,
                'requisition_date' => $data['requisition_date'],
                'mode' => $data['mode'],
                'unit_name' => $data['unit_name'] ?? $requisition->unit_name,
                'indent_section_id' => $data['indent_section_id'] ?? null,
                'indent_person_id' => $data['indent_person_id'] ?? null,
                'contact' => $data['contact'] ?? null,

                // A Store correction KEEPS the stage the requisition is at.
                // Without this a sheet the Store had already marked Received
                // would be knocked back to Submitted by the act of fixing a
                // quantity on it — or, on Save Draft, all the way back to
                // Draft and out of the review queue altogether.
                'status' => $isStoreCorrection
                    ? $requisition->status
                    : ($data['action'] === 'submit'
                        ? PurchaseRequisition::STATUS_SUBMITTED
                        : PurchaseRequisition::STATUS_DRAFT),
                'submitted_at' => $isStoreCorrection
                    ? $requisition->submitted_at
                    : ($data['action'] === 'submit' ? now() : null),

                // The requester submitting (or resubmitting a returned sheet)
                // starts the head's step afresh, at the level the chain picks;
                // a draft has no step yet; a Store correction leaves the
                // decision, its level and its stamps exactly as they are.
                'department_review_status' => $isStoreCorrection
                    ? $requisition->department_review_status
                    : $review['department_review_status'],
                'review_level' => $isStoreCorrection
                    ? $requisition->review_level
                    : $review['review_level'],
            ] + ($isStoreCorrection ? [] : PurchaseRequisition::clearedHeadStamps()) + [

                // Who corrected it and when. checked_by / checked_at already
                // existed on this table, already print as "Checked By" in the
                // document's signature block, and were written by nothing —
                // which is exactly this. created_by is untouched, so the sheet
                // still belongs to the department that raised it.
                'checked_by' => $isStoreCorrection ? auth()->id() : $requisition->checked_by,
                'checked_at' => $isStoreCorrection ? now() : $requisition->checked_at,

                'remarks' => $data['remarks'] ?? null,
            ]);

            // Lines are updated in place — see syncItems() — so a line keeps its
            // id across edits for the quantity log and merge links to hang on.
            $this->syncItems($requisition, $data['items'], Carbon::parse($data['requisition_date']));

            if ($isStoreCorrection) {
                $this->history->record($requisition, PurchaseRequisitionAction::CORRECTED, [
                    'stage' => PurchaseRequisitionAction::STAGE_STORE,
                    'from' => $fromStatus,
                    'meta' => ['lines' => $this->history->diffLines(
                        $linesBefore,
                        $this->history->snapshotLines($requisition->items()->get())
                    )],
                ]);
            } elseif ($data['action'] === 'submit') {
                // A draft, or a stage-engine sheet sent back to its raiser,
                // starts (again) on the stage engine — a new cycle. An old-flow
                // sheet returned by its head finishes on the old flow.
                if ($fromStatus === PurchaseRequisition::STATUS_DRAFT || $requisition->usesStageEngine()) {
                    if ($takeOver) {
                        $requisition->forceFill(['created_by' => auth()->id()])->save();
                        $requisition->unsetRelation('createdBy');
                    }
                    $this->workflow->start($requisition, (int) request()->input('send_to') ?: null);
                }

                // Every (re)submit refreshes the header snapshot; a Store
                // correction (the branch above) never does.
                $this->header->snapshot($requisition);

                $this->history->record($requisition, $wasReturned
                    ? PurchaseRequisitionAction::RESUBMITTED
                    : PurchaseRequisitionAction::SUBMITTED, [
                        'stage' => PurchaseRequisitionAction::STAGE_RAISER,
                        'from' => $fromStatus,
                    ]);
            }
        });

        return redirect()
            ->route('store.stock.requisitions.show', $requisition)
            ->with('success', $isStoreCorrection
                // Says what actually happened: the sheet stayed where it was in
                // the flow and is still the department's, which is the part a
                // Store user needs to be sure of after correcting someone
                // else's request.
                ? 'Requisition '.$requisition->requisition_no.' corrected by Store. It stays at "'
                    .$requisition->fresh()->progressLabel().'".'
                : $this->savedMessage($requisition->fresh()));
    }

    /**
     * A draft: its raiser or Admin. Anything submitted: Admin only, with a
     * reason. See PurchaseRequisition::canBeDeletedBy(). The history row is
     * written first and survives the sheet (its foreign key nulls out).
     */
    public function destroy(Request $request, PurchaseRequisition $requisition)
    {
        $this->authorizeVisible($requisition);

        // Refused with a message on the page: the 403 page would hide why.
        if (! $requisition->canBeDeletedBy(auth()->user())) {
            return back()->with('error', $requisition->status === PurchaseRequisition::STATUS_DRAFT
                ? 'Only the person who raised this draft, or Admin, can delete it.'
                : 'Only Admin can delete a submitted requisition. Cancel it instead, so it stays on record.');
        }

        $data = $request->validate([
            'comment' => [$requisition->deleteNeedsReason() ? 'required' : 'nullable', 'string', 'max:1000'],
        ], [
            'comment.required' => 'Give a reason for deleting a submitted requisition.',
        ]);

        $no = $requisition->requisition_no;

        DB::transaction(function () use ($requisition, $data) {
            $locked = $this->lockRequisition($requisition);

            $this->history->record($locked, PurchaseRequisitionAction::DELETED, [
                'stage' => auth()->user()->hasRole('admin')
                    ? PurchaseRequisitionAction::STAGE_ADMIN
                    : PurchaseRequisitionAction::STAGE_RAISER,
                'from' => $locked->status,
                'to' => null,
                'comment' => $data['comment'] ?? null,
                'meta' => ['lines' => array_values($this->history->snapshotLines($locked->items()->get()))],
            ]);

            $this->releaseMerged($locked, 'Final requisition '.$locked->requisition_no.' was deleted.');

            $locked->delete();
        });

        return redirect()
            ->route('store.stock.requisitions.index')
            ->with('success', 'Requisition '.$no.' deleted.');
    }

    /**
     * Live auto-fill for one item, called as soon as it is chosen on the form.
     *
     * Read-only. Everything here comes from PurchaseRequisitionService, which in
     * turn reads the Stock Report's own service, so the figures always agree
     * with what the Stock Report would print.
     */
    public function itemSnapshot(Request $request, StockItem $stockItem): JsonResponse
    {
        $on = $request->filled('on')
            ? Carbon::parse($request->query('on'))
            : LocalTime::now();

        return response()->json($this->snapshotPayload(
            $stockItem,
            $this->requisitions->snapshot($stockItem->id, $on),
            $request->user()
        ));
    }

    /**
     * The same figures for many items in one request, for a form opened with a
     * long requisition (a Final one has over a hundred lines). One pass of the
     * stock report covers every item, where a request per line ran it per item.
     * Same payload, same rule about what a department user may see, keyed by
     * item id.
     */
    public function itemSnapshots(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['integer'],
            'on' => ['nullable', 'date'],
        ]);

        $on = ! empty($data['on']) ? Carbon::parse($data['on']) : LocalTime::now();
        $items = StockItem::whereIn('id', $data['ids'])->get()->keyBy('id');
        $snapshots = $this->requisitions->snapshots($items->keys()->all(), $on);

        return response()->json($items->map(fn (StockItem $item) => $this->snapshotPayload($item, $snapshots[$item->id] ?? [], $request->user()))->all());
    }

    /**
     * One item's snapshot as the requisition form reads it.
     *
     * array_merge, not "+": the union operator keeps the LEFT side's value for a
     * duplicate key, which would send the raw timestamp instead of the display
     * date the form puts straight into a read-only box.
     *
     * A department user gets the item master's descriptive fields (SKU, Uom,
     * Specification, Category) and none of the Store's figures. Hiding the chips
     * on their form is not enough when the numbers still travel in the response,
     * so they are stripped here. The server re-reads the full snapshot when the
     * line is saved, so the frozen figures the Store later sees are unaffected.
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function snapshotPayload(StockItem $stockItem, array $snapshot, ?User $user): array
    {
        $payload = array_merge($snapshot, [
            'sku' => $stockItem->sku,
            'uom' => $stockItem->uom,
            // The item master's merged Brand/Specification field. The line's
            // own Specification stays editable: this only pre-fills it.
            'specification' => $stockItem->brand,
            'item_category_id' => $stockItem->item_category_id,
            'last_purchase_date' => ($snapshot['last_purchase_date'] ?? null)
                ? Carbon::parse($snapshot['last_purchase_date'])->dmy()
                : null,
        ]);

        if (! ($user && PurchaseRequisition::seesEveryRequisition($user))) {
            $payload = array_intersect_key($payload, array_flip(['sku', 'uom', 'specification', 'item_category_id']));
        }

        return $payload;
    }

    /** The next Requisition No for a section, so the form can update it live. */
    public function nextNumber(Request $request): JsonResponse
    {
        // A department user's number is fixed to their own section; the
        // Store's follows whichever section it picked on the form.
        $section = $this->defaultsFor($request)->numberSection()
            ?? ($request->filled('section')
                ? IndentSection::find($request->query('section'))?->name
                : null);

        $on = $request->filled('on') ? Carbon::parse($request->query('on')) : LocalTime::now();

        return response()->json(['requisition_no' => $this->numbers->preview($section, $on)]);
    }

    /*
    |--------------------------------------------------------------------------
    | Internals
    |--------------------------------------------------------------------------
    */

    /**
     * Shared payload for the single-requisition PDF and Excel, so the two can
     * never drift apart.
     *
     * @return array<string, mixed>
     */
    private function documentData(PurchaseRequisition $requisition, MonthlyRequisitionReportService $report): array
    {
        $requisition->load([
            'items.stockItem', 'items.itemCategory',
            'indentSection', 'indentPerson', 'createdBy',
            'departmentCheckedBy', 'sectionCheckedBy', 'storeAckBy', 'accountsAckBy', 'checkedBy', 'approvedBy',
        ]);

        $rows = $report->requisitionRows($requisition);

        // Stock in Hand and Safety Stock are the Store's figures. For anyone
        // else they are blanked, not dropped, so the printed sheet keeps its
        // exact 21-column layout.
        // The same goes for what is worked out from them: To Be Procured and
        // Amount become the requested quantity and its amount, so the stock
        // cannot be read back from the total.
        $user = auth()->user();
        if (! $requisition->showsStockTo($user)) {
            $service = $this->requisitions;
            $rows = $rows->map(function ($row) use ($service) {
                $procure = $service->toBeProcured((float) $row['qty_requested'], null, null);

                return array_merge($row, [
                    // "To Be Procured for 2 / 3 months" is the Store's planning view.
                    'hide_planning' => true,
                    'stock_in_hand' => null,
                    'safety_stock' => null,
                    'to_be_procured' => $procure,
                    'amount' => $procure * (float) ($row['rate_appx'] ?? 0),
                ]);
            });
        }

        return [
            'requisition' => $requisition,
            'rows' => $rows,
            'title' => 'Purchase Requisition',
            // The signature footer, from Admin > Settings — the same boxes the
            // screen shows, so PDF, Excel and screen cannot disagree.
            'signatures' => $this->signatures->forRequisition($requisition),
            // "Name of User" on a department sheet is its head, not a pick
            // from the indent-person list. A value fallback only — the
            // layout is untouched.
            'departmentHeadName' => $requisition->isDepartmentLevel()
                ? RequisitionDepartmentHead::headOf($requisition->department_role)?->name
                : null,
        ];
    }

    /** A Requisition No carries slashes, so it cannot go into a filename as typed. */
    private function documentFilename(PurchaseRequisition $requisition): string
    {
        return 'Purchase-Requisition-'.Str::slug($requisition->requisition_no ?: (string) $requisition->id);
    }

    /** @return array<string, mixed> */
    /**
     * The form's defaults for the signed-in user: their own department's sheet.
     */
    private function defaultsFor(Request $request, ?PurchaseRequisition $existing = null): DepartmentRequisitionDefaults
    {
        return DepartmentRequisitionDefaults::for(
            $request->user(),
            $existing
        );
    }

    /**
     * Monthly or individual. Only a department's sheet can be individual; the
     * Final Requisition, made by merging, has no type.
     */
    private function typeFor(DepartmentRequisitionDefaults $defaults, ?string $asked): string
    {
        return $defaults->level === PurchaseRequisition::LEVEL_DEPARTMENT && $asked === PurchaseRequisition::TYPE_INDIVIDUAL
            ? PurchaseRequisition::TYPE_INDIVIDUAL
            : PurchaseRequisition::TYPE_MONTHLY;
    }

    /**
     * Who prepares a sheet when it is submitted. A department sheet is its raiser's.
     * A Final draft belongs to the Store user who submits it, so a colleague who
     * merged it earlier (the Store Head, say) is not made to approve their own
     * sheet just because the draft carries their name.
     */
    private function preparerOf(?PurchaseRequisition $requisition, ?\App\Models\User $user): ?\App\Models\User
    {
        if ($requisition && $requisition->level === PurchaseRequisition::LEVEL_FINAL
            && $requisition->status === PurchaseRequisition::STATUS_DRAFT
            && $user && PurchaseRequisition::seesEveryRequisition($user)) {
            return $user;
        }

        return $requisition?->createdBy ?? $user;
    }

    private function formData(DepartmentRequisitionDefaults $defaults, ?PurchaseRequisition $requisition = null, ?string $type = null): array
    {
        $user = auth()->user();
        $type = $requisition?->requisition_type ?? $type ?? PurchaseRequisition::TYPE_MONTHLY;
        $chain = PurchaseRequisition::signatureLevelFor($defaults->level, $type);

        // Anything that would stop this sheet being submitted — an approver
        // Admin has not set, or the raiser holding a stage — said BEFORE the
        // form is filled. Not for an old-flow sheet being corrected: the
        // stage engine does not apply to it.
        $onEngine = ! $requisition || $requisition->status === PurchaseRequisition::STATUS_DRAFT || $requisition->usesStageEngine();
        $workflowProblems = $onEngine
            ? $this->workflow->problems($chain, $this->preparerOf($requisition, $user), $defaults->section, $defaults->department)
            : [];

        // Who the sheet goes to when it is submitted, said in the Submit popup:
        // the head who checks it, or — when it goes straight to the Store —
        // the Store users to choose from.
        $submitRoute = null;

        if ($onEngine && ! $workflowProblems) {
            $raiser = $this->preparerOf($requisition, $user);
            $plan = collect($this->workflow->plan($chain, $raiser, $defaults->section, $defaults->department));
            // The first step that really waits on someone else: not skipped,
            // not one the raiser already clears as head of their own sheet.
            $first = $plan->first(fn ($st) => ! $st['skipped'] && ! $st['self_approved']
                && ! ($st['user'] && $st['user']->id === $raiser->id));
            $toStore = $first && $defaults->level === PurchaseRequisition::LEVEL_DEPARTMENT
                && ($first['sequence'] === $plan->last()['sequence'] || $first['stamp_source'] === \App\Models\RequisitionSignatureBlock::STAMP_STORE_HEAD);

            if ($toStore) {
                $options = $this->workflow->sendToOptions($raiser);
                $submitRoute = $options->isNotEmpty()
                    ? ['label' => $first['label'], 'store' => true, 'options' => $options->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all()]
                    : null;
            } elseif ($first && $first['user']) {
                // One person checks it: shown as a pre-filled choice.
                $submitRoute = ['label' => $first['label'], 'store' => false, 'options' => [['id' => $first['user']->id, 'name' => $first['user']->name]]];
            }
        }

        $items = $this->requisitions->selectableItems();

        return [
            'submitRoute' => $submitRoute,
            'items' => $items,
            // Every selectable item once, as [id, label, uom, brand, category id]: the form
            // puts an item into a line's select when the line is first used, instead of
            // repeating the whole list in every line.
            'itemList' => $items->map(fn ($it) => [
                $it->id,
                ($it->sku ? $it->sku.' — ' : '').$it->name.($it->brand ? ' ('.$it->brand.')' : ''),
                $it->uom,
                $it->brand,
                $it->item_category_id,
            ])->values()->all(),
            'categories' => ItemCategory::selectable()->get(['id', 'name']),
            'sections' => IndentSection::selectable()->get(['id', 'name']),
            'persons' => IndentPerson::selectable()->get(['id', 'name']),
            'typeLabels' => PurchaseRequisitionItem::typeLabels(),
            'modeLabels' => PurchaseRequisition::modeLabels(),
            'unitName' => config('stock.company_name'),
            'defaults' => $defaults,
            'workflowProblems' => $workflowProblems,
            // Stock, last purchase, rate and amount are the Store's own
            // knowledge. Decided by WHO is looking, not by the sheet's level:
            // a Store user correcting a department's sheet still sees them.
            'hideFigures' => ! ($user && PurchaseRequisition::seesEveryRequisition($user)),
        ];
    }

    /**
     * Overwrite, on a department-level sheet, every field the form has fixed
     * — whatever was posted. The screen locks these boxes, but a locked box
     * is a courtesy; this is the rule.
     *
     *   Section       the user's requisition section, when one is set
     *   Contact       the department head's email, when a head is configured
     *   User Dept.    the section (or department) on every line
     *   Rate Appx.    dropped for anyone outside the Store, so the line takes
     *                 the last purchase rate the way a blank rate always has
     *
     * A final-level sheet passes through untouched.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function applyDefaults(array $data, DepartmentRequisitionDefaults $defaults): array
    {
        if (! $defaults->isDepartment()) {
            return $data;
        }

        if ($defaults->fixesSection()) {
            $data['indent_section_id'] = $defaults->section->id;
        }

        if ($defaults->fixesHead()) {
            $data['contact'] = $defaults->contact();
            // Requested By is the head, shown by name; the master list of
            // indent persons is not written to for it.
            $data['indent_person_id'] = null;
        }

        $user = auth()->user();
        $storeSide = $user && PurchaseRequisition::seesEveryRequisition($user);
        $userDept = $defaults->userDept();

        foreach ($data['items'] as $i => $line) {
            if ($userDept !== null) {
                $data['items'][$i]['user_dept'] = $userDept;
            }
            if (! $storeSide) {
                $data['items'][$i]['rate_appx'] = null;
            }
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?PurchaseRequisition $existing = null): array
    {
        $unique = 'unique:purchase_requisitions,requisition_no'.($existing ? ','.$existing->id : '');

        $this->readCompactLines($request);
        $this->dropBlankLines($request);

        $data = $request->validate([
            'action' => ['required', 'in:draft,submit'],
            'mode' => ['required', 'in:'.PurchaseRequisition::MODE_SINGLE.','.PurchaseRequisition::MODE_MULTI],
            'requisition_type' => ['nullable', 'in:'.PurchaseRequisition::TYPE_MONTHLY.','.PurchaseRequisition::TYPE_INDIVIDUAL],
            'requisition_no' => ['nullable', 'string', 'max:100', $unique],
            'requisition_date' => ['required', 'date'],
            'unit_name' => ['nullable', 'string', 'max:255'],
            'indent_section_id' => ['nullable', 'integer', 'exists:indent_sections,id'],
            'indent_person_id' => ['nullable', 'integer', 'exists:indent_persons,id'],
            'contact' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:2000'],

            'items' => ['required', 'array', 'min:1'],

            // Every line is an Item Master item. A typed, free-text item is no
            // longer accepted (custom_item_name is deliberately not validated,
            // so it never reaches the save); sheets saved earlier keep theirs.
            // A saved line's own id, posted back on edit. Only matched against
            // THIS sheet's lines in syncItems(), so a foreign id does nothing.
            'items.*.id' => ['nullable', 'integer'],
            'items.*.stock_item_id' => ['required', 'integer', 'exists:stock_items,id'],
            'items.*.specification' => ['nullable', 'string', 'max:255'],
            'items.*.type' => ['nullable', 'in:'.PurchaseRequisitionItem::TYPE_REPLACE.','.PurchaseRequisitionItem::TYPE_NEW],
            'items.*.user_dept' => ['nullable', 'string', 'max:255'],
            'items.*.qty_requested' => ['required', 'numeric', 'min:0.0001'],
            'items.*.rate_appx' => ['nullable', 'numeric', 'min:0'],
            'items.*.remarks' => ['nullable', 'string', 'max:1000'],
        ], [
            'items.required' => 'Add at least one item to the requisition.',
            'items.min' => 'Add at least one item to the requisition.',
            'requisition_no.unique' => 'That Requisition No is already used by another requisition.',
            'items.*.stock_item_id.required' => 'Select the :attribute from the Item Master.',
            'items.*.qty_requested.min' => 'The :attribute must be more than 0.',
        ], $this->lineAttributes($request));

        // Single mode is one line by definition. Enforced server-side so a
        // replayed or hand-built request cannot slip extra lines past the
        // toggle and produce a "single" requisition with five items on it.
        if ($data['mode'] === PurchaseRequisition::MODE_SINGLE) {
            $data['items'] = array_slice(array_values($data['items']), 0, 1);
        }

        $this->guardMonthlyWindow($data, $existing);

        return $data;
    }

    /**
     * A department's MONTHLY sheet may be submitted only inside the Monthly
     * Requisition Window (20th to month end by default; Admin/Store set it).
     * Checked on Submit only — a draft can be saved any day — against the day
     * of submitting, and for everyone alike. An Individual sheet and the
     * Store's own Final Requisition are never held back.
     */
    private function guardMonthlyWindow(array $data, ?PurchaseRequisition $existing): void
    {
        if (($data['action'] ?? null) !== 'submit') {
            return;
        }

        $defaults = $this->defaultsFor(request());
        $level = $existing?->level ?? $defaults->level;
        $type = $existing?->requisition_type ?? $this->typeFor($defaults, $data['requisition_type'] ?? null);

        if ($level !== PurchaseRequisition::LEVEL_DEPARTMENT || $type === PurchaseRequisition::TYPE_INDIVIDUAL) {
            return;
        }

        // The sheet's own date counts for a draft of the month before (grace days).
        $sheetDate = ! empty($data['requisition_date']) ? Carbon::parse($data['requisition_date']) : null;

        if (! \App\Support\MonthlyRequisitionWindow::isOpenFor($sheetDate)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'requisition_type' => \App\Support\MonthlyRequisitionWindow::message(),
            ]);
        }
    }

    /**
     * Silently drop a line with nothing on it — no item, no typed name, no qty,
     * no remarks — before validating, on Submit and Save as Draft alike. The
     * page does the same, so "line 2" reads the same on both. A partly filled
     * line is kept and validated as ever; if every line was blank, nothing is
     * left and 'items' fails with "Add at least one item".
     */
    /**
     * The entry form posts its lines as ONE JSON field (items_json), not as
     * items[n][field] inputs: a Final Requisition has over a hundred lines, and
     * PHP drops every posted variable past max_input_vars (1000 by default) —
     * the last lines and the Submit button's own value among them. The form
     * script packs the lines on submit; this unpacks them. A plain items[]
     * post (a script, an old page) still works.
     */
    private function readCompactLines(Request $request): void
    {
        $json = $request->input('items_json');

        if (! is_string($json) || $json === '') {
            return;
        }

        $items = json_decode($json, true);

        if (is_array($items)) {
            $request->merge(['items' => array_values($items)]);
        }
    }

    /** Unpack one JSON field into an array input, for the same max_input_vars reason. */
    private function readJsonField(Request $request, string $field, string $into): void
    {
        $value = is_string($request->input($field)) ? json_decode($request->input($field), true) : null;

        if (is_array($value)) {
            $request->merge([$into => $value]);
        }
    }

    private function dropBlankLines(Request $request): void
    {
        $items = $request->input('items');

        if (! is_array($items)) {
            return;
        }

        $blank = fn ($v) => trim((string) $v) === '';

        $kept = array_values(array_filter($items, fn ($line) => ! is_array($line) || ! (
            $blank($line['stock_item_id'] ?? null)
            && $blank($line['custom_item_name'] ?? null)
            && $blank($line['qty_requested'] ?? null)
            && $blank($line['remarks'] ?? null)
        )));

        $request->merge(['items' => $kept]);
    }

    /**
     * Validation attribute names that point at a line number, so an error reads
     * "The item on line 3 field is required" rather than naming items.2.
     *
     * @return array<string, string>
     */
    private function lineAttributes(Request $request): array
    {
        $attributes = [
            'indent_section_id' => 'section',
            'indent_person_id' => 'requested by',
            'requisition_no' => 'requisition no',
        ];

        foreach (array_keys((array) $request->input('items', [])) as $index) {
            $line = ((int) $index) + 1;
            $attributes['items.'.$index.'.stock_item_id'] = 'item on line '.$line;
            $attributes['items.'.$index.'.custom_item_name'] = 'item name on line '.$line;
            $attributes['items.'.$index.'.qty_requested'] = 'qty requested on line '.$line;
            $attributes['items.'.$index.'.rate_appx'] = 'rate on line '.$line;
        }

        return $attributes;
    }

    /**
     * Write the item lines, freezing the derived figures onto each one.
     *
     * The snapshot is taken HERE rather than trusted from the form: the browser
     * showed those numbers to help the requester decide, but what gets stored
     * has to be what the server can vouch for on the requisition date.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @param  array<string, array{adjustment?: mixed}>  $adjustments  the merge review's Adj. Qty figures, by lineKey()
     */
    private function syncItems(PurchaseRequisition $requisition, array $lines, Carbon $on, bool $onlyAdd = false, array $adjustments = []): void
    {
        // The form may carry a line per department; the DOCUMENT carries a line
        // per item, the way the company's requisition workbook has always been
        // written. Merging here means every figure below is read once for one
        // item, and the same stock can no longer be promised to two
        // departments. The departments themselves survive, gathered into the
        // merged line's User Dept./ Section cell.
        $lines = $this->requisitions->mergeLines(array_values($lines));

        // Custom lines carry no id, so they are filtered out here rather than
        // being looked up as item 0. They get the empty snapshot below, which
        // is the honest answer: there is no master record to read stock,
        // safety or last purchase from.
        $itemIds = array_values(array_filter(array_map(
            fn ($line) => $this->requisitions->lineItemId($line),
            $lines
        )));

        $snapshots = $this->requisitions->snapshots($itemIds, $on);
        $stockItems = StockItem::whereIn('id', $itemIds)->get()->keyBy('id');

        // IN PLACE, not delete-and-recreate. A saved line is updated when the
        // form posts it back with its id AND it still names the same item; a
        // line whose item was changed is a different line, so it is replaced.
        // A posted line with no usable id reuses an unclaimed saved line of
        // the same item. Everything left over is inserted; saved lines nobody
        // claimed are deleted. Every figure is recalculated exactly as before.
        $existing = $requisition->exists ? $requisition->items()->get()->keyBy('id') : collect();
        // Adding to a saved sheet (the head's Add Items): the saved lines are not
        // touched and the new ones follow them.
        $offset = $onlyAdd ? (int) $existing->max('sort_order') + 1 : 0;
        if ($onlyAdd) {
            $existing = collect();
        }
        $itemKey = fn ($stockItemId, $customName) => $stockItemId
            ? 'id:'.(int) $stockItemId
            : 'custom:'.mb_strtolower(trim((string) $customName));
        $claimed = [];

        foreach ($lines as $index => $line) {
            $itemId = $this->requisitions->lineItemId($line);
            $stockItem = $itemId ? $stockItems->get($itemId) : null;
            $snapshot = $itemId ? ($snapshots[$itemId] ?? []) : [];

            $qty = (float) $line['qty_requested'];
            // An Individual requisition is a one-off need: Safety Stock is shown
            // for reference but is not added to what is bought.
            $toBeProcured = $this->requisitions->toBeProcured(
                $qty,
                $snapshot['stock_in_hand'] ?? null,
                $requisition->isIndividual() ? null : ($snapshot['safety_stock'] ?? null)
            );

            // Rate defaults to the last purchase rate but is editable, so an
            // expected price rise can be planned for.
            $typed = $line['rate_appx'] ?? null;
            $rate = ($typed !== null && $typed !== '')
                ? (float) $typed
                : ($snapshot['last_purchase_rate'] ?? null);

            $attributes = [
                'stock_item_id' => $itemId,
                // Only set when there is no master item; the two are never both
                // filled, so a line always has exactly one name.
                'custom_item_name' => $itemId ? null : ($line['custom_item_name'] ?? null),
                'item_category_id' => $stockItem?->item_category_id,
                'sort_order' => $offset + $index,
                'uom_snapshot' => $stockItem?->uom,
                'specification' => $line['specification'] ?? $stockItem?->brand,
                'type' => $line['type'] ?? null,
                'user_dept' => $line['user_dept'] ?? null,
                'qty_requested' => $qty,
                'stock_in_hand_snapshot' => $snapshot['stock_in_hand'] ?? null,
                'safety_stock_snapshot' => $snapshot['safety_stock'] ?? null,
                'consumption_last_month_snapshot' => $snapshot['consumption_last_month'] ?? null,
                'last_purchase_qty_snapshot' => $snapshot['last_purchase_qty'] ?? null,
                'last_purchase_rate_snapshot' => $snapshot['last_purchase_rate'] ?? null,
                'last_purchase_date_snapshot' => $snapshot['last_purchase_date'] ?? null,
                'to_be_procured_qty' => $toBeProcured,
                'rate_appx' => $rate,
                'amount' => $rate !== null ? $toBeProcured * $rate : 0,
                'remarks' => $line['remarks'] ?? null,
            ];

            $key = $itemKey($itemId, $attributes['custom_item_name']);
            $sameItem = fn ($saved) => ! isset($claimed[$saved->id])
                && $itemKey($saved->stock_item_id, $saved->custom_item_name) === $key;

            $posted = $existing->get((int) ($line['id'] ?? 0));
            $match = ($posted && $sameItem($posted)) ? $posted : $existing->first($sameItem);

            if ($requisition->uses_adjustment) {
                $sent = $adjustments[$this->requisitions->lineKey($line)] ?? null;
                $adjustment = null;

                if (isset($sent['adjustment']) && $sent['adjustment'] !== '') {
                    $adjustment = (float) $sent['adjustment'];
                } elseif ($match && abs((float) $match->qty_requested - $qty) < 0.00005) {
                    // Saved again with the same quantity: its Adj. Qty stands.
                    // A changed quantity starts from the calculated figure.
                    $adjustment = $match->adjustment_qty === null ? null : (float) $match->adjustment_qty;
                }

                $attributes['adjustment_qty'] = $adjustment;
                if ($adjustment !== null) {
                    $attributes['to_be_procured_qty'] = $adjustment;
                    $attributes['amount'] = $rate !== null ? $adjustment * $rate : 0;
                }
            }

            if ($match) {
                $match->update($attributes);
                $claimed[$match->id] = true;
            } else {
                $requisition->items()->create($attributes);
            }
        }

        $unclaimed = $onlyAdd ? [] : $existing->keys()->reject(fn ($id) => isset($claimed[$id]))->all();

        if ($unclaimed !== []) {
            PurchaseRequisitionItem::whereIn('id', $unclaimed)->delete();
        }
    }
}
