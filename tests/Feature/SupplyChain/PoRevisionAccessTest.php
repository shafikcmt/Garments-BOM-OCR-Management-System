<?php

use App\Models\BookingPo;
use App\Models\ExcelFile;
use App\Models\ExcelRow;
use App\Models\User;
use App\Support\PoRevisionAccess;
use Spatie\Permission\Models\Role;

/**
 * Who may revise (re-generate) a generated PO: Admin, and the Supply Chain
 * users Admin authorized on that PO (Admin > PO Generate Control > Control).
 */
function revisablePo(array $control = []): BookingPo
{
    $file = ExcelFile::create([
        'file_name' => 'bom.xlsx', 'original_file_name' => 'bom.xlsx', 'file_path' => 'uploads/bom.xlsx',
        'uploaded_by' => User::factory()->create()->id,
    ]);
    $row = ExcelRow::create(['excel_file_id' => $file->id, 'row_number' => 1]);

    return BookingPo::create([
        'excel_file_id' => $file->id, 'excel_row_id' => $row->id, 'po_no' => 'MXSU'.uniqid(), 'generated_at' => now(),
        'booking_data' => $control === [] ? [] : ['admin_control' => $control],
    ]);
}

function scUser(): User
{
    return User::factory()->create(['status' => 1])->assignRole(Role::findOrCreate('supply_chain', 'web'));
}

function admin(): User
{
    return User::factory()->create(['status' => 1])->assignRole(Role::findOrCreate('admin', 'web'));
}

it('lets only Admin revise a PO that Admin has not opened the control for', function () {
    $po = revisablePo();
    $sc = scUser();

    expect(PoRevisionAccess::allows($po, $sc))->toBeFalse()
        ->and(PoRevisionAccess::allows($po, admin()))->toBeTrue()
        ->and(PoRevisionAccess::allows($po, User::factory()->create()))->toBeFalse()
        ->and(PoRevisionAccess::allows($po, null))->toBeFalse();

    $this->actingAs($sc)->post(route('supply_chain.bookings.regenerate_preview', $po))->assertForbidden();
    $this->actingAs($sc)->post(route('supply_chain.bookings.regenerate', $po))->assertForbidden();
});

it('lets the users Admin picked revise the PO, and nobody else', function () {
    $allowed = scUser();
    $other = scUser();
    $admin = admin();
    $po = revisablePo();

    // Admin saves the control on the PO: Only authorized users, and one of them picked.
    $this->actingAs($admin)->patch(route('admin.po-generate-control.access', $po), [
        'locked' => 0, 'lock_scope' => 'all_users', 'edit_permission' => 'authorized_users', 'authorized_user_ids' => [$allowed->id],
    ])->assertSessionHasNoErrors();

    $po->refresh();
    expect(PoRevisionAccess::allows($po, $allowed))->toBeTrue()
        ->and(PoRevisionAccess::allows($po, $other))->toBeFalse();

    // The picked user sees the button and may open the Re-generate preview; the other may not.
    $this->actingAs($allowed)->get(route('supply_chain.bookings.show', $po))->assertOk()->assertSee('Re-generate PO');
    $this->actingAs($other)->get(route('supply_chain.bookings.show', $po))->assertOk()->assertDontSee('Re-generate PO');
    $this->actingAs($other)->post(route('supply_chain.bookings.regenerate_preview', $po))->assertForbidden();
    $this->actingAs($other)->post(route('supply_chain.bookings.regenerate', $po))->assertForbidden();
    $this->actingAs($allowed)->post(route('supply_chain.bookings.regenerate_preview', $po))->assertOk();
});

it('follows Edit Permission: all users, admin only, and a lock', function () {
    $sc = scUser();
    $control = fn (array $over) => array_replace(['access_version' => 1, 'edit_permission' => 'authorized_users', 'authorized_user_ids' => [$sc->id], 'locked' => false, 'lock_scope' => 'all_users'], $over);

    expect(PoRevisionAccess::allows(revisablePo($control(['edit_permission' => 'all_users', 'authorized_user_ids' => []])), $sc))->toBeTrue()
        ->and(PoRevisionAccess::allows(revisablePo($control(['edit_permission' => 'admin_only'])), $sc))->toBeFalse()
        // Locked for everyone, or for this user, or for the user's role: refused even when authorized.
        ->and(PoRevisionAccess::allows(revisablePo($control(['locked' => true])), $sc))->toBeFalse()
        ->and(PoRevisionAccess::allows(revisablePo($control(['locked' => true, 'lock_scope' => 'specific_users', 'locked_user_ids' => [$sc->id]])), $sc))->toBeFalse()
        ->and(PoRevisionAccess::allows(revisablePo($control(['locked' => true, 'lock_scope' => 'specific_roles', 'locked_role_ids' => [$sc->roles()->first()->id]])), $sc))->toBeFalse()
        // A lock for someone else does not touch this user.
        ->and(PoRevisionAccess::allows(revisablePo($control(['locked' => true, 'lock_scope' => 'specific_users', 'locked_user_ids' => [999999]])), $sc))->toBeTrue();
});

it('grants nothing by accident from a control saved before this rule existed', function () {
    $sc = scUser();

    // The old default listed every Supply Chain user as "authorized"; with no access_version it grants nothing.
    $legacy = revisablePo(['edit_permission' => 'authorized_users', 'authorized_user_ids' => [$sc->id], 'locked' => false]);

    expect(PoRevisionAccess::allows($legacy, $sc))->toBeFalse();
});

it('keeps editing, completing and deleting a PO with Admin', function () {
    $allowed = scUser();
    $po = revisablePo(['access_version' => 1, 'edit_permission' => 'all_users']);

    $this->actingAs($allowed)->put(route('supply_chain.bookings.update', $po), [])->assertForbidden();
    $this->actingAs($allowed)->post(route('supply_chain.bookings.complete', $po))->assertForbidden();
    $this->actingAs($allowed)->delete(route('admin.po-generate-control.destroy', $po))->assertForbidden();
});

it('lets an authorized user edit the attention and address, then re-generate the PO as the next revision', function () {
    $allowed = scUser();
    $other = scUser();
    $po = revisablePo(['access_version' => 1, 'edit_permission' => 'authorized_users', 'authorized_user_ids' => [$allowed->id]]);

    // The page: a button that opens the edit preview, and the script that runs it.
    $page = $this->actingAs($allowed)->get(route('supply_chain.bookings.show', $po))->assertOk();
    $page->assertSee('booking-show-regenerate-start', false)
        ->assertSee(route('supply_chain.bookings.regenerate_preview', $po), false)
        ->assertDontSee('onsubmit="return confirm(', false);

    // The preview opens in edit mode, with the edit panel and a Re-generate PO button posting to regenerate.
    $preview = $this->actingAs($allowed)->postJson(route('supply_chain.bookings.regenerate_preview', $po))->assertOk()->json('preview_html');
    expect($preview)->toContain('booking-preview-edit-panel')->toContain('Re-generate PO')->toContain(route('supply_chain.bookings.regenerate', $po));

    // Sending the edited fields saves them and makes the next revision.
    $this->actingAs($other)->postJson(route('supply_chain.bookings.regenerate', $po), ['booking' => ['attn' => 'Nope']])->assertForbidden();

    $this->actingAs($allowed)->postJson(route('supply_chain.bookings.regenerate', $po), [
        'booking' => ['attn' => 'Ms. Amy Liao', 'address' => '15th Floor, Taipei City'],
    ])->assertOk()->assertJson(['success' => true, 'revision_no' => 1]);

    $po->refresh();
    $data = $po->booking_data;
    expect($data['attn'] ?? null)->toBe('Ms. Amy Liao')
        ->and($data['address'] ?? null)->toBe('15th Floor, Taipei City');
});

it('still drives Edit PO and Re-generate PO on Admin\'s PO control page', function () {
    $po = revisablePo();

    $html = $this->actingAs(admin())->get(route('admin.po-generate-control.show', $po))->assertOk()->getContent();

    expect($html)->toContain('booking-show-edit-start')->toContain('booking-show-regenerate-start')
        // The shared script that runs them.
        ->toContain("document.querySelector('.booking-show-regenerate-start')");
});
