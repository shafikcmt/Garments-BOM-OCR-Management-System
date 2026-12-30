<?php

namespace App\Services;

use App\Models\Department;
use App\Models\IndentSection;
use App\Models\PurchaseRequisition;
use App\Models\PurchaseRequisitionAction;
use App\Models\PurchaseRequisitionQtyChange;
use App\Models\PurchaseRequisitionStage;
use App\Models\RequisitionSignatureBlock;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * THE REQUISITION STAGE ENGINE.
 *
 * A separate engine from the PRA one, copying its patterns: a "current
 * stage" column on the record, a plan written per cycle, decisions recorded
 * as they are taken, and a new cycle on resubmit.
 *
 * STAGES ARE THE SIGNATURE BOXES. Admin > Requisition Signatures lists the
 * boxes per sheet level; box 1 is "Prepared" (the submit itself) and every
 * box after it is a stage somebody must approve, so the printed boxes and
 * the approvers cannot drift apart.
 *
 *   Department sheet: Prepared → Section/Department Head → Received by Store
 *                     (any Store user). It then waits to be merged.
 *   Final sheet:      Prepared (the merge) → Store Head →
 *                     Finance & Commercial → Operation Head
 *   Individual sheet: Prepared → Section/Department Head → Received by Store
 *                     → Finance & Commercial → Operation Head. A one-off: it
 *                     is not merged (requisition_type = individual).
 *
 * WHO APPROVES A STAGE is fixed at submit and saved on the plan:
 *   - Requester's Department Head: the review chain (nearest head; a head's
 *     own step is skipped). No head → the stage is skipped.
 *   - Store Department Head: the Store head on Admin > Departments.
 *   - Store team: any Store user (see isStoreTeam()) — nobody by name.
 *   - A specific user: that user.
 * "Anyone with a role" and "Person who raised it" cannot approve a stage.
 *
 * WHAT A STAGE DOES besides being approved comes from the box's "filled
 * from" setting, so the sheet keeps writing the same status and stamp
 * columns as before — lists, counting and reports need no change:
 *   department_head → the head's decision columns
 *   store_head      → status Received by Store, store_ack_by / at
 *   approved        → status Approved, approved_by / at
 * When the last stage is approved, a final sheet is Approved and a
 * department sheet is Received by Store (it then waits for the merge).
 *
 * RULES: the raiser never approves their own sheet at any stage; one person
 * holding two stages clicks each one; no delegation; Admin is not an
 * approver; no stage is skipped by amount.
 *
 * OLD SHEETS (workflow_version NULL) never come through here.
 */
class RequisitionWorkflow
{
    public const VERSION = 1;

    /** What a Store-team stage reads as while it waits. */
    public const STORE_TEAM_NAME = 'Store team';

    /**
     * Whether this user acts for the Store team: a Store user, the Store
     * department head, or a Store clerk on another role holding the Store's
     * Received permission. Admin and Management are not approvers, so they
     * are left out even though they pass the permission check.
     */
    public static function isStoreTeam(?User $user): bool
    {
        return $user !== null
            && PurchaseRequisition::worksStoreDesk($user)
            && ($user->hasRole('store') || ! $user->hasAnyRole(['admin', 'management']));
    }

    public function __construct(
        private readonly RequisitionHistory $history,
        private readonly PurchaseRequisitionService $requisitions,
        private readonly RequisitionNotifier $notifier,
    ) {
    }

    /**
     * A person named on a stage must be able to open the requisition screens
     * to approve: give them store.requisition.view directly (permissions here
     * are per-user grants). Nothing is revoked from anyone.
     */
    public static function grantView(?int $userId): void
    {
        $user = $userId ? User::find($userId) : null;

        if ($user && ! $user->hasPermissionTo('store.requisition.view')) {
            $user->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('store.requisition.view', 'web'));
        }
    }

    /**
     * Why each box after "Prepared" could not be approved today, for Admin >
     * Requisition Signatures. Keyed by level, then the box's position.
     *
     * @return array<string, array<int, string>>
     */
    public static function settingsWarnings(): array
    {
        $storeHead = Department::where('key', 'store')->value('head_user_id');
        $warnings = [];

        foreach (RequisitionSignatureBlock::levelLabels() as $level => $label) {
            foreach (RequisitionSignatureBlock::query()->forLevel($level)->get()->values() as $i => $block) {
                if ($i === 0) {
                    continue;
                }

                $warning = match ($block->assignee_type) {
                    RequisitionSignatureBlock::ASSIGNEE_USER => $block->user_id ? null : 'Not set. Choose a user.',
                    RequisitionSignatureBlock::ASSIGNEE_STORE_HEAD => $storeHead ? null : 'Not set. Set the Store department head on Departments.',
                    RequisitionSignatureBlock::ASSIGNEE_DEPARTMENT_HEAD,
                    RequisitionSignatureBlock::ASSIGNEE_STORE_TEAM => null,
                    default => 'Must be a specific person to approve this stage.',
                };

                if ($warning) {
                    $warnings[$level][$i] = $warning;
                }
            }
        }

        return $warnings;
    }

    /*
    |--------------------------------------------------------------------------
    | The plan
    |--------------------------------------------------------------------------
    */

    /**
     * The stages a sheet would get, with each approver resolved. The head
     * stage comes from the review chain, so it matches the head step the
     * sheet is actually sent to.
     *
     * @return list<array{sequence: int, label: string, title: ?string, stamp_source: ?string, assignee_type: string, user: ?User, skipped: bool, problem: ?string}>
     */
    public function plan(string $level, ?User $raiser, ?IndentSection $section, ?string $department): array
    {
        $blocks = RequisitionSignatureBlock::query()->forLevel($level)->with('user')->get()->values();
        $stages = [];

        foreach ($blocks as $i => $block) {
            if ($i === 0) {
                continue; // "Prepared" — the submit itself.
            }

            $stage = [
                'sequence' => $i + 1,
                'label' => $block->label,
                'title' => $block->title,
                'stamp_source' => $block->stamp_source ?: null,
                'assignee_type' => $block->assignee_type,
                'user' => null,
                'skipped' => false,
                'self_approved' => false,
                'problem' => null,
            ];
            $name = $this->stageName($block);

            switch ($block->assignee_type) {
                case RequisitionSignatureBlock::ASSIGNEE_DEPARTMENT_HEAD:
                    $first = RequisitionReviewChain::stepsFor($raiser, $section, $department)[0] ?? null;
                    $stage['user'] = $first['head'] ?? null;
                    // No head above the raiser: the stage does not apply.
                    $stage['skipped'] = $stage['user'] === null;
                    // The raiser IS the head: their own sheet needs no one above
                    // them, so the step reads as approved by them, at submit.
                    if ($stage['skipped'] && $raiser && $this->isHead($raiser)) {
                        $stage['skipped'] = false;
                        $stage['self_approved'] = true;
                        $stage['user'] = $raiser;
                    }
                    break;

                case RequisitionSignatureBlock::ASSIGNEE_STORE_HEAD:
                    $stage['user'] = User::find(Department::where('key', 'store')->value('head_user_id'));
                    $stage['problem'] = $stage['user'] ? null
                        : $name.' approver is not set. Ask Admin to set the Store department head.';
                    // The Store Head preparing the Store's own Final Requisition: nobody
                    // sits between them and themselves, so this step reads as approved
                    // by them at submit — as a head's own sheet does — and the sheet goes on.
                    if ($level === RequisitionSignatureBlock::LEVEL_FINAL && $raiser && $stage['user']?->id === $raiser->id) {
                        $stage['self_approved'] = true;
                    }
                    break;

                case RequisitionSignatureBlock::ASSIGNEE_STORE_TEAM:
                    // Nobody by name: whoever of the Store team takes it.
                    break;

                case RequisitionSignatureBlock::ASSIGNEE_USER:
                    $stage['user'] = $block->user;
                    $stage['problem'] = $stage['user'] ? null
                        : $name.' approver is not set. Ask Admin.';
                    // The Store Head box can be set to a named person instead of "Store
                    // Department Head". When that person IS the Store department head and
                    // prepares the Store's own Final Requisition, it is the same case as
                    // above: nobody sits between them and themselves, so the step reads as
                    // approved by them at submit. Any other named person approving their
                    // own sheet is still refused.
                    // Whatever the box stamps ("Approval only" included): the Final sheet's
                    // "Checked by — Store Head" box often is approval only.
                    if ($level === RequisitionSignatureBlock::LEVEL_FINAL
                        && $raiser && $stage['user']?->id === $raiser->id
                        && PurchaseRequisition::isStoreHead($raiser)) {
                        $stage['self_approved'] = true;
                    }
                    break;

                default:
                    $stage['problem'] = $name.' approver must be a specific person, not "'
                        .(RequisitionSignatureBlock::assigneeTypeLabels()[$block->assignee_type] ?? $block->assignee_type)
                        .'". Ask Admin.';
            }

            if (! $stage['problem'] && ! $stage['skipped'] && ! $stage['self_approved'] && $raiser && $stage['user']?->id === $raiser->id) {
                $stage['problem'] = 'You are the '.$name.' approver for this sheet, and nobody may approve their own requisition. Ask another person to prepare it.';
            }

            $stages[] = $stage;
        }

        return $stages;
    }

    /**
     * The Store users a sheet can be sent to by name: active, on the Store
     * team, and neither the sender nor the raiser. Empty when there is nobody
     * to choose from, which the screens treat as "no choice to make".
     *
     * @return Collection<int, User>
     */
    public function sendToOptions(?User $sender = null, ?PurchaseRequisition $requisition = null): Collection
    {
        return $this->notifier->storeTeam()
            ->filter(fn (User $u) => (int) $u->status === 1
                && (! $sender || $u->id !== $sender->id)
                && (! $requisition || ! $requisition->isRaisedBy($u)))
            ->sortBy('name')->values();
    }

    /** The stage after this one that still waits (skipped ones passed over). */
    public function nextPending(PurchaseRequisitionStage $stage): ?PurchaseRequisitionStage
    {
        return PurchaseRequisitionStage::where('purchase_requisition_id', $stage->purchase_requisition_id)
            ->where('cycle', $stage->cycle)
            ->where('sequence', '>', $stage->sequence)
            ->where('status', PurchaseRequisitionStage::STATUS_PENDING)
            ->orderBy('sequence')
            ->first();
    }

    /**
     * Whether this stage is the Store's own step on a department's sheet: the
     * last stage of the round, whoever the box names (the Store team, the
     * Store head or a person). Read as "Received", and the one the sender may
     * point at a Store user.
     */
    public function isStoreStep(PurchaseRequisition $requisition, ?PurchaseRequisitionStage $stage): bool
    {
        if ($stage === null || ! $requisition->isDepartmentLevel()) {
            return false;
        }

        // An individual sheet goes on to Finance and Operation after the
        // Store, so its Store step is the one the Store Head box fills.
        if ($requisition->isIndividual()) {
            return $stage->stamp_source === RequisitionSignatureBlock::STAMP_STORE_HEAD;
        }

        return ! PurchaseRequisitionStage::where('purchase_requisition_id', $stage->purchase_requisition_id)
            ->where('cycle', $stage->cycle)->where('sequence', '>', $stage->sequence)->exists();
    }

    /** The Store step, still waiting: the sender may name the Store user who gets it. */
    public function isDirectable(PurchaseRequisition $requisition, ?PurchaseRequisitionStage $stage): bool
    {
        return $stage !== null
            && $stage->status === PurchaseRequisitionStage::STATUS_PENDING
            && $this->isStoreStep($requisition, $stage);
    }

    /**
     * Point the Store step at the person the sender chose. Ignored when the
     * step is not the Store's, or the person is not on the Store team — the
     * step then stays as planned. An open "Store team" step stays takeable by
     * the rest of the team, so an absent person never holds a sheet up; a
     * step planned for one person moves to the chosen one.
     */
    private function direct(PurchaseRequisition $requisition, ?PurchaseRequisitionStage $stage, ?int $sendTo, ?User $sender): void
    {
        if (! $sendTo || ! $this->isDirectable($requisition, $stage)) {
            return;
        }

        $chosen = $this->sendToOptions($sender)->firstWhere('id', $sendTo);

        if ($chosen) {
            $stage->forceFill(['assignee_user_id' => $chosen->id, 'assignee_name' => $chosen->name])->save();
        }
    }

    /** Heads a section or a department, so nobody sits above them for their own sheet. */
    private function isHead(User $user): bool
    {
        return IndentSection::query()->where('head_user_id', $user->id)->exists()
            || Department::query()->where('head_user_id', $user->id)->exists();
    }

    /**
     * Why this sheet cannot be submitted yet, in words for the screen.
     *
     * @return list<string>
     */
    public function problems(string $level, ?User $raiser, ?IndentSection $section, ?string $department): array
    {
        return collect($this->plan($level, $raiser, $section, $department))
            ->pluck('problem')->filter()->unique()->values()->all();
    }

    /**
     * Start (or restart, after a return) a sheet on the stage engine: write
     * this cycle's plan and point current_stage at the first stage waiting.
     * Refuses — having written nothing — if any stage has no approver or
     * the raiser holds a stage. Called inside the submit transaction.
     */
    public function start(PurchaseRequisition $requisition, ?int $sendTo = null): void
    {
        $raiser = $requisition->createdBy()->first();
        $section = $requisition->indentSection()->first() ?: $raiser?->requisitionSection;
        $plan = $this->plan($requisition->signatureLevel(), $raiser, $section, $requisition->department_role);

        $problems = collect($plan)->pluck('problem')->filter()->unique()->values()->all();

        if ($problems !== []) {
            throw ValidationException::withMessages(['workflow' => $problems]);
        }

        $cycle = (int) PurchaseRequisitionStage::where('purchase_requisition_id', $requisition->id)->max('cycle') + 1;

        // Box 1: prepared by the raiser, at submit.
        PurchaseRequisitionStage::create([
            'purchase_requisition_id' => $requisition->id,
            'cycle' => $cycle,
            'sequence' => 1,
            'label' => RequisitionSignatureBlock::query()->forLevel($requisition->signatureLevel())->value('label') ?: 'Prepared by',
            'assignee_type' => RequisitionSignatureBlock::ASSIGNEE_REQUESTER,
            'assignee_user_id' => $raiser?->id,
            'assignee_name' => $raiser?->name,
            'status' => PurchaseRequisitionStage::STATUS_APPROVED,
            'acted_by' => $raiser?->id,
            'acted_by_name' => $raiser?->name,
            'acted_at' => now(),
        ]);

        foreach ($plan as $stage) {
            PurchaseRequisitionStage::create([
                'purchase_requisition_id' => $requisition->id,
                'cycle' => $cycle,
                'sequence' => $stage['sequence'],
                'label' => $stage['label'],
                'title' => $stage['title'],
                'stamp_source' => $stage['stamp_source'],
                'assignee_type' => $stage['assignee_type'],
                'assignee_user_id' => $stage['user']?->id,
                'assignee_name' => $stage['assignee_type'] === RequisitionSignatureBlock::ASSIGNEE_STORE_TEAM
                    ? self::STORE_TEAM_NAME
                    : $stage['user']?->name,
                'status' => $stage['skipped'] ? PurchaseRequisitionStage::STATUS_SKIPPED
                    : ($stage['self_approved'] ? PurchaseRequisitionStage::STATUS_APPROVED : PurchaseRequisitionStage::STATUS_PENDING),
                'acted_by' => $stage['self_approved'] ? $raiser?->id : null,
                'acted_by_name' => $stage['self_approved'] ? $raiser?->name : null,
                'acted_at' => $stage['self_approved'] ? now() : null,
            ]);
        }

        $first = $this->firstPending($requisition, $cycle);
        $this->direct($requisition, $first, $sendTo, $raiser);

        $requisition->forceFill([
            'workflow_version' => self::VERSION,
            'current_stage' => $first?->sequence,
        ])->save();

        // The sheet has reached its first approval stage.
        $this->notifier->stageReached($requisition, $this->currentStage($requisition), $raiser);
    }

    /**
     * Apply the current signature boxes to sheets already on their way.
     *
     * Called when Admin saves the signature settings. A sheet's plan is
     * written at submit, so without this a box Admin removes (or adds, or
     * gives to another person) would only reach sheets raised afterwards.
     *
     * For each open stage-engine sheet of the saved levels, the stages already
     * done (before the one it waits at) stay exactly as signed. The stages
     * still to come are replaced by the boxes that now follow the last done
     * one. A sheet is left as it is when the new plan has a problem (a box
     * with no approver) or would leave it nobody to approve.
     *
     * @param  list<string>  $levels  signature levels that were saved
     * @return int how many sheets changed
     */
    public function syncOpenSheets(array $levels, ?User $actor = null): int
    {
        $changed = 0;

        PurchaseRequisition::query()
            ->whereNotNull('workflow_version')
            ->whereNotNull('current_stage')
            ->whereIn('status', [PurchaseRequisition::STATUS_SUBMITTED, PurchaseRequisition::STATUS_STORE_REVIEWED])
            ->whereNull('merged_into_id')
            ->get()
            ->filter(fn (PurchaseRequisition $r) => in_array($r->signatureLevel(), $levels, true))
            ->each(function (PurchaseRequisition $requisition) use (&$changed, $actor) {
                if ($this->syncSheet($requisition, $actor)) {
                    $changed++;
                }
            });

        return $changed;
    }

    /** One sheet of syncOpenSheets(). True when its plan changed. */
    private function syncSheet(PurchaseRequisition $requisition, ?User $actor): bool
    {
        $cycle = $this->activeCycle($requisition);
        $current = (int) $requisition->current_stage;
        $stages = $this->stages($requisition);
        $done = $stages->filter(fn ($s) => $s->sequence < $current)->values();
        $ahead = $stages->filter(fn ($s) => $s->sequence >= $current)->values();

        $raiser = $requisition->createdBy()->first();
        $section = $requisition->indentSection()->first() ?: $raiser?->requisitionSection;
        $plan = collect($this->plan($requisition->signatureLevel(), $raiser, $section, $requisition->department_role));

        if ($plan->pluck('problem')->filter()->isNotEmpty()) {
            return false;
        }

        // Where the sheet stands in the new plan: just after the box of the
        // last done stage (matched on what the box stamps, else its wording).
        // Only Prepared done: the whole plan is still ahead.
        $key = fn ($stamp, $label, $title) => $stamp ?: 'label:'.mb_strtolower(trim((string) $label).'|'.trim((string) $title));
        $from = 0;
        foreach ($done->reverse() as $stage) {
            if ((int) $stage->sequence === 1) {
                break;
            }
            $at = $plan->search(fn ($p) => $key($p['stamp_source'], $p['label'], $p['title'])
                === $key($stage->stamp_source, $stage->label, $stage->title));
            if ($at !== false) {
                $from = $at + 1;
                break;
            }
        }

        $tail = $plan->slice($from)->values();

        // Nobody left to approve: leave the sheet as it is rather than strand it.
        if ($tail->where('skipped', false)->where('self_approved', false)->isEmpty()) {
            return false;
        }

        $sameAsBefore = $ahead->count() === $tail->count()
            && $ahead->every(fn ($s, $i) => $key($s->stamp_source, $s->label, $s->title) === $key($tail[$i]['stamp_source'], $tail[$i]['label'], $tail[$i]['title'])
                && (int) $s->assignee_user_id === (int) ($tail[$i]['user']?->id)
                && $s->assignee_type === $tail[$i]['assignee_type']);

        if ($sameAsBefore) {
            return false;
        }

        $before = $this->currentStage($requisition);
        // A Store-team step the sender pointed at one Store user keeps that person.
        $directed = $before && $before->assignee_type === RequisitionSignatureBlock::ASSIGNEE_STORE_TEAM ? $before : null;

        DB::transaction(function () use ($requisition, $cycle, $current, $tail, $raiser, $directed) {
            PurchaseRequisitionStage::where('purchase_requisition_id', $requisition->id)
                ->where('cycle', $cycle)->where('sequence', '>=', $current)->delete();

            foreach ($tail as $i => $stage) {
                $userId = $stage['user']?->id;
                $name = $stage['assignee_type'] === RequisitionSignatureBlock::ASSIGNEE_STORE_TEAM ? self::STORE_TEAM_NAME : $stage['user']?->name;

                if ($i === 0 && $directed && $stage['assignee_type'] === RequisitionSignatureBlock::ASSIGNEE_STORE_TEAM) {
                    $userId = $directed->assignee_user_id;
                    $name = $directed->assignee_name;
                }

                PurchaseRequisitionStage::create([
                    'purchase_requisition_id' => $requisition->id,
                    'cycle' => $cycle,
                    'sequence' => $current + $i,
                    'label' => $stage['label'],
                    'title' => $stage['title'],
                    'stamp_source' => $stage['stamp_source'],
                    'assignee_type' => $stage['assignee_type'],
                    'assignee_user_id' => $userId,
                    'assignee_name' => $name,
                    'status' => $stage['skipped'] ? PurchaseRequisitionStage::STATUS_SKIPPED
                        : ($stage['self_approved'] ? PurchaseRequisitionStage::STATUS_APPROVED : PurchaseRequisitionStage::STATUS_PENDING),
                    'acted_by' => $stage['self_approved'] ? $raiser?->id : null,
                    'acted_by_name' => $stage['self_approved'] ? $raiser?->name : null,
                    'acted_at' => $stage['self_approved'] ? now() : null,
                ]);
            }

            $requisition->forceFill(['current_stage' => $this->firstPending($requisition, $cycle)?->sequence])->save();
        });

        $after = $this->currentStage($requisition);

        if ($after && (! $before || (int) $before->assignee_user_id !== (int) $after->assignee_user_id
            || $before->label !== $after->label || $before->title !== $after->title)) {
            // Whoever it waited for before is no longer asked.
            $this->notifier->stageActed($requisition, $cycle, $current);
            $this->notifier->stageReached($requisition, $after, $actor);
        }

        return true;
    }

    /**
     * Send the sheets still waiting for their head to the head who is set now.
     *
     * Called when Admin saves a user or a department. A sheet's plan is written
     * at submit, so without this a sheet raised while the person was in the
     * wrong department (or before the head changed) stays with the wrong head.
     *
     * Only the unsigned head step moves; a sheet any head has checked is left
     * alone, and so is one that would be left with no head at all. The sheet
     * takes its raiser's present department, unless the raiser has since moved
     * to another section: that sheet belongs to the section it was raised for.
     *
     * @return int how many sheets went to another head
     */
    public function followHeads(?User $actor = null): int
    {
        $moved = 0;

        $ids = PurchaseRequisition::query()
            ->where('level', PurchaseRequisition::LEVEL_DEPARTMENT)
            ->where('status', PurchaseRequisition::STATUS_SUBMITTED)
            ->whereNotNull('workflow_version')
            ->whereNotNull('current_stage')
            ->whereNull('merged_into_id')
            ->pluck('id');

        foreach ($ids as $id) {
            DB::transaction(function () use ($id, $actor, &$moved) {
                // Locked and read again: the head may be approving it right now.
                $requisition = PurchaseRequisition::query()->lockForUpdate()->find($id);

                if ($requisition && $this->followHead($requisition, $actor)) {
                    $moved++;
                }
            });
        }

        return $moved;
    }

    /** One sheet of followHeads(). True when it went to another head. */
    private function followHead(PurchaseRequisition $requisition, ?User $actor): bool
    {
        $stage = $this->currentStage($requisition);

        if ($requisition->status !== PurchaseRequisition::STATUS_SUBMITTED
            || $stage?->status !== PurchaseRequisitionStage::STATUS_PENDING
            || $stage->assignee_type !== RequisitionSignatureBlock::ASSIGNEE_DEPARTMENT_HEAD) {
            return false;
        }

        $raiser = $requisition->createdBy()->first();
        $section = $requisition->indentSection()->first() ?: $raiser?->requisitionSection;
        $department = RequisitionReviewChain::presentDepartment($requisition);
        $head = RequisitionReviewChain::stepsFor($raiser, $section, $department)[0]['head'] ?? null;

        if (! $head || $head->id === (int) $stage->assignee_user_id) {
            return false;
        }

        // Refused by syncSheet() too, but nothing may be written before that.
        if ($this->problems($requisition->signatureLevel(), $raiser, $section, $department) !== []) {
            return false;
        }

        $from = $stage->assignee_name ?: 'nobody';

        $requisition->forceFill([
            'department_role' => $department,
            'contact' => $head->email,
        ] + RequisitionReviewChain::onSubmit($raiser, $section, $department))->save();

        $this->syncSheet($requisition, $actor);

        $this->history->record($requisition, PurchaseRequisitionAction::HEAD_CHANGED, [
            'stage' => RequisitionHistory::headStage($requisition),
            'from' => $requisition->status,
            'user' => $actor,
            'comment' => 'Moved from '.$from.' to '.$head->name.', the head set for this department.',
        ]);

        return true;
    }

    /*
    |--------------------------------------------------------------------------
    | Reading
    |--------------------------------------------------------------------------
    */

    public function activeCycle(PurchaseRequisition $requisition): int
    {
        return (int) PurchaseRequisitionStage::where('purchase_requisition_id', $requisition->id)->max('cycle');
    }

    /** @return Collection<int, PurchaseRequisitionStage> this cycle's plan, in order */
    public function stages(PurchaseRequisition $requisition): Collection
    {
        return PurchaseRequisitionStage::where('purchase_requisition_id', $requisition->id)
            ->where('cycle', $this->activeCycle($requisition))
            ->orderBy('sequence')->get();
    }

    public function currentStage(PurchaseRequisition $requisition): ?PurchaseRequisitionStage
    {
        if (! $requisition->usesStageEngine() || ! $requisition->current_stage) {
            return null;
        }

        return PurchaseRequisitionStage::where('purchase_requisition_id', $requisition->id)
            ->where('cycle', $this->activeCycle($requisition))
            ->where('sequence', $requisition->current_stage)
            ->first();
    }

    /**
     * Whether this user approves the stage the sheet waits at. Only the
     * person on the plan — or, on a Store-team stage, any Store user — not
     * Admin, not Management, never the raiser.
     */
    public function canAct(PurchaseRequisition $requisition, ?User $user): bool
    {
        return $this->mayApprove($requisition, $this->currentStage($requisition), $user);
    }

    /**
     * THE who-can-act rule, for one stage the sheet waits at. canAct() and
     * the My Approvals list both ask this, so the two cannot drift apart.
     */
    public function mayApprove(PurchaseRequisition $requisition, ?PurchaseRequisitionStage $stage, ?User $user): bool
    {
        if ($user === null || $stage === null
            || $stage->status !== PurchaseRequisitionStage::STATUS_PENDING
            || $requisition->isRaisedBy($user)) {
            return false;
        }

        // The open "Store team" step is for someone who has not already signed
        // this sheet: whoever approved an earlier stage of this round (a
        // Department Head who also holds Store permissions, say) cannot also
        // take it. A step Admin names a person for is theirs, as set up.
        $alreadyActed = $stage->assignee_type === RequisitionSignatureBlock::ASSIGNEE_STORE_TEAM
            && PurchaseRequisitionStage::where('purchase_requisition_id', $stage->purchase_requisition_id)
            ->where('cycle', $stage->cycle)
            ->where('sequence', '<', $stage->sequence)
            ->where('status', PurchaseRequisitionStage::STATUS_APPROVED)
            ->where('acted_by', $user->id)
            ->exists();

        if ($alreadyActed) {
            return false;
        }

        return $stage->assignee_type === RequisitionSignatureBlock::ASSIGNEE_STORE_TEAM
            ? self::isStoreTeam($user)
            : (int) $stage->assignee_user_id === (int) $user->id;
    }

    /**
     * The sheets waiting for this user's action right now (My Approvals),
     * oldest first. The database narrows to candidates — a pending stage of
     * the sheet's active cycle that is the sheet's current stage and names
     * this user, or the Store team when they are on it — and mayApprove()
     * then decides each one, so the list is exactly what canAct() allows.
     * Each sheet carries its waiting stage as the 'waitingStage' relation.
     *
     * @return Collection<int, PurchaseRequisition>
     */
    public function waitingFor(User $user): Collection
    {
        $storeTeam = self::isStoreTeam($user);

        $stages = PurchaseRequisitionStage::query()
            ->where('status', PurchaseRequisitionStage::STATUS_PENDING)
            ->where('cycle', fn ($q) => $q->from('purchase_requisition_stages as latest')
                ->selectRaw('max(latest.cycle)')
                ->whereColumn('latest.purchase_requisition_id', 'purchase_requisition_stages.purchase_requisition_id'))
            ->where(function ($q) use ($user, $storeTeam) {
                $q->where('assignee_user_id', $user->id);

                if ($storeTeam) {
                    $q->orWhere('assignee_type', RequisitionSignatureBlock::ASSIGNEE_STORE_TEAM);
                }
            })
            ->whereHas('requisition', fn ($q) => $q
                ->whereNotNull('workflow_version')
                ->whereColumn('purchase_requisitions.current_stage', 'purchase_requisition_stages.sequence')
                ->where(fn ($r) => $r->whereNull('created_by')->orWhere('created_by', '<>', $user->id)))
            ->with(['requisition.indentSection', 'requisition.createdBy'])
            ->get();

        return $stages
            ->filter(fn ($stage) => $this->mayApprove($stage->requisition, $stage, $user))
            ->map(fn ($stage) => $stage->requisition->setRelation('waitingStage', $stage))
            ->sortBy(fn ($requisition) => $requisition->submitted_at ?? $requisition->created_at)
            ->values();
    }

    /**
     * waitingFor(), worked out once per request however many places ask (the
     * sidebar badge and the page itself), so the badge always equals the list.
     * Kept on the request, not the service, so a long-lived process or a test
     * making several requests never reads a stale answer.
     *
     * @return Collection<int, PurchaseRequisition>
     */
    public function waitingForOnce(User $user): Collection
    {
        $attributes = request()->attributes;
        $key = 'requisition_waiting_for_'.$user->id;

        if (! $attributes->has($key)) {
            $attributes->set($key, $this->waitingFor($user));
        }

        return $attributes->get($key);
    }

    /**
     * The Individual sheets this user may merge into one: those waiting for them at the
     * Store's Received step. Empty with fewer than two, since one has nothing to join.
     *
     * @return Collection<int, int> requisition ids
     */
    public function individualToMerge(User $user): Collection
    {
        if (! PurchaseRequisition::canMergeIndividual($user)) {
            return collect();
        }

        $ids = $this->waitingForOnce($user)
            ->filter(fn (PurchaseRequisition $r) => $r->isIndividual()
                && $r->waitingStage?->stamp_source === RequisitionSignatureBlock::STAMP_STORE_HEAD)
            ->pluck('id')->values();

        return $ids->count() > 1 ? $ids : collect();
    }

    /** The number on the Ready to Merge tab: received Monthly sheets, and the Individual ones above. */
    public function readyToMergeCount(User $user): int
    {
        return PurchaseRequisition::query()->fromDepartments()->readyToMerge()->count()
            + $this->individualToMerge($user)->count();
    }

    /**
     * Where each of these sheets waits and since when, for My Approvals and
     * its All Pending tab — two queries however many sheets there are.
     * 'since' is the last time the sheet moved (submitted, approved, returned
     * or merged); 'days' is calendar days since then on the Dhaka clock.
     *
     * @param  Collection<int, PurchaseRequisition>  $requisitions
     * @return array<int, array{stage: ?PurchaseRequisitionStage, since: ?\Illuminate\Support\Carbon, days: ?int}>
     */
    public function waitingDetails(Collection $requisitions): array
    {
        $ids = $requisitions->pluck('id')->all();

        if ($ids === []) {
            return [];
        }

        $stages = PurchaseRequisitionStage::whereIn('purchase_requisition_id', $ids)->get()->groupBy('purchase_requisition_id');

        $moved = PurchaseRequisitionAction::query()
            ->whereIn('purchase_requisition_id', $ids)
            ->whereIn('action', [
                PurchaseRequisitionAction::SUBMITTED, PurchaseRequisitionAction::RESUBMITTED,
                PurchaseRequisitionAction::HEAD_APPROVED, PurchaseRequisitionAction::HEAD_RETURNED,
                PurchaseRequisitionAction::STAGE_APPROVED, PurchaseRequisitionAction::RECEIVED,
                PurchaseRequisitionAction::APPROVED, PurchaseRequisitionAction::RETURNED,
                PurchaseRequisitionAction::MERGED,
            ])
            ->selectRaw('purchase_requisition_id, max(created_at) as moved_at')
            ->groupBy('purchase_requisition_id')
            ->pluck('moved_at', 'purchase_requisition_id');

        $details = [];

        foreach ($requisitions as $requisition) {
            $all = $stages->get($requisition->id, collect());
            $round = $all->where('cycle', $all->max('cycle'));
            $since = ($moved[$requisition->id] ?? null) ?: ($requisition->submitted_at ?? $requisition->created_at);
            $since = $since ? \Illuminate\Support\Carbon::parse($since) : null;

            $details[$requisition->id] = [
                'stage' => $round->firstWhere('sequence', $requisition->current_stage),
                'since' => $since,
                // Calendar days on the Dhaka clock: a sheet that moved at 23:00 and is
                // read at 01:00 the next morning is 1 day old, not Today.
                'days' => $since ? (int) \App\Support\LocalTime::of($since)->startOfDay()->diffInDays(\App\Support\LocalTime::today(), true) : null,
            ];
        }

        return $details;
    }

    /**
     * The stage tracker on the show page: every stage of every round, in
     * order, newest round first. Built from the plan (purchase_requisition_stages)
     * and the history (purchase_requisition_actions) — nothing is stored for it.
     *
     * Row state: done · current (the sheet waits here) · waiting · skipped ·
     * returned (the sheet is back with its Requester) · closed (cancelled
     * before it got here) · not_reached (an earlier round ended before it).
     * 'return' is set on the stage a Return was made FROM: who, when, why and
     * where it was sent. A sheet not on the stage engine has no tracker.
     *
     * @return list<array{cycle: int, active: bool, rows: list<array<string, mixed>>}>
     */
    public function tracker(PurchaseRequisition $requisition): array
    {
        if (! $requisition->usesStageEngine()) {
            return [];
        }

        $stages = PurchaseRequisitionStage::where('purchase_requisition_id', $requisition->id)
            ->orderBy('cycle')->orderBy('sequence')->get()->groupBy('cycle');

        if ($stages->isEmpty()) {
            return [];
        }

        $active = (int) $stages->keys()->max();
        $cancelled = $requisition->isCancelled();

        // Oldest first, so the latest Return of a stage wins when a sheet is returned twice.
        $returns = $requisition->actions
            ->whereIn('action', [PurchaseRequisitionAction::RETURNED, PurchaseRequisitionAction::HEAD_RETURNED])
            ->sortBy('id')
            ->groupBy('cycle');

        $cycles = [];

        foreach ($stages->sortKeysDesc() as $cycle => $rows) {
            $isActive = (int) $cycle === $active;
            $returnFrom = ($returns->get($cycle) ?? collect())->keyBy(fn ($a) => (int) ($a->meta['stage_sequence'] ?? 0));
            $withRaiser = $isActive && ! $cancelled && (int) $requisition->current_stage === 1;

            $cycles[] = [
                'cycle' => (int) $cycle,
                'active' => $isActive,
                'rows' => $rows->map(function (PurchaseRequisitionStage $stage) use ($requisition, $isActive, $cancelled, $withRaiser, $returnFrom) {
                    $return = $returnFrom->get($stage->sequence);

                    $state = match (true) {
                        $stage->sequence === 1 && $withRaiser => 'returned',
                        $stage->status === PurchaseRequisitionStage::STATUS_APPROVED => 'done',
                        $stage->status === PurchaseRequisitionStage::STATUS_SKIPPED => 'skipped',
                        ! $isActive => $return ? 'returned' : 'not_reached',
                        $cancelled => 'closed',
                        (int) $requisition->current_stage === $stage->sequence => 'current',
                        default => 'waiting',
                    };

                    return [
                        'sequence' => $stage->sequence,
                        'label' => $stage->displayLabel(),
                        'state' => $state,
                        'who' => $state === 'done' ? ($stage->acted_by_name ?: $stage->assignee_name) : $stage->assignee_name,
                        'at' => $state === 'done' ? $stage->acted_at : null,
                        'comment' => $state === 'done' ? $stage->comment : null,
                        'return' => $return ? [
                            'by' => $return->actorName(),
                            'at' => $return->created_at,
                            'reason' => $return->comment,
                            'to' => $return->meta['returned_to'] ?? null,
                        ] : null,
                    ];
                })->all(),
            ];
        }

        return $cycles;
    }

    /*
    |--------------------------------------------------------------------------
    | Approving
    |--------------------------------------------------------------------------
    */

    /**
     * Approve the current stage and move to the next. The caller holds the
     * row lock and the transaction, and has checked canAct().
     */
    public function approve(PurchaseRequisition $requisition, User $user, ?string $comment = null, ?int $sendTo = null): ?PurchaseRequisitionStage
    {
        $stage = $this->currentStage($requisition);
        $from = $requisition->status;

        $stage->update([
            'status' => PurchaseRequisitionStage::STATUS_APPROVED,
            'acted_by' => $user->id,
            'acted_by_name' => $user->name,
            'acted_at' => now(),
            'comment' => trim((string) $comment) ?: null,
        ]);

        $this->applyStamp($requisition, $stage->stamp_source, $user);

        $next = $this->firstPending($requisition, $stage->cycle);
        $this->direct($requisition, $next, $sendTo, $user);

        if (! $next) {
            $this->complete($requisition, $user);
        }

        $requisition->forceFill(['current_stage' => $next?->sequence])->save();

        $this->history->record($requisition, $this->actionFor($stage, $next === null, $requisition), [
            'stage' => $this->historyStage($stage, $requisition),
            'from' => $from,
            'comment' => $comment,
            'meta' => ['stage_sequence' => $stage->sequence, 'stage_label' => $stage->displayLabel()],
        ]);

        $this->notifier->stageActed($requisition, $stage->cycle, $stage->sequence);
        $next ? $this->notifier->stageReached($requisition, $next, $user) : $this->notifier->finished($requisition, $user);

        return $next;
    }

    /**
     * Send the sheet back to the PREVIOUS stage, with a reason (kept in the
     * history). The previous stage is the last one approved in this cycle —
     * a skipped stage is passed over. Its approval is undone, so it acts
     * again; what it had written on the sheet is taken back too.
     *
     * Back to "Prepared" means back to the raiser: the sheet is theirs to
     * amend and resubmit (a new cycle) or cancel. The caller holds the row
     * lock and the transaction, and has checked canAct().
     *
     * @return ?PurchaseRequisitionStage the stage now waiting, or null when the sheet is back with its raiser
     */
    public function returnToPrevious(PurchaseRequisition $requisition, User $user, string $reason): ?PurchaseRequisitionStage
    {
        $current = $this->currentStage($requisition);
        $from = $requisition->status;

        $previous = PurchaseRequisitionStage::where('purchase_requisition_id', $requisition->id)
            ->where('cycle', $current->cycle)
            ->where('sequence', '<', $current->sequence)
            ->where('status', PurchaseRequisitionStage::STATUS_APPROVED)
            ->orderByDesc('sequence')
            ->first();

        $toRaiser = ! $previous || $previous->sequence === 1;

        if ($toRaiser) {
            // A head returning the sheet keeps writing what the old flow did,
            // so the raiser's screens read "Returned by Section Head".
            if ($current->stamp_source === RequisitionSignatureBlock::STAMP_DEPARTMENT_HEAD) {
                $requisition->forceFill([
                    'department_review_status' => PurchaseRequisition::DEPT_REVIEW_REJECTED,
                    'department_review_note' => $reason,
                ] + $requisition->headDecisionStamp($user));
            }

            $requisition->forceFill(['current_stage' => 1])->save();
        } else {
            $this->undoStamp($requisition, $previous->stamp_source);

            $previous->update([
                'status' => PurchaseRequisitionStage::STATUS_PENDING,
                'acted_by' => null,
                'acted_by_name' => null,
                'acted_at' => null,
                'comment' => null,
            ]);

            $requisition->forceFill(['current_stage' => $previous->sequence])->save();
        }

        // A head returning the sheet reads "Returned by Head", as on the old flow.
        $action = $current->stamp_source === RequisitionSignatureBlock::STAMP_DEPARTMENT_HEAD
            ? PurchaseRequisitionAction::HEAD_RETURNED
            : PurchaseRequisitionAction::RETURNED;

        $this->history->record($requisition, $action, [
            'stage' => $this->historyStage($current, $requisition),
            'from' => $from,
            'comment' => $reason,
            'meta' => [
                'stage_sequence' => $current->sequence,
                'stage_label' => $current->displayLabel(),
                'returned_to' => $toRaiser ? 'Requester' : $previous->displayLabel(),
            ],
        ]);

        $this->notifier->stageActed($requisition, $current->cycle, $current->sequence);
        $this->notifier->returned($requisition, $toRaiser ? null : $previous->fresh(), $user, $reason);

        return $toRaiser ? null : $previous->fresh();
    }

    /**
     * Whether this user may ADD items to the sheet now: the Section / Department
     * Head the sheet waits for, on their own staff's department sheet. Later
     * stages (Store, Finance, Operation) may change quantities but not add items.
     */
    public function canAddItems(PurchaseRequisition $requisition, ?User $user): bool
    {
        $stage = $this->currentStage($requisition);

        return $requisition->isDepartmentLevel()
            && $stage !== null
            && $stage->stamp_source === RequisitionSignatureBlock::STAMP_DEPARTMENT_HEAD
            && $this->mayApprove($requisition, $stage, $user);
    }

    /**
     * Record that the head added items (the lines are written by the caller),
     * with the reason, in the history.
     *
     * @param  list<array{item: string, change: string, old_qty: float, new_qty: float}>  $lines
     */
    public function recordItemsAdded(PurchaseRequisition $requisition, array $lines, string $reason, bool $byStore = false): void
    {
        // The Store adds items as a correction, outside any approval step: it is the Store's own action.
        $stage = $byStore ? null : $this->currentStage($requisition);

        $this->history->record($requisition, PurchaseRequisitionAction::ITEMS_ADDED, [
            'stage' => $stage ? $this->historyStage($stage, $requisition) : PurchaseRequisitionAction::STAGE_STORE,
            'from' => $requisition->status,
            'comment' => $reason,
            'meta' => ['stage_sequence' => $stage?->sequence, 'stage_label' => $stage ? $stage->displayLabel() : 'Store', 'lines' => $lines],
        ]);
    }

    /**
     * Who may set Adj. Qty on a Final Requisition: the Store team while it is a
     * draft (or sent back), then the approver it waits for, at their stage. The
     * Store side only, since the figures are worked out from its stock.
     */
    public function mayAdjust(PurchaseRequisition $requisition, ?User $user): bool
    {
        if (! $requisition->showsAdjustmentTo($user)) {
            return false;
        }

        return $requisition->isEditable()
            ? PurchaseRequisition::canMerge($user)
            : $this->canAct($requisition, $user);
    }

    /**
     * Save the Store's Adj. Qty figures: the quantity to buy. A blank, or the
     * calculated figure itself, clears the adjustment. The Amount and the extra
     * month groups (PlanningQty) follow. Recorded in the history. The caller
     * holds the row lock and has checked mayAdjust().
     *
     * @param  array<int|string, int|string|null>  $adjustments  line id => quantity; only what is sent changes
     * @return int how many quantities changed
     */
    public function adjustQuantities(PurchaseRequisition $requisition, array $adjustments, ?string $reason): int
    {
        $lines = $requisition->items()->with('stockItem')->get()->keyBy('id');
        $diff = [];

        foreach ($adjustments as $id => $qty) {
            $line = $lines->get((int) $id);

            if ($line === null) {
                throw ValidationException::withMessages(['adjustments' => 'A line on this form is not on the requisition. Reload the page and try again.']);
            }

            if ((float) $line->qty_requested <= 0) {
                throw ValidationException::withMessages(['adjustments' => $line->displayName().' was not approved, so it cannot be adjusted.']);
            }

            $old = (float) $line->to_be_procured_qty;
            $calculated = $line->calculatedProcureQty();
            $new = ($qty === null || $qty === '') ? $calculated : (float) $qty;

            $line->adjustment_qty = abs($new - $calculated) < 0.00005 ? null : $new;
            $line->to_be_procured_qty = $new;
            $line->amount = $line->rate_appx !== null ? $new * (float) $line->rate_appx : 0;

            if (abs($new - $old) > 0.00005) {
                $diff[] = ['item' => $line->displayName(), 'change' => 'changed', 'old_qty' => $old, 'new_qty' => $new];
            }

            $line->save();
        }

        if ($diff !== []) {
            $stage = $requisition->isEditable() ? null : $this->currentStage($requisition);

            $this->history->record($requisition, PurchaseRequisitionAction::QTY_CHANGED, [
                'stage' => $stage ? $this->historyStage($stage, $requisition) : PurchaseRequisitionAction::STAGE_RAISER,
                'from' => $requisition->status,
                'comment' => trim('Adj. Qty changed. '.$reason),
                'meta' => ['stage_sequence' => $stage?->sequence, 'stage_label' => $stage?->displayLabel(), 'lines' => $diff],
            ]);
        }

        return count($diff);
    }

    /**
     * The approver the sheet waits for changes line quantities at their stage
     * (Step 3d) — up or down, 0 meaning "not approved", with ONE reason for
     * the save. Only quantities: no line is added, removed or re-pointed; a
     * wrong item goes back with Return.
     *
     * The line is updated in place, so every report follows the approved
     * figure. To Be Procured and Amount are recalculated from the line's
     * FROZEN stock snapshot and rate — the snapshot is not re-read. Each
     * change is logged (purchase_requisition_qty_changes) and recorded in the
     * history. Approving is a separate click.
     *
     * The caller holds the row lock and the transaction, and has checked
     * canAct().
     *
     * @param  array<int|string, int|float|string>  $quantities  line id => new qty
     * @return int how many lines changed
     */
    public function changeQuantities(PurchaseRequisition $requisition, User $user, array $quantities, string $reason): int
    {
        $stage = $this->currentStage($requisition);
        $lines = $requisition->items()->get()->keyBy('id');

        $unknown = array_diff(array_map('intval', array_keys($quantities)), $lines->keys()->all());
        if ($unknown !== []) {
            throw ValidationException::withMessages(['qty' => 'A line on this form is not on the requisition. Reload the page and try again.']);
        }

        $new = fn ($line) => round((float) ($quantities[$line->id] ?? $line->qty_requested), 4);
        $changed = $lines->filter(fn ($line) => abs($new($line) - (float) $line->qty_requested) > 0.00001);

        if ($changed->isEmpty()) {
            throw ValidationException::withMessages(['qty' => 'No quantity was changed.']);
        }

        if ($lines->every(fn ($line) => $new($line) <= 0)) {
            throw ValidationException::withMessages(['qty' => 'Every line would be 0. Return or cancel the requisition instead.']);
        }

        $diff = [];

        foreach ($changed as $line) {
            $old = (float) $line->qty_requested;
            $qty = $new($line);
            $toBeProcured = $this->requisitions->toBeProcured(
                $qty,
                $line->stock_in_hand_snapshot === null ? null : (float) $line->stock_in_hand_snapshot,
                // Individual: Safety Stock is not added to what is bought.
                ($requisition->isIndividual() || $line->safety_stock_snapshot === null) ? null : (float) $line->safety_stock_snapshot,
            );

            $line->update([
                'qty_requested' => $qty,
                'to_be_procured_qty' => $toBeProcured,
                // An Adj. Qty was set against the old quantity: it is cleared,
                // so a lowered or refused line is not still bought in full.
                'adjustment_qty' => null,
                'amount' => $line->rate_appx !== null ? $toBeProcured * (float) $line->rate_appx : 0,
            ]);

            PurchaseRequisitionQtyChange::create([
                'purchase_requisition_id' => $requisition->id,
                'purchase_requisition_item_id' => $line->id,
                'cycle' => $stage->cycle,
                'stage_sequence' => $stage->sequence,
                'stage_label' => $stage->displayLabel(),
                'item_name' => $line->displayName(),
                'old_qty' => $old,
                'new_qty' => $qty,
                'reason' => $reason,
                'user_id' => $user->id,
                'user_name' => $user->name,
            ]);

            $diff[] = ['item' => $line->displayName(), 'change' => 'changed', 'old_qty' => $old, 'new_qty' => $qty];
        }

        $this->history->record($requisition, PurchaseRequisitionAction::QTY_CHANGED, [
            'stage' => $this->historyStage($stage, $requisition),
            'from' => $requisition->status,
            'comment' => $reason,
            'meta' => ['stage_sequence' => $stage->sequence, 'stage_label' => $stage->displayLabel(), 'lines' => $diff],
        ]);

        return $changed->count();
    }

    /**
     * What each line was ORIGINALLY requested at in the current round, for
     * the lines an approver has changed: line id => ['qty' => original,
     * 'stages' => "HR Audit, Finance"]. A resubmitted sheet starts a new
     * round, so the raiser's new figure is the request again.
     *
     * @return array<int, array{qty: float, stages: string}>
     */
    public function originalQuantities(PurchaseRequisition $requisition): array
    {
        if (! $requisition->usesStageEngine()) {
            return [];
        }

        return PurchaseRequisitionQtyChange::where('purchase_requisition_id', $requisition->id)
            ->where('cycle', $this->activeCycle($requisition))
            ->whereNotNull('purchase_requisition_item_id')
            ->orderBy('id')
            ->get()
            ->groupBy('purchase_requisition_item_id')
            ->map(fn ($changes) => [
                'qty' => (float) $changes->first()->old_qty,
                'stages' => $changes->pluck('stage_label')->filter()->unique()->implode(', '),
            ])
            ->all();
    }

    /**
     * Close the sheet for good, with a reason. Either flow. The caller checks
     * canBeCancelledBy(), holds the lock and the transaction.
     */
    public function cancel(PurchaseRequisition $requisition, User $user, string $reason): void
    {
        $from = $requisition->status;
        $waitingAt = $this->currentStage($requisition);

        $requisition->forceFill([
            'status' => PurchaseRequisition::STATUS_CANCELLED,
            'current_stage' => null,
        ])->save();

        $this->history->record($requisition, PurchaseRequisitionAction::CANCELLED, [
            'stage' => $requisition->isRaisedBy($user) ? PurchaseRequisitionAction::STAGE_RAISER : PurchaseRequisitionAction::STAGE_ADMIN,
            'from' => $from,
            'comment' => $reason,
        ]);

        $this->notifier->cancelled($requisition, $waitingAt, $user);
    }

    /** Take back what a stage wrote on the sheet, so it can act again. */
    private function undoStamp(PurchaseRequisition $requisition, ?string $stamp): void
    {
        match ($stamp) {
            RequisitionSignatureBlock::STAMP_DEPARTMENT_HEAD => $requisition->forceFill([
                'department_review_status' => PurchaseRequisition::DEPT_REVIEW_PENDING,
            ] + PurchaseRequisition::clearedHeadStamps()),
            RequisitionSignatureBlock::STAMP_STORE_HEAD => $requisition->forceFill([
                'status' => PurchaseRequisition::STATUS_SUBMITTED,
                'store_ack_by' => null,
                'store_ack_at' => null,
            ]),
            default => null,
        };

        $requisition->save();
    }

    /** What a stage writes on the sheet, from its box's "filled from" setting. */
    private function applyStamp(PurchaseRequisition $requisition, ?string $stamp, User $user): void
    {
        match ($stamp) {
            RequisitionSignatureBlock::STAMP_DEPARTMENT_HEAD => $requisition->forceFill([
                'department_review_status' => PurchaseRequisition::DEPT_REVIEW_APPROVED,
                'department_review_note' => null,
            ] + $requisition->headDecisionStamp($user)),
            RequisitionSignatureBlock::STAMP_STORE_HEAD => $requisition->forceFill([
                'status' => PurchaseRequisition::STATUS_STORE_REVIEWED,
                'store_ack_by' => $user->id,
                'store_ack_at' => now(),
            ]),
            RequisitionSignatureBlock::STAMP_APPROVED => $requisition->forceFill([
                'status' => PurchaseRequisition::STATUS_APPROVED,
                'approved_by' => $user->id,
                'approved_at' => now(),
            ]),
            default => null,
        };

        $requisition->save();

        // The Store has just taken a department's sheet: its stock figures
        // follow the shelf as it is today, not as it was when raised.
        if ($stamp === RequisitionSignatureBlock::STAMP_STORE_HEAD && $requisition->isDepartmentLevel()) {
            $this->requisitions->refreshStock($requisition);
        }
    }

    /**
     * No stage left. A final sheet is Approved; a department sheet has
     * reached the Store and waits there to be merged. Whatever the boxes'
     * settings already wrote stands.
     */
    private function complete(PurchaseRequisition $requisition, User $user): void
    {
        // An individual sheet is approved by its own chain; it never waits to be merged.
        if ($requisition->isDepartmentLevel() && ! $requisition->isIndividual()) {
            if ($requisition->status === PurchaseRequisition::STATUS_SUBMITTED) {
                $requisition->forceFill([
                    'status' => PurchaseRequisition::STATUS_STORE_REVIEWED,
                    'store_ack_by' => $requisition->store_ack_by ?? $user->id,
                    'store_ack_at' => $requisition->store_ack_at ?? now(),
                ])->save();

                $this->requisitions->refreshStock($requisition);
            }

            return;
        }

        if ($requisition->status !== PurchaseRequisition::STATUS_APPROVED) {
            $requisition->forceFill([
                'status' => PurchaseRequisition::STATUS_APPROVED,
                'approved_by' => $user->id,
                'approved_at' => now(),
            ])->save();
        }
    }

    private function firstPending(PurchaseRequisition $requisition, int $cycle): ?PurchaseRequisitionStage
    {
        return PurchaseRequisitionStage::where('purchase_requisition_id', $requisition->id)
            ->where('cycle', $cycle)
            ->where('status', PurchaseRequisitionStage::STATUS_PENDING)
            ->orderBy('sequence')
            ->first();
    }

    private function actionFor(PurchaseRequisitionStage $stage, bool $last, PurchaseRequisition $requisition): string
    {
        if ($stage->stamp_source === RequisitionSignatureBlock::STAMP_DEPARTMENT_HEAD) {
            return PurchaseRequisitionAction::HEAD_APPROVED;
        }

        if ($last && (! $requisition->isDepartmentLevel() || $requisition->isIndividual())) {
            return PurchaseRequisitionAction::APPROVED;
        }

        // The Store taking a department's sheet reads "Received by Store".
        if ($requisition->isDepartmentLevel() && $stage->stamp_source === RequisitionSignatureBlock::STAMP_STORE_HEAD) {
            return PurchaseRequisitionAction::RECEIVED;
        }

        return PurchaseRequisitionAction::STAGE_APPROVED;
    }

    private function historyStage(PurchaseRequisitionStage $stage, PurchaseRequisition $requisition): string
    {
        return match (true) {
            $stage->stamp_source === RequisitionSignatureBlock::STAMP_DEPARTMENT_HEAD => RequisitionHistory::headStage($requisition),
            $stage->assignee_type === RequisitionSignatureBlock::ASSIGNEE_STORE_HEAD,
            $stage->assignee_type === RequisitionSignatureBlock::ASSIGNEE_STORE_TEAM,
            $stage->stamp_source === RequisitionSignatureBlock::STAMP_STORE_HEAD => PurchaseRequisitionAction::STAGE_STORE,
            default => PurchaseRequisitionAction::STAGE_APPROVER,
        };
    }

    /** "HR Head" / "Store Head" / "Checked by" — how a stage is named in messages. */
    private function stageName(RequisitionSignatureBlock $block): string
    {
        return trim((string) $block->title) ?: $block->label;
    }
}
