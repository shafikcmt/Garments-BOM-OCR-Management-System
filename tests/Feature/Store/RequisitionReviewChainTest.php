<?php

use App\Models\Department;
use App\Models\IndentSection;
use App\Models\PurchaseRequisition;
use App\Models\RequisitionDepartmentHead;
use App\Models\RequisitionSignatureBlock;
use App\Models\StockItem;
use App\Models\User;
use App\Services\RequisitionReviewChain;
use App\Services\RequisitionSignatureResolver;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * The section head → department head → Store chain for a department
 * requisition, and the Departments settings screen that names the heads.
 *
 *   - A sheet stops at the NEAREST head only: the section head when the
 *     section has one, else the department head, else the Store.
 *   - A head's own sheet skips the step they would have held.
 *   - A returned sheet goes back to the SAME head on resubmit — unless
 *     that step no longer applies, when the next one takes it.
 *   - The Review queue shows each head only what waits on them.
 *   - The one head check stamps the box for whichever level made it.
 *
 * In-memory sqlite; the 2026_09_23 migrations run on an empty master, so
 * every department, section and head is set up here.
 */

function chainUser(string $department = 'production', ?IndentSection $section = null): User
{
    Role::findOrCreate($department, 'web');
    $role = Role::findOrCreate('dept-requisition', 'web');

    foreach (['store.requisition.view', 'store.requisition.create'] as $permission) {
        $role->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }

    return User::factory()->create(['requisition_section_id' => $section?->id])
        ->assignRole($department, 'dept-requisition');
}

function chainSection(string $name = 'Cutting', string $department = 'production', ?User $head = null): IndentSection
{
    return IndentSection::create([
        'name' => $name,
        'department_key' => $department,
        'head_user_id' => $head?->id,
        'is_active' => true,
    ]);
}

function chainStore(): User
{
    $role = Role::findOrCreate('store', 'web');
    $role->givePermissionTo(Permission::findOrCreate('store.requisition.review', 'web'));

    return User::factory()->create()->assignRole('store');
}

function chainSubmit(User $user, array $overrides = [])
{
    $item = StockItem::firstOrCreate(['name' => 'Machine Oil'], ['uom' => 'Ltr', 'is_active' => true]);

    $response = test()->actingAs($user)->post(route('store.stock.requisitions.store'), $overrides + [
        'action' => 'submit',
        'mode' => PurchaseRequisition::MODE_MULTI,
        'requisition_date' => '2026-09-22',
        'items' => [['stock_item_id' => $item->id, 'qty_requested' => 5]],
    ]);

    test()->flushSession();

    return $response;
}

function chainResubmit(User $user, PurchaseRequisition $requisition)
{
    $item = StockItem::firstOrCreate(['name' => 'Machine Oil'], ['uom' => 'Ltr', 'is_active' => true]);

    $response = test()->actingAs($user)->put(route('store.stock.requisitions.update', $requisition), [
        'action' => 'submit',
        'mode' => PurchaseRequisition::MODE_MULTI,
        'requisition_date' => '2026-09-22',
        'items' => [['stock_item_id' => $item->id, 'qty_requested' => 3]],
    ]);

    test()->flushSession();

    return $response;
}

function latestRequisition(): PurchaseRequisition
{
    return PurchaseRequisition::query()->latest('id')->first();
}

beforeEach(function () {
    RequisitionSignatureBlock::query()->delete();
    RequisitionSignatureBlock::create(['level' => 'department', 'sequence' => 1, 'label' => 'Prepared by', 'assignee_type' => 'requester', 'stamp_source' => 'prepared']);
    RequisitionSignatureBlock::create(['level' => 'department', 'sequence' => 2, 'label' => 'Checked by', 'assignee_type' => 'department_head', 'stamp_source' => 'department_head']);
    // The Store Head stage, as the live settings have it: after the head,
    // the sheet waits for the Store.
    RequisitionSignatureBlock::create(['level' => 'department', 'sequence' => 3, 'label' => 'Checked by', 'title' => 'Store Head', 'assignee_type' => 'store_head', 'stamp_source' => 'store_head']);
    // Stage engine: every approval stage has a person, as Admin would set it.
    $this->approvers = requisitionApprovers();
});

// --- Routing on submit ---------------------------------------------------------

it('stops at the section head when the section has one', function () {
    $deptHead = chainUser();
    RequisitionDepartmentHead::assign('production', $deptHead);
    $sectionHead = chainUser();
    $section = chainSection('Cutting', 'production', $sectionHead);
    $requester = chainUser('production', $section);

    chainSubmit($requester)->assertRedirect();

    $r = latestRequisition();

    expect($r->department_role)->toBe('production')
        ->and($r->indent_section_id)->toBe($section->id)
        ->and($r->department_review_status)->toBe(PurchaseRequisition::DEPT_REVIEW_PENDING)
        ->and($r->review_level)->toBe(RequisitionReviewChain::LEVEL_SECTION)
        ->and($r->progressLabel())->toBe('With Section Head')
        ->and($r->isDepartmentHeadFor($sectionHead))->toBeTrue()
        ->and($r->isDepartmentHeadFor($deptHead))->toBeFalse()
        ->and($r->awaitingStoreReceipt())->toBeFalse();
});

it('fixes Requested By on the create form to the section head, the person the sheet goes to', function () {
    $deptHead = chainUser();
    RequisitionDepartmentHead::assign('production', $deptHead);
    $sectionHead = chainUser();
    $section = chainSection('Cutting', 'production', $sectionHead);
    $requester = chainUser('production', $section);

    $this->actingAs($requester)
        ->get(route('store.stock.requisitions.create'))
        ->assertOk()
        ->assertSee('value="'.e($sectionHead->name).'"', false)
        ->assertDontSee('value="'.e($deptHead->name).'"', false);

    // No section head: the department head, as before.
    $section->update(['head_user_id' => null]);

    $this->actingAs($requester->fresh())
        ->get(route('store.stock.requisitions.create'))
        ->assertOk()
        ->assertSee('value="'.e($deptHead->name).'"', false);
});

it('falls through to the department head when the section has no head', function () {
    $deptHead = chainUser();
    RequisitionDepartmentHead::assign('production', $deptHead);
    $section = chainSection('Cutting');
    $requester = chainUser('production', $section);

    chainSubmit($requester)->assertRedirect();

    $r = latestRequisition();

    expect($r->review_level)->toBe(RequisitionReviewChain::LEVEL_DEPARTMENT)
        ->and($r->progressLabel())->toBe('With Department Head')
        ->and($r->isDepartmentHeadFor($deptHead))->toBeTrue();
});

it('goes straight to the Store when neither section nor department has a head', function () {
    $section = chainSection('Cutting');
    $requester = chainUser('production', $section);

    chainSubmit($requester)->assertRedirect();

    $r = latestRequisition();

    expect($r->department_review_status)->toBeNull()
        ->and($r->review_level)->toBeNull()
        ->and($r->progressLabel())->toBe('Sent to Store')
        ->and($r->awaitingStoreReceipt())->toBeTrue();
});

it('sends the section head\'s own sheet straight to the Store, not up to the department head', function () {
    $deptHead = chainUser();
    RequisitionDepartmentHead::assign('production', $deptHead);
    $sectionHead = chainUser();
    $section = chainSection('Cutting', 'production', $sectionHead);
    $sectionHead->update(['requisition_section_id' => $section->id]);

    chainSubmit($sectionHead)->assertRedirect();

    $r = latestRequisition();

    // A department head exists, and the sheet still does not go to them.
    expect($r->department_review_status)->toBeNull()
        ->and($r->review_level)->toBeNull()
        ->and($r->progressLabel())->toBe('Sent to Store')
        ->and($r->awaitingStoreReceipt())->toBeTrue();

    // Where the sheet runs on the stage engine, the head step reads as approved
    // by the section head themselves, not "Skipped"; only the Store is pending.
    $head = \App\Models\PurchaseRequisitionStage::where('purchase_requisition_id', $r->id)
        ->where('assignee_type', \App\Models\RequisitionSignatureBlock::ASSIGNEE_DEPARTMENT_HEAD)->first();
    if ($head) {
        expect($head->status)->toBe(\App\Models\PurchaseRequisitionStage::STATUS_APPROVED)
            ->and($head->acted_by_name)->toBe($sectionHead->name);
    }
});

it('does the same for a section head whose own form names no section', function () {
    $deptHead = chainUser();
    RequisitionDepartmentHead::assign('production', $deptHead);
    $sectionHead = chainUser();
    chainSection('Quality', 'production', $sectionHead);

    expect(RequisitionReviewChain::stepsFor($sectionHead, null, 'production'))->toBe([]);
});

it('still sends a staff member\'s sheet to their section head, and to the department head when the section has none', function () {
    $deptHead = chainUser();
    RequisitionDepartmentHead::assign('production', $deptHead);
    $sectionHead = chainUser();
    $cutting = chainSection('Cutting', 'production', $sectionHead);
    $quality = chainSection('Quality', 'production', null);
    $staff = chainUser();

    $viaSection = RequisitionReviewChain::stepsFor($staff, $cutting, 'production');
    $viaDepartment = RequisitionReviewChain::stepsFor($staff, $quality, 'production');

    expect($viaSection[0]['level'])->toBe(RequisitionReviewChain::LEVEL_SECTION)
        ->and($viaSection[0]['head']->id)->toBe($sectionHead->id)
        ->and($viaDepartment[0]['level'])->toBe(RequisitionReviewChain::LEVEL_DEPARTMENT)
        ->and($viaDepartment[0]['head']->id)->toBe($deptHead->id);
});

it('sends the section head\'s own sheet straight to the Store when the department has no head', function () {
    $sectionHead = chainUser();
    $section = chainSection('Cutting', 'production', $sectionHead);
    $sectionHead->update(['requisition_section_id' => $section->id]);

    chainSubmit($sectionHead->fresh())->assertRedirect();

    $r = latestRequisition();

    expect($r->department_review_status)->toBeNull()
        ->and($r->review_level)->toBeNull()
        ->and($r->progressLabel())->toBe('Sent to Store')
        ->and($r->awaitingStoreReceipt())->toBeTrue();

    // Requested By on the form is the section head's own details: they are
    // the requester, and nobody above them is named.
    $this->actingAs($sectionHead->fresh())
        ->get(route('store.stock.requisitions.create'))
        ->assertOk()
        ->assertSee($sectionHead->name)
        ->assertSee('Cutting section head');
});

it('names the section head, not the department head, in Requested By on a section head\'s own form', function () {
    $deptHead = chainUser();
    $deptHead->update(['name' => 'Harun Or Rashid']);
    RequisitionDepartmentHead::assign('production', $deptHead);
    $sectionHead = chainUser();
    $sectionHead->update(['name' => 'Asraf Ali Khan']);
    // The account has NO Requisition Section; they head Technical.
    chainSection('Technical', 'production', $sectionHead);

    $this->actingAs($sectionHead->fresh())
        ->get(route('store.stock.requisitions.create'))
        ->assertOk()
        ->assertSee('Asraf Ali Khan')
        ->assertSee('Technical section head')
        ->assertDontSee('Harun Or Rashid')
        ->assertDontSee('Production department head');

    // A staff member of that section still sees their section head.
    $staff = chainUser();
    $staff->update(['requisition_section_id' => \App\Models\IndentSection::where('name', 'Technical')->value('id')]);

    $this->actingAs($staff->fresh())
        ->get(route('store.stock.requisitions.create'))
        ->assertOk()
        ->assertSee('Asraf Ali Khan')
        ->assertSee('Technical section head');
});

it('labels the main list "My Requisitions" for a head and "All Requisitions" for the Store', function () {
    $sectionHead = chainUser();
    $section = chainSection('Cutting', 'production', $sectionHead);
    chainSubmit(chainUser('production', $section));

    $this->actingAs($sectionHead)
        ->get(route('store.stock.requisitions.department-review'))
        ->assertOk()
        ->assertSee('My Requisitions')
        ->assertDontSee('All Requisitions');

    $this->actingAs(chainStore())
        ->get(route('store.stock.requisitions.index'))
        ->assertOk()
        ->assertSee('All Requisitions');
});

it('sends the department head\'s own sheet straight to the Store', function () {
    $deptHead = chainUser();
    RequisitionDepartmentHead::assign('production', $deptHead);
    $section = chainSection('Cutting', 'production', chainUser());
    $deptHead->update(['requisition_section_id' => $section->id]);

    // The department head is not the section head, so the section step
    // WOULD apply — and does. Only their own step is skipped.
    chainSubmit($deptHead)->assertRedirect();
    expect(latestRequisition()->review_level)->toBe(RequisitionReviewChain::LEVEL_SECTION);

    // With no section of their own, nothing stands between them and the Store.
    // (fresh(): a real request loads the user anew; this one instance would
    // otherwise still carry the section relation it loaded a moment ago.)
    $deptHead->update(['requisition_section_id' => null]);
    chainSubmit($deptHead->fresh())->assertRedirect();

    $r = latestRequisition();

    expect($r->department_review_status)->toBeNull()
        ->and($r->review_level)->toBeNull();
});

// --- The head's decision ----------------------------------------------------------

it('lets the section head approve, stamping the section box and releasing the sheet to the Store', function () {
    $sectionHead = chainUser();
    $section = chainSection('Cutting', 'production', $sectionHead);
    $requester = chainUser('production', $section);

    chainSubmit($requester);
    $r = latestRequisition();

    $this->actingAs($sectionHead)
        ->post(route('store.stock.requisitions.department-approve', $r))
        ->assertRedirect();

    $r->refresh();

    expect($r->department_review_status)->toBe(PurchaseRequisition::DEPT_REVIEW_APPROVED)
        ->and($r->section_checked_by)->toBe($sectionHead->id)
        ->and($r->section_checked_at)->not->toBeNull()
        ->and($r->department_checked_by)->toBeNull()
        ->and($r->headCheckedBy()?->id)->toBe($sectionHead->id)
        ->and($r->awaitingStoreReceipt())->toBeTrue();

    // The "Checked by" box prints the section head, titled for the section.
    $boxes = app(RequisitionSignatureResolver::class)->forRequisition($r->fresh(['indentSection', 'sectionCheckedBy', 'departmentCheckedBy', 'createdBy']));

    expect($boxes[1]['name'])->toBe($sectionHead->name)
        ->and($boxes[1]['title'])->toBe('Cutting Section Head')
        ->and($boxes[1]['signed_at'])->not->toBeNull();

    // And the Store Head may now take it, at the Store Head stage.
    $this->actingAs($this->approvers['store_head'])
        ->post(route('store.stock.requisitions.stage-approve', $r))
        ->assertRedirect();

    expect($r->fresh()->status)->toBe(PurchaseRequisition::STATUS_STORE_REVIEWED);
});

it('keeps the department head out of a sheet that is with the section head', function () {
    $deptHead = chainUser();
    RequisitionDepartmentHead::assign('production', $deptHead);
    $sectionHead = chainUser();
    $section = chainSection('Cutting', 'production', $sectionHead);
    $requester = chainUser('production', $section);

    chainSubmit($requester);
    $r = latestRequisition();

    // The sheet is with the section head: the department head is not shown it, let alone approves it.
    $this->actingAs($deptHead)
        ->post(route('store.stock.requisitions.department-approve', $r))
        ->assertNotFound();

    $this->actingAs($deptHead)
        ->get(route('store.stock.requisitions.department-review'))
        ->assertOk()
        ->assertDontSee($r->requisition_no);

    $this->actingAs($sectionHead)
        ->get(route('store.stock.requisitions.department-review'))
        ->assertOk()
        ->assertSee($r->requisition_no);
});

it('lets Management stand in for a section head on an old-flow sheet only', function () {
    $section = chainSection('Cutting', 'production', chainUser());
    $requester = chainUser('production', $section);
    $management = User::factory()->create()->assignRole(Role::findOrCreate('management', 'web'));

    chainSubmit($requester);
    $r = latestRequisition();

    // Stage engine: no stand-ins, not even Management — and the sheet is not shown to them while it is with the head.
    $this->actingAs($management)
        ->post(route('store.stock.requisitions.department-approve', $r))
        ->assertNotFound();

    // An old-flow sheet keeps the old rule.
    $r->forceFill(['workflow_version' => null, 'current_stage' => null])->save();
    $this->actingAs($management)
        ->post(route('store.stock.requisitions.department-approve', $r))
        ->assertRedirect();

    expect($r->fresh()->department_review_status)->toBe(PurchaseRequisition::DEPT_REVIEW_APPROVED);
});

// --- Return and resubmit ------------------------------------------------------------

it('returns a sheet to the requester and takes it back to the same section head on resubmit', function () {
    $deptHead = chainUser();
    RequisitionDepartmentHead::assign('production', $deptHead);
    $sectionHead = chainUser();
    $section = chainSection('Cutting', 'production', $sectionHead);
    $requester = chainUser('production', $section);

    chainSubmit($requester);
    $r = latestRequisition();

    $this->actingAs($sectionHead)
        ->post(route('store.stock.requisitions.department-reject', $r), ['note' => 'Quantity too high'])
        ->assertRedirect();

    $r->refresh();

    expect($r->department_review_status)->toBe(PurchaseRequisition::DEPT_REVIEW_REJECTED)
        ->and($r->review_level)->toBe(RequisitionReviewChain::LEVEL_SECTION)
        ->and($r->progressLabel())->toBe('Returned by Section Head')
        ->and($r->section_checked_by)->toBe($sectionHead->id)
        ->and($r->department_review_note)->toBe('Quantity too high')
        ->and($r->isEditable())->toBeTrue();

    $this->actingAs($requester)
        ->get(route('store.stock.requisitions.show', $r))
        ->assertOk()
        ->assertSee('Returned by '.$sectionHead->name)
        ->assertSee('Quantity too high');

    chainResubmit($requester, $r)->assertRedirect();
    $r->refresh();

    expect($r->department_review_status)->toBe(PurchaseRequisition::DEPT_REVIEW_PENDING)
        ->and($r->review_level)->toBe(RequisitionReviewChain::LEVEL_SECTION)
        ->and($r->section_checked_by)->toBeNull()
        ->and($r->department_review_note)->toBeNull();
});

it('moves a returned sheet to the department head on resubmit when the section head is gone', function () {
    $deptHead = chainUser();
    RequisitionDepartmentHead::assign('production', $deptHead);
    $sectionHead = chainUser();
    $section = chainSection('Cutting', 'production', $sectionHead);
    $requester = chainUser('production', $section);

    chainSubmit($requester);
    $r = latestRequisition();

    $this->actingAs($sectionHead)
        ->post(route('store.stock.requisitions.department-reject', $r), ['note' => 'Wrong item']);

    $section->update(['head_user_id' => null]);

    chainResubmit($requester, $r->fresh())->assertRedirect();
    $r->refresh();

    expect($r->review_level)->toBe(RequisitionReviewChain::LEVEL_DEPARTMENT)
        ->and($r->department_review_status)->toBe(PurchaseRequisition::DEPT_REVIEW_PENDING)
        ->and($r->isDepartmentHeadFor($deptHead))->toBeTrue();
});

it('sends a returned sheet to the Store on resubmit when no head applies any more', function () {
    $sectionHead = chainUser();
    $section = chainSection('Cutting', 'production', $sectionHead);
    $requester = chainUser('production', $section);

    chainSubmit($requester);
    $r = latestRequisition();

    $this->actingAs($sectionHead)
        ->post(route('store.stock.requisitions.department-reject', $r), ['note' => 'Wrong item']);

    $section->update(['head_user_id' => null]);

    chainResubmit($requester, $r->fresh())->assertRedirect();
    $r->refresh();

    expect($r->review_level)->toBeNull()
        ->and($r->department_review_status)->toBeNull()
        ->and($r->awaitingStoreReceipt())->toBeTrue();
});

// --- The queue ------------------------------------------------------------------------

it('shows a user who heads both a section and a department the sheets waiting at each', function () {
    $head = chainUser();
    RequisitionDepartmentHead::assign('production', $head);
    $cutting = chainSection('Cutting', 'production', $head);
    $finishing = chainSection('Finishing', 'production');

    chainSubmit(chainUser('production', $cutting));
    $atSection = latestRequisition();
    chainSubmit(chainUser('production', $finishing));
    $atDepartment = latestRequisition();

    expect($atSection->review_level)->toBe(RequisitionReviewChain::LEVEL_SECTION)
        ->and($atDepartment->review_level)->toBe(RequisitionReviewChain::LEVEL_DEPARTMENT)
        ->and(PurchaseRequisition::query()->awaitingDepartmentHead($head)->pluck('id')->sort()->values()->all())
            ->toBe(collect([$atSection->id, $atDepartment->id])->sort()->values()->all());
});

it('hides the Review tab from a user who heads nothing', function () {
    $user = chainUser('production', chainSection('Cutting'));

    $this->actingAs($user)
        ->get(route('store.stock.requisitions.department-review'))
        ->assertForbidden();
});

// --- Admin > Settings > Departments ----------------------------------------------------

function chainAdmin(): User
{
    return User::factory()->create()->assignRole(Role::findOrCreate('admin', 'web'));
}

it('renders the Departments screen with the seeded departments', function () {
    $this->actingAs(chainAdmin())
        ->get(route('admin.departments.index'))
        ->assertOk()
        ->assertSee('Production')
        ->assertSee('HARC')
        ->assertSee('Maintenance')
        ->assertSee('Add Department');
});

it('names a department head and a section head from the Departments screen', function () {
    $deptHead = User::factory()->create();
    $sectionHead = User::factory()->create();
    $section = chainSection('Cutting');

    $this->actingAs(chainAdmin())
        ->put(route('admin.departments.update', Department::where('key', 'production')->first()), [
            'label' => 'Production',
            'head_user_id' => $deptHead->id,
            'is_active' => 1,
            'sort_order' => 60,
            'roles' => ['production', 'cutting'],
            'sections' => [['id' => $section->id, 'name' => 'Cutting Section', 'head_user_id' => $sectionHead->id]],
        ])
        ->assertRedirect(route('admin.departments.index'));

    expect(RequisitionDepartmentHead::headOf('production')?->id)->toBe($deptHead->id)
        ->and(RequisitionDepartmentHead::headOf('cutting')?->id)->toBe($deptHead->id)
        ->and(RequisitionDepartmentHead::sectionsHeadedBy($sectionHead))->toBe([$section->id])
        ->and($section->fresh()->name)->toBe('Cutting Section');
});

it('adds a section under a department and files an existing register section rather than duplicating it', function () {
    $production = Department::where('key', 'production')->first();
    $head = User::factory()->create();

    $this->actingAs(chainAdmin())
        ->post(route('admin.departments.sections.store', $production), ['name' => 'Finishing', 'head_user_id' => $head->id])
        ->assertRedirect(route('admin.departments.index'));

    $finishing = IndentSection::where('name', 'Finishing')->first();

    expect($finishing)->not->toBeNull()
        ->and($finishing->department_key)->toBe('production')
        ->and($finishing->head_user_id)->toBe($head->id);

    // A plain register section of the same name is filed, not copied.
    $plain = IndentSection::create(['name' => 'Quality', 'is_active' => true]);

    $this->actingAs(chainAdmin())
        ->post(route('admin.departments.sections.store', $production), ['name' => 'quality'])
        ->assertRedirect();

    expect(IndentSection::where('name', 'Quality')->count())->toBe(1)
        ->and($plain->fresh()->department_key)->toBe('production');

    // One already under another department is refused, not moved.
    $this->actingAs(chainAdmin())
        ->from(route('admin.departments.index'))
        ->post(route('admin.departments.sections.store', Department::where('key', 'harc')->first()), ['name' => 'Quality'])
        ->assertSessionHasErrors('name');
});

it('removes a section from its department without deleting the register row', function () {
    $section = chainSection('Cutting', 'production', User::factory()->create());

    $this->actingAs(chainAdmin())
        ->delete(route('admin.departments.sections.detach', $section))
        ->assertRedirect(route('admin.departments.index'));

    $section->refresh();

    expect($section->trashed())->toBeFalse()
        ->and($section->department_key)->toBeNull()
        ->and($section->head_user_id)->toBeNull();
});

it('adds a department and moves a role into it, so the role\'s users now belong there', function () {
    Role::findOrCreate('cutting', 'web');

    $this->actingAs(chainAdmin())
        ->post(route('admin.departments.store'), ['label' => 'Washing Plant', 'roles' => ['cutting']])
        ->assertRedirect(route('admin.departments.index'));

    $department = Department::where('label', 'Washing Plant')->first();

    expect($department)->not->toBeNull()
        ->and($department->key)->toBe('washing_plant')
        ->and(\App\Support\DepartmentRoles::departmentOf('cutting'))->toBe('washing_plant')
        ->and(\App\Support\DepartmentRoles::rolesFor('production'))->not->toContain('cutting');
});

it('keeps admin and management under Management / Admin whatever is posted', function () {
    $this->actingAs(chainAdmin())
        ->post(route('admin.departments.store'), ['label' => 'Rogue', 'roles' => ['admin']])
        ->assertSessionHasErrors('roles.0');

    expect(\App\Support\DepartmentRoles::departmentOf('admin'))->toBe('management');
});

it('keeps the Departments screen to the admin', function () {
    $this->actingAs(chainUser())
        ->get(route('admin.departments.index'))
        ->assertForbidden();
});

it('creates a department together with its sections, one per line', function () {
    $this->actingAs(chainAdmin())
        ->post(route('admin.departments.store'), ['label' => 'Washing Plant', 'sections' => "Wet Wash\nDry Process, Sampling\nwet wash"])
        ->assertRedirect(route('admin.departments.index'));

    $sections = IndentSection::where('department_key', 'washing_plant')->orderBy('sort_order')->pluck('name')->all();

    // Three typed, the repeated one only once, in the order typed.
    expect($sections)->toBe(['Wet Wash', 'Dry Process', 'Sampling']);
});

it('makes one section named after the department when none are typed and the box is ticked', function () {
    $this->actingAs(chainAdmin())->post(route('admin.departments.store'), ['label' => 'IE & Planning', 'default_section' => '1'])->assertRedirect();

    expect(IndentSection::where('department_key', 'ie_planning')->pluck('name')->all())->toBe(['IE & Planning']);

    // Unticked (a department that never issues stock): no section at all.
    $this->actingAs(chainAdmin())->post(route('admin.departments.store'), ['label' => 'Audit Cell'])->assertRedirect();

    expect(IndentSection::where('department_key', 'audit_cell')->count())->toBe(0);
});

it('adds many sections to an existing department at once and reports a name another department owns', function () {
    $production = Department::where('key', 'production')->first();
    chainSection('Quality', 'harc', null);

    $this->actingAs(chainAdmin())
        ->post(route('admin.departments.sections.store', $production), ['names' => "Cutting\nQuilting\nQuality"])
        ->assertRedirect(route('admin.departments.index'))
        ->assertSessionHas('info');

    expect(IndentSection::where('department_key', 'production')->pluck('name')->all())->toContain('Cutting', 'Quilting')->not->toContain('Quality')
        ->and(IndentSection::where('name', 'Quality')->first()->department_key)->toBe('harc');
});

it('files existing indent sections under a department from the Store list, moving them from another', function () {
    $production = Department::where('key', 'production')->first();
    $harc = Department::where('key', 'harc')->first();
    $head = User::factory()->create();
    $plain = IndentSection::create(['name' => 'Electrical', 'is_active' => true]);
    $owned = chainSection('Quality', 'production', $head);

    $this->actingAs(chainAdmin())
        ->get(route('admin.departments.index'))->assertOk()->assertSee('name="section_ids[]"', false)->assertSee('Electrical');

    $this->actingAs(chainAdmin())
        ->post(route('admin.departments.sections.store', $harc), ['section_ids' => [$plain->id, $owned->id]])
        ->assertRedirect(route('admin.departments.index'));

    expect($plain->fresh()->department_key)->toBe('harc')
        ->and($owned->fresh()->department_key)->toBe('harc')
        // A head belongs to the department it was set under, so it is cleared on a move.
        ->and($owned->fresh()->head_user_id)->toBeNull();

    $this->actingAs(chainAdmin())->from(route('admin.departments.index'))
        ->post(route('admin.departments.sections.store', $production), ['section_ids' => []])
        ->assertSessionHasErrors('section_ids');
});

it('creates a department with indent sections picked from the Store list', function () {
    $cutting = IndentSection::create(['name' => 'Cutting', 'is_active' => true]);
    $quilting = IndentSection::create(['name' => 'Quilting', 'is_active' => true]);

    $this->actingAs(chainAdmin())
        ->post(route('admin.departments.store'), ['label' => 'Sewing Floor', 'section_ids' => [$cutting->id, $quilting->id]])
        ->assertRedirect();

    expect(IndentSection::where('department_key', 'sewing_floor')->orderBy('sort_order')->pluck('name')->all())->toBe(['Cutting', 'Quilting']);
});

it('keeps the Edit Section modal outside the Add Section modal on the Departments page', function () {
    $admin = User::factory()->create()->assignRole(Role::findOrCreate('admin', 'web'));

    $html = $this->actingAs($admin)->get(route('admin.departments.index'))->assertOk()->getContent();

    $doc = new DOMDocument;
    @$doc->loadHTML($html);
    $edit = $doc->getElementById('editSectionModal');
    $add = $doc->getElementById('addSectionModal');

    expect($edit)->not->toBeNull()->and($add)->not->toBeNull();
    for ($n = $edit; $n; $n = $n->parentNode) {
        expect($n->isSameNode($add))->toBeFalse();
    }
});

it('swaps a department section for another indent section from Edit Section', function () {
    $production = Department::where('key', 'production')->first();
    $old = chainSection('Cutting', 'production', User::factory()->create());
    $new = IndentSection::create(['name' => 'Quilting', 'is_active' => true]);

    $this->actingAs(chainAdmin())
        ->put(route('admin.departments.update', $production), [
            'label' => $production->label,
            'is_active' => 1,
            'sections' => [['id' => $old->id, 'name' => 'Cutting', 'head_user_id' => '', 'replace_with' => $new->id]],
        ])->assertRedirect();

    expect($new->fresh()->department_key)->toBe('production')
        ->and($old->fresh()->department_key)->toBeNull()
        ->and($old->fresh()->name)->toBe('Cutting');
});

// --- The right head after the setup is corrected --------------------------------

/** CAD & Sample with its own head, and a raiser still sitting under Production. */
function cadSetup(?User $sectionHead = null): array
{
    $production = chainUser();
    $production->update(['name' => 'Production Head']);
    RequisitionDepartmentHead::assign('production', $production);

    $kamrul = chainUser();
    $kamrul->update(['name' => 'CAD Head']);
    Role::findOrCreate('cad_sample', 'web');
    Department::create(['key' => 'cad_sample', 'label' => 'CAD & Sample', 'head_user_id' => $kamrul->id, 'is_active' => true]);
    \App\Models\DepartmentRole::create(['department_key' => 'cad_sample', 'role_name' => 'cad_sample', 'is_primary' => true, 'sort_order' => 10]);
    \App\Support\DepartmentRoles::refresh();

    $section = chainSection('CAD & Sample', 'cad_sample', $sectionHead);

    return [$production, $kamrul, $section, chainUser('production', $section)];
}

function headStageOf(PurchaseRequisition $r)
{
    return $r->stages()->where('assignee_type', 'department_head')->orderByDesc('cycle')->first();
}

it('moves an unsigned sheet to the right head when the raiser\'s department is corrected', function () {
    [$production, $kamrul, $section, $raiser] = cadSetup();

    chainSubmit($raiser)->assertRedirect();
    $r = latestRequisition();
    expect(headStageOf($r)->assignee_user_id)->toBe($production->id);

    $raiser->syncRoles(['cad_sample', 'dept-requisition']);
    $workflow = app(\App\Services\RequisitionWorkflow::class);
    expect($workflow->followHeads(chainAdmin()))->toBe(1)
        ->and($workflow->followHeads())->toBe(0);

    $r = $r->fresh();
    expect(headStageOf($r)->assignee_user_id)->toBe($kamrul->id)
        ->and($r->department_role)->toBe('cad_sample')
        ->and($r->contact)->toBe($kamrul->email)
        ->and($r->requestedByName())->toBe('CAD Head')
        ->and($r->isVisibleTo($kamrul))->toBeTrue()
        ->and($r->isVisibleTo($production))->toBeFalse()
        ->and($workflow->canAct($r, $kamrul))->toBeTrue()
        ->and($workflow->canAct($r, $production))->toBeFalse()
        ->and(PurchaseRequisition::query()->awaitingDepartmentHead($kamrul)->count())->toBe(1)
        ->and($r->stages()->pluck('sequence')->all())->toBe([1, 2, 3])
        ->and($r->actions()->where('action', 'head_changed')->count())->toBe(1);

    $waiting = fn (User $u) => \App\Models\AppNotification::where('user_id', $u->id)->where('type', 'requisition_waiting')->whereNull('read_at')->count();
    expect($waiting($kamrul))->toBe(1)->and($waiting($production))->toBe(0);
});

it('moves waiting sheets when Admin saves another department head, and leaves signed ones', function () {
    [$production, $kamrul, $section, $raiser] = cadSetup();
    $raiser->syncRoles(['cad_sample', 'dept-requisition']);

    chainSubmit($raiser)->assertRedirect();
    $signed = latestRequisition();
    $signed->stages()->where('sequence', 2)->update(['status' => 'approved', 'acted_by' => $kamrul->id]);
    $signed->forceFill(['current_stage' => 3])->save();
    chainSubmit($raiser)->assertRedirect();
    $waiting = latestRequisition();

    $newHead = User::factory()->create(['name' => 'New CAD Head']);
    $this->actingAs(chainAdmin())->put(route('admin.departments.update', Department::where('key', 'cad_sample')->first()), [
        'label' => 'CAD & Sample', 'head_user_id' => $newHead->id, 'is_active' => 1, 'roles' => ['cad_sample'],
    ])->assertSessionHas('success', fn ($m) => str_contains($m, '1 waiting requisition(s)'));

    expect(headStageOf($waiting->fresh())->assignee_user_id)->toBe($newHead->id)
        ->and(headStageOf($signed->fresh())->assignee_user_id)->toBe($kamrul->id)
        ->and($signed->fresh()->requestedByName())->toBe('CAD Head');
});

it('ignores a section head left over from another department', function () {
    [$production, $kamrul, $section, $raiser] = cadSetup();
    $raiser->syncRoles(['cad_sample', 'dept-requisition']);
    $section->update(['head_user_id' => $production->id]);

    $first = fn () => RequisitionReviewChain::stepsFor($raiser->fresh(), $section->fresh(), 'cad_sample')[0]['head']->id;
    expect($first())->toBe($kamrul->id);

    // Still filed under Production, with a Production section head.
    $section->update(['department_key' => 'production', 'head_user_id' => User::factory()->create()->id]);
    expect($first())->toBe($kamrul->id);
});

it('keeps a waiting sheet with its section when the raiser moves to another one', function () {
    [$production, $kamrul, $section, $raiser] = cadSetup();
    $raiser->syncRoles(['cad_sample', 'dept-requisition']);
    chainSubmit($raiser)->assertRedirect();

    $raiser->syncRoles(['production', 'dept-requisition']);
    $raiser->update(['requisition_section_id' => chainSection('Finishing')->id]);

    expect(app(\App\Services\RequisitionWorkflow::class)->followHeads())->toBe(0)
        ->and(headStageOf(latestRequisition())->assignee_user_id)->toBe($kamrul->id);
});

it('sends a draft saved before the correction to the right head when it is submitted', function () {
    [$production, $kamrul, $section, $raiser] = cadSetup();
    chainSubmit($raiser, ['action' => 'draft'])->assertRedirect();
    $r = latestRequisition();

    $raiser->syncRoles(['cad_sample', 'dept-requisition']);
    chainResubmit($raiser->fresh(), $r)->assertRedirect();

    expect(headStageOf($r->fresh())->assignee_user_id)->toBe($kamrul->id)
        ->and($r->fresh()->department_role)->toBe('cad_sample');
});
